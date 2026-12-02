<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Http\Controllers;

use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** Bell: latest notifications for the active workspace, mark one/all as read. */
final class NotificationController extends Controller
{
    public const int LIMIT = 20;

    public function index(Request $request, CurrentTenant $current): JsonResponse
    {
        $user = $this->authUser($request);
        $query = $user->notifications()->where('tenant_id', $current->id());

        return response()->json([
            'unread' => (clone $query)->whereNull('read_at')->count(),
            'items' => $query->latest()->limit(self::LIMIT)->get()->map(static fn (DatabaseNotification $n): array => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? '',
                'body' => $n->data['body'] ?? null,
                'url' => $n->data['url'] ?? null,
                'icon' => $n->data['icon'] ?? 'bell',
                'read' => $n->read_at !== null,
                'at' => $n->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function read(Request $request, string $notification, CurrentTenant $current): JsonResponse
    {
        $this->authUser($request)->notifications()->where('tenant_id', $current->id())->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request, CurrentTenant $current): JsonResponse
    {
        $this->authUser($request)->unreadNotifications()->where('tenant_id', $current->id())->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
