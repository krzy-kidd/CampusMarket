<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\User;
use App\Support\CursorGuard;
use App\Support\SqlFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user);
        $validated = $request->validate(['cursor' => ['nullable', 'string', 'max:512']]);
        CursorGuard::ensureValid($validated['cursor'] ?? null, ['created_at', 'id']);
        $cursor = Cursor::fromEncoded($validated['cursor'] ?? null);
        $cursorCreatedAt = $cursor?->parameter('created_at') ?? '1970-01-01 00:00:00';
        $cursorId = $cursor?->parameter('id') ?? 0;
        $previousPage = $cursor?->pointsToPreviousItems() ?? false;
        $rows = SqlFile::select($previousPage ? 'notifications/list_previous' : 'notifications/list', [
            'user_id' => $user->id,
            'has_cursor' => $cursor === null ? 0 : 1,
            'cursor_created_at' => $cursorCreatedAt,
            'cursor_created_at_tie' => $cursorCreatedAt,
            'cursor_id' => $cursorId,
            'limit' => 31,
        ]);
        $hasMore = count($rows) > 30;
        $rows = array_slice($rows, 0, 30);
        if ($previousPage) {
            $rows = array_reverse($rows);
        }
        $notifications = array_map(
            fn (object $row): Notification => (new Notification)->newFromBuilder((array) $row),
            $rows,
        );
        $cursorRow = $rows === []
            ? null
            : $rows[$previousPage ? array_key_first($rows) : array_key_last($rows)];
        $nextCursor = $hasMore && $cursorRow !== null
            ? (new Cursor(
                ['created_at' => $cursorRow->created_at, 'id' => $cursorRow->id],
                ! $previousPage,
            ))->encode()
            : null;

        return response()->json([
            'notifications' => array_map(fn (Notification $notification): array => $this->present($notification), $notifications),
            'unread_count' => $this->unreadCount($user->id),
            'next_cursor' => $nextCursor,
        ]);
    }

    public function markRead(Request $request, int $notification): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user);

        $notification = $this->findForUser($user->id, $notification);
        if (! $notification->is_read) {
            $readAt = now();
            SqlFile::execute('notifications/mark_read', [
                'user_id' => $user->id,
                'notification_id' => $notification->id,
                'read_at' => $readAt,
            ]);
            $notification->is_read = true;
            $notification->read_at = $readAt;
        }

        return response()->json([
            'notification' => $this->present($notification),
            'unread_count' => $this->unreadCount($user->id),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user);
        $updated = SqlFile::execute('notifications/mark_all_read', [
            'user_id' => $user->id,
            'read_at' => now(),
        ]);
        $unreadCount = $this->unreadCount($user->id);

        return response()->json([
            'updated_count' => $updated,
            'unread_count' => $unreadCount,
        ]);
    }

    public function destroy(Request $request, int $notification): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user);

        $notification = $this->findForUser($user->id, $notification);
        SqlFile::execute('notifications/delete', [
            'user_id' => $user->id,
            'notification_id' => $notification->id,
        ]);

        return response()->json([
            'deleted' => true,
            'unread_count' => $this->unreadCount($user->id),
        ]);
    }

    private function present(Notification $notification): array
    {
        return [
            'id' => $notification->id,
            'notification_type' => $notification->notification_type,
            'message' => $notification->message,
            'action_url' => $notification->action_url,
            'is_read' => $notification->is_read,
            'read_at' => $notification->read_at,
            'created_at' => $notification->created_at,
        ];
    }

    private function ensureActiveAccount(User $user): void
    {
        abort_unless($user->account_status === 'active', 403, 'An active account is required to view notifications.');
    }

    private function unreadCount(int $userId): int
    {
        return (int) SqlFile::select('notifications/unread_count', ['user_id' => $userId])[0]->unread_count;
    }

    private function findForUser(int $userId, int $notificationId): Notification
    {
        $row = SqlFile::select('notifications/find_for_user', [
            'user_id' => $userId,
            'notification_id' => $notificationId,
        ])[0] ?? null;

        abort_if($row === null, 404);

        return (new Notification)->newFromBuilder((array) $row);
    }
}
