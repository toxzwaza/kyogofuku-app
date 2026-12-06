<?php

use App\Support\Permissions\DefaultPermissionTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 権限機能の整備 段階1.5：最初のテンプレートを登録し、今いるスタッフに「どのテンプレートか」の控えを付ける。
 *
 * - 中身は DefaultPermissionTemplates（1か所の定義）
 * - 同じ名前のテンプレートがあれば作らない（何度流しても同じ）
 * - 今いるスタッフの permission_template_id は、付いている権限がテンプレートとちょうど同じ人だけ埋める。
 *   権限そのものは変えない。権限が1つもない人は、中身が空のテンプレート（パート）に当てはめない
 *   （正社員なのに権限がまだない人を「パート」と控えてしまわないため）
 */
return new class extends Migration
{
    public function up()
    {
        $permissionIds = DB::table('permissions')->pluck('id', 'key');
        $now = now();

        $templateKeys = []; // template_id => 並べた key
        foreach (DefaultPermissionTemplates::all() as $i => $def) {
            $id = DB::table('permission_templates')->where('name', $def['name'])->value('id');
            if (! $id) {
                $id = DB::table('permission_templates')->insertGetId([
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'sort_order' => ($i + 1) * 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $rows = [];
                foreach (array_unique($def['permissions']) as $key) {
                    if (isset($permissionIds[$key])) {
                        $rows[] = [
                            'permission_template_id' => $id,
                            'permission_id' => $permissionIds[$key],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
                if ($rows) {
                    DB::table('permission_template_permission')->insert($rows);
                }
            }

            // 表に入っている中身で比べる（すでにあったテンプレートも、今の中身で比べる）
            $keys = DB::table('permission_template_permission')
                ->join('permissions', 'permissions.id', '=', 'permission_template_permission.permission_id')
                ->where('permission_template_permission.permission_template_id', $id)
                ->pluck('permissions.key')
                ->sort()
                ->values()
                ->all();
            if ($keys && ! in_array($keys, $templateKeys, true)) {
                $templateKeys[$id] = $keys;
            }
        }

        if (! $templateKeys) {
            return;
        }

        DB::table('users')
            ->whereNull('permission_template_id')
            ->orderBy('id')
            ->select('id')
            ->chunk(200, function ($users) use ($templateKeys) {
                $granted = DB::table('permission_user')
                    ->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
                    ->whereIn('permission_user.user_id', $users->pluck('id'))
                    ->get(['permission_user.user_id', 'permissions.key'])
                    ->groupBy('user_id');

                foreach ($users as $user) {
                    $keys = $granted->get($user->id)?->pluck('key')->sort()->values()->all() ?? [];
                    if (! $keys) {
                        continue;
                    }
                    $templateId = array_search($keys, $templateKeys, true);
                    if ($templateId !== false) {
                        DB::table('users')->where('id', $user->id)->update(['permission_template_id' => $templateId]);
                    }
                }
            });
    }

    public function down()
    {
        DB::table('users')->update(['permission_template_id' => null]);
        DB::table('permission_templates')
            ->whereIn('name', array_column(DefaultPermissionTemplates::all(), 'name'))
            ->delete();
    }
};
