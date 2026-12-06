<?php

namespace App\Support\Permissions;

/**
 * 段階1の移し替え：今の users.attendance_role・users.can_edit_credit から、付ける権限を決める。
 *
 * - 移し替えのマイグレーション
 * - テスト用ファクトリ（attendance_role／can_edit_credit を指定して作ったスタッフに同じ権限を付ける）
 * - スタッフ編集の保存時に、古い列へ書き戻す値の計算（toLegacyRole）
 * で使う。できることが移す前と同じになるように決めている。
 */
class LegacyRolePermissions
{
    public const SYSTEM_ADMIN = 'system_admin';
    public const ATTENDANCE_MANAGER = 'attendance_manager';
    public const SHOP_MANAGER = 'shop_manager';

    /**
     * 今 isManager()（店舗管理者以上）で見えている管理画面に当たる権限。
     * 店舗管理者・勤怠管理者の両方に付ける。
     *
     * @return Permission[]
     */
    public static function managerScreens(): array
    {
        return [
            Permission::LogView,
            Permission::ShopManage,
            Permission::MasterManage,
            Permission::PointManage,
            Permission::CustomerExport,
            Permission::LineBroadcast,
            Permission::ManualAdmin,
        ];
    }

    /**
     * @return string[] 付ける権限の key
     */
    public static function for(?string $role, bool $canEditCredit = false): array
    {
        $perms = match (true) {
            $role === self::SYSTEM_ADMIN => Permission::cases(),
            $role === self::ATTENDANCE_MANAGER => array_merge([
                Permission::GroupViewAll,
                Permission::AttendanceManage,
                Permission::AttendanceSettings,
                Permission::DeviceManage,
                Permission::AttendanceApprove,
                Permission::Meibo,
            ], self::managerScreens()),
            $role === self::SHOP_MANAGER => array_merge([
                Permission::AttendanceApprove,
                Permission::Meibo,
            ], self::managerScreens()),
            // 4段階以外の文字（今は使っていない）は、今の isManager() と同じく「管理者」扱い。勤怠の権限はなし
            $role !== null && $role !== '' => array_merge([Permission::Meibo], self::managerScreens()),
            default => [],
        };

        $keys = array_map(fn (Permission $p) => $p->value, $perms);
        if ($canEditCredit) {
            $keys[] = Permission::CreditEdit->value;
        }

        return array_values(array_unique($keys));
    }

    /**
     * 権限から、古い attendance_role 列へ書き戻す値を決める（段階1の間、戻せるように列も合わせておく）。
     *
     * @param  string[]  $keys
     */
    public static function toLegacyRole(array $keys): ?string
    {
        if (in_array(Permission::StaffManage->value, $keys, true)) {
            return self::SYSTEM_ADMIN;
        }
        if (in_array(Permission::AttendanceManage->value, $keys, true)) {
            return self::ATTENDANCE_MANAGER;
        }
        if (in_array(Permission::AttendanceApprove->value, $keys, true)) {
            return self::SHOP_MANAGER;
        }

        return null;
    }
}
