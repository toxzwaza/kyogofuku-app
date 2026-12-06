<?php

namespace App\Support\Permissions;

/**
 * 最初に登録する権限のテンプレート（権限機能の整備 段階1.5）。
 *
 * 中身を変えるときはここを直す。登録済みの表（permission_templates）は自動では変わらないので、
 * 直したあとはテンプレートの管理画面で直すか、マイグレーションを足して反映する。
 */
class DefaultPermissionTemplates
{
    /**
     * @return array<int, array{name: string, description: string, permissions: string[]}>
     */
    public static function all(): array
    {
        return [
            [
                'name' => 'システム管理者',
                'description' => 'すべての権限（スタッフ・権限の管理をふくむ）。',
                'permissions' => Permission::keys(),
            ],
            [
                'name' => '勤怠管理者',
                'description' => '全店舗の勤怠の管理・勤怠の設定・端末の管理と、店舗管理者の画面。',
                'permissions' => LegacyRolePermissions::for(LegacyRolePermissions::ATTENDANCE_MANAGER),
            ],
            [
                'name' => '店舗管理者',
                'description' => '自店の勤怠の承認・名簿と、店舗・マスタ・操作ログなどの管理画面。',
                'permissions' => LegacyRolePermissions::for(LegacyRolePermissions::SHOP_MANAGER),
            ],
            [
                'name' => '正社員',
                'description' => '名簿・前撮りの管理・成人式お支度の管理・ポイント・クーポンの管理。',
                'permissions' => [
                    Permission::Meibo->value,
                    Permission::PhotoManage->value,
                    Permission::SeijinManage->value,
                    Permission::PointManage->value,
                ],
            ],
            [
                'name' => 'パート',
                'description' => '追加の権限なし（だれでも使える画面だけ）。',
                'permissions' => [],
            ],
        ];
    }
}
