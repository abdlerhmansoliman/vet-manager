<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\TenantDatabaseNotification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user('web');

        $filter = $request->string('filter')->toString();
        $unreadOnly = $request->boolean('unread_only') || $filter === 'unread';
        $perPage = min(max($request->integer('per_page', 20), 1), 50);

        $query = $user->notifications();
        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        $paginator = $query->paginate($perPage)->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (TenantDatabaseNotification $notification): array => $this->formatNotification($notification))
            ->values()
            ->all();

        $unreadCount = $user->unreadNotifications()->count();

        $meta = [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'prev_page_url' => $paginator->previousPageUrl(),
            'next_page_url' => $paginator->nextPageUrl(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => $items,
                'unread_count' => $unreadCount,
                'meta' => $meta,
            ]);
        }

        return Inertia::render('Notifications/Index', [
            'notifications' => $items,
            'unreadCount' => $unreadCount,
            'filter' => $unreadOnly ? 'unread' : 'all',
            'pagination' => $meta,
        ]);
    }

    public function markAsRead(Request $request, string $id): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user('web');

        /** @var TenantDatabaseNotification $notification */
        $notification = $user->notifications()
            ->where('id', $id)
            ->firstOrFail();

        $notification->markAsRead();
        $notification->refresh();

        $unreadCount = $user->unreadNotifications()->count();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => $this->formatNotification($notification),
                'unread_count' => $unreadCount,
            ]);
        }

        return back();
    }

    public function markAllAsRead(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user('web');

        $user->unreadNotifications()->update([
            'read_at' => now(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => __('All notifications marked as read.'),
                'unread_count' => 0,
            ]);
        }

        return back()->with('success', __('All notifications marked as read.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formatNotification(TenantDatabaseNotification $notification): array
    {
        $data = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => (string) $notification->id,
            'type' => (string) ($data['type'] ?? ''),
            'title' => (string) ($data['title'] ?? ''),
            'body' => (string) ($data['body'] ?? ''),
            'entity_type' => (string) ($data['entity_type'] ?? ''),
            'entity_id' => $data['entity_id'] ?? '',
            'meta' => is_array($data['meta'] ?? null) ? $data['meta'] : [],
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
