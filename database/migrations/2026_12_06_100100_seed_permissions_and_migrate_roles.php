<?php

use App\Support\Permissions\LegacyRolePermissions;
use App\Support\Permissions\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 権限機能の整備 段階1：権限マスタを登録し、今の役割から権限を移す。
 *
 * - users.attendance_role・users.can_edit_credit から LegacyRolePermissions::for() の表どおりに付ける
 *   （system_admin＝全部、attendance_manager・shop_manager＝今見えている管理画面に当たる権限、can_edit_credit＝クレジットの入力）
 * - 古い2つの列は消さない（読むのをやめるだけ）
 * - 何度流しても同じ（付いている分は足さない）
 */
return new class extends Migration
{
    public function up()
    {
        PermissionCatalog::sync();

        $permissionIds = DB::table('permissions')->pluck('id', 'key');
        $now = now();

        DB::table('users')
            ->select(['id', 'attendance_role', 'can_edit_credit'])
            ->orderBy('id')
            ->chunk(200, function ($users) use ($permissionIds, $now) {
                $rows = [];
                foreach ($users as $user) {
                    $keys = LegacyRolePermissions::for($user->attendance_role, (bool) $user->can_edit_credit);
                    foreach ($keys as $key) {
                        if (isset($permissionIds[$key])) {
                            $rows[] = [
                                'user_id' => $user->id,
                                'permission_id' => $permissionIds[$key],
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }
                }
                if ($rows) {
                    DB::table('permission_user')->insertOrIgnore($rows);
                }
            });
    }

    public function down()
    {
        // 移し替えで付けた分を外す（表そのものは前のマイグレーションの down で消える）
        DB::table('permission_user')->delete();
    }
};
