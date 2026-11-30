<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 浴衣から来た人の印（taskboard page-126・名簿管理機能からcsv出力機能-8）。
 *
 * R11成人名簿.csv の「ゆかたきっかけ」列（統合のときに取り込んでいなかった列）を残す。
 * 空でなければ浴衣から来た人。値はきっかけ（チラシ／SNS／口コミ／Webサイト／チラシ・SNS／未記入）。
 * 入れるのは meibo:mark-yukata だけ。meibo:import（ROSTER_COLUMNS）はこの列を書き換えない。
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('meibo_persons', function (Blueprint $table) {
            $table->string('yukata_trigger', 20)->nullable()->after('dm_note')
                ->comment('浴衣きっかけ（空でなければ浴衣から来た人）');
            $table->index('yukata_trigger');
        });
    }

    public function down()
    {
        Schema::table('meibo_persons', function (Blueprint $table) {
            $table->dropIndex(['yukata_trigger']);
            $table->dropColumn('yukata_trigger');
        });
    }
};
