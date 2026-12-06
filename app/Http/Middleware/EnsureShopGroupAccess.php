<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use App\Models\EventReservation;
use Closure;
use Illuminate\Http\Request;

/**
 * 店舗グループ（岡山・福井など）の確認（権限機能 段階2）。
 *
 * 管理画面のルートで {customer}・{reservation} を受け取るもの（詳細・編集・削除・写真・LINE・アンケートなど）を、
 * そのお客さま・予約が自分の見える店舗グループに入っていなければ 403 にする。
 * ID を変えて URL を直打ちしても、他グループのお客さま・予約は開けない。
 * 「全店舗グループを見る」権限の人はまたげる（User::canSeeCustomer／canSeeReservation）。
 *
 * ルートのモデル結び付け（SubstituteBindings）のあとに動く（web グループの後にルートのミドルウェアが並ぶため）。
 */
class EnsureShopGroupAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $route = $request->route();

        if ($user && $route && ! $user->canViewAllShopGroups()) {
            $customer = $route->parameter('customer');
            if ($customer instanceof Customer && ! $user->canSeeCustomer($customer)) {
                abort(403, 'このお客さまは、ほかの店舗グループのため開けません。');
            }

            $reservation = $route->parameter('reservation');
            if ($reservation instanceof EventReservation && ! $user->canSeeReservation($reservation)) {
                abort(403, 'この予約は、ほかの店舗グループのため開けません。');
            }
        }

        return $next($request);
    }
}
