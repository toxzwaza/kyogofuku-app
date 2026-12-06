<?php

namespace App\Support\Permissions;

use Illuminate\Support\Facades\DB;

/**
 * Permission enum の内容を permissions 表へ登録する（key で上書き。消しはしない）。
 * マイグレーションから呼ぶ。画面のチェック欄用の並びもここで作る。
 */
class PermissionCatalog
{
    public static function sync(): void
    {
        $now = now();
        $rows = array_map(fn (Permission $p) => [
            'key' => $p->value,
            'name' => $p->label(),
            'description' => $p->description(),
            'group' => $p->group(),
            'sort_order' => $p->sortOrder(),
            'created_at' => $now,
            'updated_at' => $now,
        ], Permission::cases());

        DB::table('permissions')->upsert(
            $rows,
            ['key'],
            ['name', 'description', 'group', 'sort_order', 'updated_at']
        );
    }

    /**
     * 権限をまとまりごとに並べたもの（スタッフ編集・テンプレート編集のチェック欄用）
     *
     * @return array<int, array{group: string, permissions: array<int, array{key: string, name: string, description: string}>}>
     */
    public static function groupsForScreen(): array
    {
        $groups = [];
        foreach (Permission::GROUPS as $group) {
            $groups[$group] = ['group' => $group, 'permissions' => []];
        }
        foreach (Permission::cases() as $permission) {
            $groups[$permission->group()]['permissions'][] = [
                'key' => $permission->value,
                'name' => $permission->label(),
                'description' => $permission->description(),
            ];
        }

        return array_values(array_filter($groups, fn ($g) => $g['permissions']));
    }
}
