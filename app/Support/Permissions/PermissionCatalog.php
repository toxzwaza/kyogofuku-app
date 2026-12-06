<?php

namespace App\Support\Permissions;

use Illuminate\Support\Facades\DB;

/**
 * Permission enum の内容を permissions 表へ登録する（key で上書き。消しはしない）。
 * マイグレーションから呼ぶ。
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
}
