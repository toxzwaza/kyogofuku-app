<?php

namespace App\Support\Permissions;

use App\Models\User;

/**
 * スタッフの権限を保存する（スタッフ編集・新規登録・テンプレートの付け直しで共通）。
 */
class StaffPermissionWriter
{
    /**
     * 権限を保存し、古い列（attendance_role・can_edit_credit）にも合わせて書き戻す。
     * 段階1では古い列は判定に使わないが、段階1を戻したときに今の権限に近い状態になるよう残している。
     *
     * @param  string[]  $keys
     */
    public static function save(User $user, array $keys): void
    {
        $user->syncPermissions($keys);
        $granted = $user->grantedPermissionKeys();

        $user->forceFill([
            'attendance_role' => LegacyRolePermissions::toLegacyRole($granted),
            'can_edit_credit' => in_array(Permission::CreditEdit->value, $granted, true),
        ])->save();
    }
}
