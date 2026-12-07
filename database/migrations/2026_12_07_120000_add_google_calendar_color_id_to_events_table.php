<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Google カレンダーの予約の色（Google の決まった 11 色の番号 1〜11）。
            // null は「自動（今までどおり：振袖は状態の色・袴は緑）」。theme_color（LP の色）とは別物
            $table->unsignedTinyInteger('google_calendar_color_id')->nullable()->after('theme_color');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('google_calendar_color_id');
        });
    }
};
