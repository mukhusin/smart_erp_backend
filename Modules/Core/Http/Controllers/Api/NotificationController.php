<?php

namespace Modules\Core\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The logged-in user's notifications (e.g. "Contract renewed").
 *
 * @tags Me: Notifications
 */
class NotificationController extends Controller
{
    /**
     * Latest notifications and the number unread.
     *
     * Notices past their expiry (staff messages with an end date) are left out. `scope` is `self` (about my own account or requests)
     * or `office` (from my role or position).
     *
     * @response array{data: list<array{id: string, title: string, message: string, link: string|null, icon: string|null, scope: string, read: bool, created_at: string, expires_at: string|null}>, meta: array{unread: int, unread_self: int, unread_office: int}}
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => $this->live($user->notifications())->latest()->limit(40)->get()->map(fn ($n) => [
                'id' => $n->id, 'title' => \App\Support\Locale::render($n->data, 'title'), 'message' => \App\Support\Locale::render($n->data, 'message'), 'link' => $n->data['link'] ?? null,
                'icon' => $n->data['icon'] ?? null, 'scope' => self::scope($n->data), 'read' => $n->read_at !== null, 'created_at' => $n->created_at->toIso8601String(),
                'expires_at' => isset($n->data['expires_at']) ? \Illuminate\Support\Carbon::parse($n->data['expires_at'])->toIso8601String() : null,
            ]),
            'meta' => $this->counts($user),
        ]);
    }

    /**
     * Mark notifications as read (all, the given ids, or all of one scope).
     *
     * @response array{meta: array{unread: int, unread_self: int, unread_office: int}}
     */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array'], 'ids.*' => ['string'], 'scope' => ['nullable', 'in:self,office']]);
        $user = $request->user();
        $ids = $data['ids'] ?? null;
        if (! empty($data['scope'])) {
            $ids = $user->unreadNotifications()->get(['id', 'data'])->filter(fn ($n) => self::scope($n->data) === $data['scope'])->pluck('id')->all();
            if (! $ids) {
                return response()->json(['meta' => $this->counts($user)]);
            }
        }
        $user->unreadNotifications()->when($ids, fn ($q) => $q->whereIn('id', $ids))->update(['read_at' => now()]);

        return response()->json(['meta' => $this->counts($user)]);
    }

    /** About the reader's own account or requests (self), or from their role (office). Notices without a scope follow their link. */
    public static function scope(array $data): string
    {
        $link = $data['link'] ?? null;

        return $data['scope'] ?? ($link === null || str_starts_with($link, '/self-service') ? 'self' : 'office');
    }

    /** @return array{unread: int, unread_self: int, unread_office: int} */
    private function counts($user): array
    {
        $unread = $this->live($user->unreadNotifications())->get(['id', 'data'])->map(fn ($n) => self::scope($n->data));

        return ['unread' => $unread->count(), 'unread_self' => $unread->filter(fn ($s) => $s === 'self')->count(), 'unread_office' => $unread->filter(fn ($s) => $s === 'office')->count()];
    }

    private function live($query)
    {
        return $query->where(fn ($q) => $q->whereNull('data->expires_at')->orWhere('data->expires_at', '>', now()->format('Y-m-d H:i:s')));
    }
}
