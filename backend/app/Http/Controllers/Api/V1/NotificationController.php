<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('notifications.view');

        $notifications = UserNotification::query()
            ->where('recipient_user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(min(100, max(1, (int) $request->integer('per_page', 25))));

        return response()->json([
            'success' => true,
            'data' => $notifications->items(),
            'meta' => [
                'pagination' => [
                    'current_page' => $notifications->currentPage(),
                    'per_page' => $notifications->perPage(),
                    'last_page' => $notifications->lastPage(),
                    'total' => $notifications->total(),
                ],
                'unread_count' => UserNotification::query()
                    ->where('recipient_user_id', $request->user()->id)
                    ->whereNull('read_at')
                    ->count(),
                'timestamp' => now()->toISOString(),
            ],
        ]);
    }

    public function markRead(Request $request, UserNotification $notification): JsonResponse
    {
        Gate::authorize('notifications.view');
        abort_unless((int) $notification->recipient_user_id === (int) $request->user()->id, 404);

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return response()->json([
            'success' => true,
            'data' => ['notification' => $notification->fresh()],
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }
}
