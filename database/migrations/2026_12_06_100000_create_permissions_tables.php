<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 権限機能の整備 段階1（taskboard page-264）。
 *
 * - permissions：権限マスタ。中身はコードの App\Support\Permissions\Permission で決め、マイグレーションで登録する
 *   （画面から権限そのものは足し引きしない）
 * - permission_user：どのスタッフにどの権限が付いているか
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique()->comment('権限の key（英小文字とドット。例 staff.manage）');
            $table->string('name', 100)->comment('画面に出す名前');
            $table->text('description')->nullable()->comment('何ができるか');
            $table->string('group', 50)->comment('まとまり（管理・勤怠・お金など）');
            $table->unsignedInteger('sort_order')->default(0)->comment('並び順');
            $table->timestamps();
        });

        Schema::create('permission_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'permission_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('permission_user');
        Schema::dropIfExists('permissions');
    }
};
