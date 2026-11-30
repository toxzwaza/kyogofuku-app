<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * クレジット契約のボーナス月（例 7月・12月）とボーナス時の加算額。
 * 支払予定を作る・作り直すときに、その月の回へ加算額を足す。
 * 取り込み済みの契約は空（null）のまま＝今の予定は変わらない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_contracts', function (Blueprint $table) {
            $table->json('bonus_months')->nullable()->after('fee')->comment('ボーナス月（1〜12 の配列）');
            $table->unsignedInteger('bonus_amount')->nullable()->after('bonus_months')->comment('ボーナス時の加算額');
        });
    }

    public function down(): void
    {
        Schema::table('credit_contracts', function (Blueprint $table) {
            $table->dropColumn(['bonus_months', 'bonus_amount']);
        });
    }
};
