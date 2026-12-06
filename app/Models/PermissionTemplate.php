<?php

namespace App\Models;

use App\Support\Permissions\Permission as PermissionKey;
use Illuminate\Database\Eloquent\Model;

/**
 * 権限のテンプレート（権限機能の整備 段階1.5）。
 * スタッフ編集で選ぶと、チェック欄がこの中身に入れ替わる。テンプレートを直しても、付けた人の権限は自動では変えない。
 */
class PermissionTemplate extends Model
{
    protected $fillable = ['name', 'description', 'sort_order'];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'permission_template_permission')->withTimestamps();
    }

    /** このテンプレートから権限を付けたスタッフ */
    public function users()
    {
        return $this->hasMany(User::class);
    }

    /**
     * 入っている権限の key（コードにある権限だけ・enum の並び順）
     *
     * @return string[]
     */
    public function permissionKeys(): array
    {
        $keys = $this->relationLoaded('permissions')
            ? $this->permissions->pluck('key')->all()
            : $this->permissions()->pluck('key')->all();

        return array_values(array_intersect(PermissionKey::keys(), $keys));
    }

    /**
     * 中身を入れ替える。「スタッフ・権限の管理」があれば全部入れる（スタッフに付けるときと同じ）。
     *
     * @param  string[]  $keys
     */
    public function syncPermissionKeys(array $keys): void
    {
        if (in_array(PermissionKey::StaffManage->value, $keys, true)) {
            $keys = PermissionKey::keys();
        }
        $this->permissions()->sync(Permission::whereIn('key', $keys)->pluck('id')->all());
        $this->unsetRelation('permissions');
    }

    /**
     * 権限の組み合わせがこのテンプレートと同じか（並び順は見ない）
     *
     * @param  string[]  $keys
     */
    public function matches(array $keys): bool
    {
        return self::sameKeys($this->permissionKeys(), $keys);
    }

    /**
     * 2つの権限の組み合わせが同じか。「スタッフ・権限の管理」があれば全部ある扱いでそろえて比べる。
     *
     * @param  string[]  $a
     * @param  string[]  $b
     */
    public static function sameKeys(array $a, array $b): bool
    {
        $normalize = function (array $keys): array {
            if (in_array(PermissionKey::StaffManage->value, $keys, true)) {
                return PermissionKey::keys();
            }

            return array_values(array_intersect(PermissionKey::keys(), $keys));
        };

        return $normalize($a) === $normalize($b);
    }
}
