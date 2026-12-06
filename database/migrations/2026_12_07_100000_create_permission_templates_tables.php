<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 権限機能の整備 段階1.5：権限のテンプレート。
 *
 * - permission_templates：テンプレート（正社員・パート・勤怠管理者など）
 * - permission_template_permission：テンプレートに入っている権限
 * - users.permission_template_id：そのスタッフの権限をどのテンプレートから付けたかの控え
 *   （判定には使わない。テンプレートを消したら null）
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('permission_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique()->comment('テンプレートの名前');
            $table->text('description')->nullable()->comment('説明');
            $table->unsignedInteger('sort_order')->default(0)->comment('並び順');
            $table->timestamps();
        });

        Schema::create('permission_template_permission', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permission_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['permission_template_id', 'permission_id'], 'ptp_template_permission_unique');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('permission_template_id')
                ->nullable()
                ->after('can_edit_credit')
                ->comment('どのテンプレートから権限を付けたかの控え')
                ->constrained('permission_templates')
                ->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('permission_template_id');
        });
        Schema::dropIfExists('permission_template_permission');
        Schema::dropIfExists('permission_templates');
    }
};
