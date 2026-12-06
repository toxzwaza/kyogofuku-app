<?php

namespace App\Http\Middleware;

use App\Models\Event;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tightenco\Ziggy\Ziggy;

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

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $shared = array_merge(parent::share($request), [
            'auth' => [
                // 6つの真偽は今の画面のため残す（中身は権限から計算。User.php）
                'user' => $user ? array_merge($user->toArray(), [
                    'canManageAttendance' => $user->canManageAttendance(),
                    'isAttendanceManager' => $user->isAttendanceManager(),
                    'isSystemAdmin'       => $user->isSystemAdmin(),
                    'canManageUsers'      => $user->canManageUsers(),
                    'isManager'           => $user->isManager(),
                    'canEditCredit'       => $user->canEditCredit(),
                    // 持っている権限の key（システム管理者は全部）。useAdminNav の permission: 'staff.manage' などで使う
                    'permissions'         => $user->permissionKeys(),
                ]) : null,
            ],
            'ziggy' => function () use ($request) {
                // 未ログイン時はguestグループのみ共有（config/ziggy.php）。ログイン済みは従来どおり全ルート
                $group = $request->user() ? null : 'guest';
                return array_merge((new Ziggy($group))->toArray(), [
                    'location' => $request->url(),
                ]);
            },
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'line_liff_link_url' => $request->session()->get('line_liff_link_url'),
            ],
            'csrf_token' => csrf_token(),
            'uiVersion' => $request->cookie('ui_version') === 'legacy' ? 'legacy' : 'modern',
        ]);

        // GTMタグIDを特定のルートでのみ取得
        $gtmId = $this->getGtmIdForRoute($request);
        if ($gtmId) {
            $shared['gtmId'] = $gtmId;
        }

        return $shared;
    }

    /**
     * ルートに応じてGTMタグIDを取得
     */
    protected function getGtmIdForRoute(Request $request): ?string
    {
        $route = $request->route();
        if (! $route) {
            return null;
        }

        $routeName = $route->getName();

        // 対象ルートのみ処理（予約ページ event.reserve.page を直接開いた場合も代理店 GTM を出す）
        if (! in_array($routeName, ['event.show', 'event.reserve.page', 'event.reserve', 'event.reserve.success'])) {
            return null;
        }

        try {
            $event = null;

            if (in_array($routeName, ['event.show', 'event.reserve.page'], true)) {
                // slugパラメータからイベントを取得
                $slug = $route->parameter('slug');
                if ($slug) {
                    $event = Event::where('slug', $slug)
                        ->where('is_public', true)
                        ->first();
                }
            } else {
                // eventパラメータからイベントを取得（Route Model Binding）
                $event = $route->parameter('event');

                // Route Model Bindingがまだ実行されていない場合、IDから取得
                if (! $event instanceof Event) {
                    $eventId = $route->parameter('event');
                    if ($eventId) {
                        $event = Event::where('id', $eventId)
                            ->where('is_public', true)
                            ->first();
                    }
                }
            }

            return $event && $event->gtm_id ? $event->gtm_id : null;
        } catch (\Exception $e) {
            // エラーが発生した場合はGTMタグを表示しない
            return null;
        }
    }
}
