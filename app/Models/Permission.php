<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 権限マスタ（権限機能の整備 段階1）。
 * 中身は App\Support\Permissions\Permission（enum）が正本で、マイグレーションで登録する。
 */
class Permission extends Model
{
    protected $fillable = ['key', 'name', 'description', 'group', 'sort_order'];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function users()
    {
        return $this->belongsToMany(User::class, 'permission_user')->withTimestamps();
    }
}
