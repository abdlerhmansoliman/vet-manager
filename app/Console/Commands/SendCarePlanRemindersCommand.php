<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CareTaskStatus;
use App\Enums\CaseStatus;
use App\Enums\TenantStatus;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\CarePlanDailyDigestNotification;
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

class SendCarePlanRemindersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'care-plan:send-reminders
                            {--tenant= : Optional UUID or slug of a single tenant}';

    /**
     * @var string
     */
    protected $description = 'Send daily care plan digest notifications at configured ClinicSettings times';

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
        $sentDigests = 0;

        foreach ($tenants as $tenant) {
            try {
                $this->tenantManager->switch($tenant);

                $schema = Schema::connection('tenant');
                if (
                    ! $schema->hasTable('notifications')
                    || ! $schema->hasTable('clinical_care_tasks')
                    || ! $schema->hasTable('care_plan_reminder_logs')
                    || ! $schema->hasTable('settings')
                ) {
                    continue;
                }

                /** @var ClinicSettings $settings */
                $settings = app(ClinicSettings::class);
                if (! $settings->notify_on_care_plan_due) {
                    continue;
                }

                $sentDigests += $this->sendDigests($settings);
            } catch (Throwable $e) {
                report($e);
                $this->error("Failed processing care plan reminders for [{$tenant->slug}]: {$e->getMessage()}");
            } finally {
                $this->tenantManager->reset();
            }
        }

        $this->info("Processed {$tenants->count()} tenant(s): sent {$sentDigests} care plan digest(s).");

        return self::SUCCESS;
    }

    private function sendDigests(ClinicSettings $settings): int
    {
        $slots = $settings->medication_reminder_times;
        if ($slots === []) {
            return 0;
        }

        $timezone = $this->resolveTimezone($settings->timezone);
        $nowUtc = now()->utc();
        $localNow = $nowUtc->copy()->setTimezone($timezone);
        $localDate = $localNow->toDateString();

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

        $dueTasks = ClinicalCareTask::query()
            ->with([
                'assignedTo',
                'clinicalCase.primaryVeterinarian',
                'clinicalCase.assignedVeterinarians',
            ])
            ->where('status', CareTaskStatus::Pending->value)
            ->where('due_date', '<=', $localDate)
            ->whereHas('clinicalCase', fn ($q) => $q
                ->whereNull('deleted_at')
                ->whereIn('status', CaseStatus::activeValues()))
            ->get();

        if ($dueTasks->isEmpty()) {
            return 0;
        }

        /** @var array<string, array{user: User, tasks: Collection<int, ClinicalCareTask>}> $byUser */
        $byUser = [];

        foreach ($dueTasks as $task) {
            foreach ($this->resolveTaskRecipients($task) as $recipient) {
                $uid = (string) $recipient->id;
                if (! isset($byUser[$uid])) {
                    $byUser[$uid] = ['user' => $recipient, 'tasks' => collect()];
                }
                $byUser[$uid]['tasks']->push($task);
            }
        }

        $sentCount = 0;

        foreach ($matchingSlots as $slot) {
            foreach ($byUser as $uid => $entry) {
                $userTasks = $entry['tasks']->unique('id');
                if ($userTasks->isEmpty()) {
                    continue;
                }

                $inserted = DB::connection('tenant')->table('care_plan_reminder_logs')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'user_id' => $uid,
                    'reminder_date' => $localDate,
                    'slot_time' => $slot,
                    'sent_at' => $nowUtc,
                ]);

                if ($inserted === 0) {
                    continue;
                }

                $overdueCount = $userTasks->filter(fn (ClinicalCareTask $t): bool => $t->due_date !== null && $t->due_date->toDateString() < $localDate)->count();
                $casesCount = $userTasks->pluck('case_id')->unique()->count();

                $this->dispatcher->send(
                    $entry['user'],
                    new CarePlanDailyDigestNotification(
                        slotTime: $slot,
                        pendingTasksCount: $userTasks->count(),
                        overdueTasksCount: $overdueCount,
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
    private function resolveTaskRecipients(ClinicalCareTask $task): Collection
    {
        $recipients = collect();

        if ($task->assignedTo instanceof User && $task->assignedTo->is_active) {
            $recipients->push($task->assignedTo);
        }

        $case = $task->clinicalCase;
        if ($case instanceof ClinicalCase) {
            if ($case->primaryVeterinarian instanceof User && $case->primaryVeterinarian->is_active) {
                $recipients->push($case->primaryVeterinarian);
            }
            foreach ($case->assignedVeterinarians as $vet) {
                if ($vet->is_active) {
                    $recipients->push($vet);
                }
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
