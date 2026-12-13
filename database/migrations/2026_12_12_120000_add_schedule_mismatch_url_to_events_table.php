<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // 予約フォームの「日程が合わない方はこちら」の行き先（通常フェアのページなど）。
            // null・空のときはリンクを出さない
            $table->string('schedule_mismatch_url', 1024)->nullable()->after('ended_message_text');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('schedule_mismatch_url');
        });
    }
};
