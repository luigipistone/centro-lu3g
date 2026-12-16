<?php

namespace App\Http\Middleware;

use App\Services\RolePermissionService;
use App\Services\SectionAvailabilityService;
use App\Services\EventThemeService;
use App\Services\NotificationDestination;
use Closure;
use App\Services\Wrapped2026;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function handle(Request $request, Closure $next)
    {
        $response = parent::handle($request, $next);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        if ($user) {
            $this->maintainNotifications($user->id);
        }

        $role = $user ? DB::table('user_roles')->where('user_id', $user->id)->value('role') : null;
        $profile = $user ? DB::table('profiles')->where('user_id', $user->id)->first(['avatar_url', 'completion_effect']) : null;
        $completionEffect = $profile?->completion_effect;
        if ($completionEffect === 'snowfall') {
            $completionEffect = 'snow';
        }
        if (! in_array($completionEffect, ['balloons', 'fireworks', 'snow', 'glitch', 'snowfall', 'mario', 'rocket'], true)) {
            $completionEffect = 'balloons';
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => fn () => $user ? [
                    ...$user->only(['id', 'name', 'email', 'email_verified_at']),
                    'avatar_url' => $profile?->avatar_url,
                    'role' => $role ?: 'guest',
                    'permissions' => app(RolePermissionService::class)->permissionsForRole($role ?: 'guest'),
                    'completion_effect' => $completionEffect,
                ] : null,
            ],
            'wrapped2026' => fn () => $user && Wrapped2026::available()
                ? ['auto' => ! Wrapped2026::seen($user->id), 'expiresAt' => Wrapped2026::expiresAt()] : null,
            'notifications' => fn () => $user ? $this->notificationPayload($user->id, $role) : ['active' => 0, 'unread' => 0, 'latest' => []],
            'sectionVisibility' => fn () => $user ? app(SectionAvailabilityService::class)->statuses() : [],
            'eventTheme' => fn () => app(EventThemeService::class)->forUser($user?->id),
            'eventThemeSettings' => fn () => $role === 'superadmin' ? [
                'global' => app(EventThemeService::class)->current(),
                'personal' => app(EventThemeService::class)->personal($user->id),
            ] : null,
            'push' => [
                'vapidPublicKey' => config('services.webpush.public_key'),
            ],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'created_id' => fn () => $request->session()->get('created_id'),
            ],
        ];
    }

    private function maintainNotifications(string $userId): void
    {
        if (! Cache::add("notification-maintenance:{$userId}", true, now()->addHour())) {
            return;
        }

        DB::table('notifications')
            ->where('user_id', $userId)
            ->whereNull('archived_at')
            ->where('created_at', '<', now()->subDays(30))
            ->update(['archived_at' => now(), 'read' => true, 'updated_at' => now()]);

        DB::table('notifications')
            ->where('user_id', $userId)
            ->whereNotNull('archived_at')
            ->where('archived_at', '<', now()->subDays(30))
            ->delete();
    }

    private function notificationPayload(string $userId, ?string $role): array
    {
        $counts = DB::table('notifications')
            ->where('user_id', $userId)
            ->whereNull('archived_at')
            ->selectRaw('COUNT(*) as active, SUM(CASE WHEN `read` = 0 THEN 1 ELSE 0 END) as unread')
            ->first();

        return [
            'active' => (int) ($counts->active ?? 0),
            'unread' => (int) ($counts->unread ?? 0),
            'latest' => DB::table('notifications')
                ->where('user_id', $userId)
                ->whereNull('archived_at')
                ->where('read', false)
                ->latest()
                ->limit(8)
                ->get(['id', 'task_id', 'company_document_id', 'company_message_id', 'type', 'message', 'read', 'created_at'])
                ->map(function ($notification) use ($role) {
                    $notification->url = NotificationDestination::url(
                        $notification->type, $notification->task_id, $notification->company_document_id,
                        $notification->company_message_id, $role,
                    );

                    return $notification;
                }),
        ];
    }
}
