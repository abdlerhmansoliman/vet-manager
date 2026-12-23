<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\MedicationOrderStatus;
use App\Enums\ScheduledDoseStatus;
use App\Enums\TenantStatus;
use App\Models\ClinicalCase;
use App\Models\ScheduledDose;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MedicationDoseDueNotification;
use App\Notifications\MedicationShiftDigestNotification;
use App\Services\Notifications\TenantNotificationDispatcher;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class SendMedicationRemindersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'medications:send-reminders
                            {--tenant= : Optional UUID or slug of a single tenant}';

    /**
     * @var string
     */
    protected $description = 'Send pre-dose medication alerts and configurable shift digest reminders across active tenants';

    public function __construct(
        private readonly TenantManager $tenantManager,
        private readonly TenantNotificationDispatcher $dispatcher,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $tenantIdentifier = $this->option('tenant');

        $query = Tenant::query()->where('status', TenantStatus::Active);

        if (is_string($tenantIdentifier) && $tenantIdentifier !== '') {
            $query->where(function ($q) use ($tenantIdentifier): void {
                $q->where('id', $tenantIdentifier)
                    ->orWhere('slug', $tenantIdentifier);
            });
        }

        $tenants = $query->get();
        $sentPreDose = 0;
        $sentDigests = 0;

        foreach ($tenants as $tenant) {
            try {
                $this->tenantManager->switch($tenant);

                $schema = Schema::connection('tenant');
                if (
                    ! $schema->hasTable('notifications')
                    || ! $schema->hasTable('scheduled_doses')
                    || ! $schema->hasTable('medication_orders')
                    || ! $schema->hasTable('settings')
                ) {
                    continue;
                }

                /** @var ClinicSettings $settings */
                $settings = app(ClinicSettings::class);
                if (! $settings->notify_on_medication_due) {
                    continue;
                }

                $sentPreDose += $this->sendPreDoseAlerts($settings);
                $sentDigests += $this->sendShiftDigests($settings);
            } catch (Throwable $e) {
                report($e);
                $this->error("Failed processing medication reminders for [{$tenant->slug}]: {$e->getMessage()}");
            } finally {
                $this->tenantManager->reset();
            }
        }

        $this->info("Processed {$tenants->count()} tenant(s): sent {$sentPreDose} pre-dose alert(s) and {$sentDigests} shift digest(s).");

        return self::SUCCESS;
    }

    private function sendPreDoseAlerts(ClinicSettings $settings): int
    {
        $leadMinutes = max(1, $settings->medication_reminder_lead_minutes);
        $now = now()->utc();
        $windowEnd = $now->copy()->addMinutes($leadMinutes);
        $windowStart = $now->copy()->subDay();
        $timezone = $this->resolveTimezone($settings->timezone);

        $dueDoses = ScheduledDose::query()
            ->with([
                'medicationOrder',
                'clinicalCase.primaryVeterinarian',
                'clinicalCase.assignedVeterinarians',
                'patient',
                'product',
            ])
            ->where('status', ScheduledDoseStatus::Pending->value)
            ->whereNull('reminder_sent_at')
            ->where('scheduled_at', '<=', $windowEnd)
            ->where('scheduled_at', '>=', $windowStart)
            ->whereHas('medicationOrder', fn ($q) => $q->where('status', MedicationOrderStatus::Active->value))
            ->whereHas('clinicalCase')
            ->get();

        $sentCount = 0;

        foreach ($dueDoses as $dose) {
            $case = $dose->clinicalCase;
            $order = $dose->medicationOrder;
            $product = $dose->product;

            if (! $case instanceof ClinicalCase || $order === null || $product === null) {
                continue;
            }

            $recipients = $this->resolveCaseRecipients($case);
            if ($recipients->isEmpty()) {
                continue;
            }

            $claimed = ScheduledDose::query()
                ->where('id', $dose->id)
                ->whereNull('reminder_sent_at')
                ->update(['reminder_sent_at' => $now]);

            if ($claimed === 0) {
                continue;
            }

            $scheduledAtLocal = $dose->scheduled_at
                ? $dose->scheduled_at->copy()->setTimezone($timezone)
                : $now->copy()->setTimezone($timezone);

            $this->dispatcher->send(
                $recipients,
                new MedicationDoseDueNotification(
                    scheduledDoseId: (string) $dose->id,
                    medicationOrderId: (string) $order->id,
                    caseId: (string) $case->id,
                    caseNumber: (string) $case->case_number,
                    patientName: (string) ($dose->patient?->name_or_tag ?? 'Patient'),
                    productName: (string) $product->name,
                    doseAmount: rtrim(rtrim((string) $order->dose_amount_base_units, '0'), '.'),
                    baseUnit: $product->base_unit->value,
                    scheduledAtIso: $dose->scheduled_at?->toIso8601String() ?? $now->toIso8601String(),
                    scheduledAtDisplay: $scheduledAtLocal->format('H:i'),
                ),
            );

            $sentCount++;
        }

        return $sentCount;
    }

    private function sendShiftDigests(ClinicSettings $settings): int
    {
        if (! Schema::connection('tenant')->hasTable('medication_reminder_logs')) {
            return 0;
        }

        $slots = $settings->medication_reminder_times;
        if ($slots === []) {
            return 0;
        }

        $timezone = $this->resolveTimezone($settings->timezone);
        $nowUtc = now()->utc();
        $localNow = $nowUtc->copy()->setTimezone($timezone);
        $localDate = $localNow->toDateString();
        $localEndOfDayUtc = $localNow->copy()->endOfDay()->utc();

        $matchingSlots = [];
        foreach ($slots as $slot) {
            if (! is_string($slot) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $slot) !== 1) {
                continue;
            }
            $slotTime = Carbon::createFromFormat('Y-m-d H:i', "{$localDate} {$slot}", $timezone);
            if ($slotTime !== false && $localNow->greaterThanOrEqualTo($slotTime) && $localNow->lt($slotTime->copy()->addMinutes(5))) {
                $matchingSlots[] = $slot;
            }
        }

        if ($matchingSlots === []) {
            return 0;
        }

        $pendingDoses = ScheduledDose::query()
            ->with([
                'clinicalCase.primaryVeterinarian',
                'clinicalCase.assignedVeterinarians',
            ])
            ->where('status', ScheduledDoseStatus::Pending->value)
            ->where('scheduled_at', '<=', $localEndOfDayUtc)
            ->whereHas('medicationOrder', fn ($q) => $q->where('status', MedicationOrderStatus::Active->value))
            ->whereHas('clinicalCase')
            ->get();

        if ($pendingDoses->isEmpty()) {
            return 0;
        }

        /** @var array<string, array{user: User, doses: Collection<int, ScheduledDose>}> $byUser */
        $byUser = [];

        foreach ($pendingDoses as $dose) {
            $case = $dose->clinicalCase;
            if (! $case instanceof ClinicalCase) {
                continue;
            }

            foreach ($this->resolveCaseRecipients($case) as $recipient) {
                $uid = (string) $recipient->id;
                if (! isset($byUser[$uid])) {
                    $byUser[$uid] = ['user' => $recipient, 'doses' => collect()];
                }
                $byUser[$uid]['doses']->push($dose);
            }
        }

        $sentCount = 0;

        foreach ($matchingSlots as $slot) {
            foreach ($byUser as $uid => $entry) {
                $userDoses = $entry['doses']->unique('id');
                if ($userDoses->isEmpty()) {
                    continue;
                }

                $inserted = DB::connection('tenant')->table('medication_reminder_logs')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'user_id' => $uid,
                    'reminder_date' => $localDate,
                    'slot_time' => $slot,
                    'sent_at' => $nowUtc,
                ]);

                if ($inserted === 0) {
                    continue;
                }

                $overdueCount = $userDoses->filter(fn (ScheduledDose $d): bool => $d->scheduled_at !== null && $d->scheduled_at->lt($nowUtc))->count();
                $casesCount = $userDoses->pluck('case_id')->unique()->count();

                $this->dispatcher->send(
                    $entry['user'],
                    new MedicationShiftDigestNotification(
                        slotTime: $slot,
                        pendingDosesCount: $userDoses->count(),
                        overdueDosesCount: $overdueCount,
                        casesCount: $casesCount,
                    ),
                );

                $sentCount++;
            }
        }

        return $sentCount;
    }

    /**
     * @return Collection<int, User>
     */
    private function resolveCaseRecipients(ClinicalCase $case): Collection
    {
        $recipients = collect();

        if ($case->primaryVeterinarian instanceof User && $case->primaryVeterinarian->is_active) {
            $recipients->push($case->primaryVeterinarian);
        }

        foreach ($case->assignedVeterinarians as $vet) {
            if ($vet->is_active) {
                $recipients->push($vet);
            }
        }

        $recipients = $recipients->unique('id')->values();

        if ($recipients->isEmpty()) {
            return $this->dispatcher->adminAndHeadUsers();
        }

        return $recipients;
    }

    private function resolveTimezone(string $timezone): string
    {
        try {
            Carbon::now($timezone);

            return $timezone;
        } catch (Throwable) {
            return 'UTC';
        }
    }
}
