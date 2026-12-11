<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\StaffRole;
use App\Events\TenantNotificationCreated;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Throwable;

class TenantNotificationDispatcher
{
    public function __construct(
        private readonly TenantManager $tenantManager,
    ) {}

    /**
     * Fetch active Owner and Head Veterinarian staff members in the active tenant DB.
     *
     * @return Collection<int, User>
     */
    public function adminAndHeadUsers(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereIn('role', [StaffRole::Owner->value, StaffRole::HeadVet->value])
            ->get();
    }

    /**
     * Persist a database notification for each unique active recipient and broadcast via Reverb.
     *
     * @param  User|iterable<User>  $recipients
     */
    public function send(User|iterable $recipients, Notification $notification): void
    {
        $recipientList = $recipients instanceof User ? [$recipients] : $recipients;
        $uniqueRecipients = [];

        foreach ($recipientList as $recipient) {
            if (! $recipient instanceof User || ! $recipient->is_active) {
                continue;
            }
            $uniqueRecipients[(string) $recipient->id] = $recipient;
        }

        if ($uniqueRecipients === []) {
            return;
        }

        $tenantId = (string) ($this->tenantManager->current()?->id ?? '');

        foreach ($uniqueRecipients as $recipient) {
            $notificationInstance = clone $notification;
            $notificationInstance->id = (string) Str::uuid();

            $recipient->notify($notificationInstance);

            $data = method_exists($notificationInstance, 'toArray')
                ? $notificationInstance->toArray($recipient)
                : [];

            $broadcastPayload = [
                'id' => $notificationInstance->id,
                'type' => (string) ($data['type'] ?? ''),
                'title' => (string) ($data['title'] ?? ''),
                'body' => (string) ($data['body'] ?? ''),
                'entity_type' => (string) ($data['entity_type'] ?? ''),
                'entity_id' => $data['entity_id'] ?? '',
                'meta' => is_array($data['meta'] ?? null) ? $data['meta'] : [],
                'read_at' => null,
                'created_at' => now()->toIso8601String(),
                'unread_count' => $recipient->unreadNotifications()->count(),
            ];

            if ($tenantId !== '') {
                try {
                    TenantNotificationCreated::dispatch(
                        $tenantId,
                        (string) $recipient->id,
                        $broadcastPayload,
                    );
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
    }
}
