<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 名簿の人に付けるラベル（任意の名前。「浴衣きっかけ」「R11成人顧客妹」など）。
 * taskboard page-126（名簿管理機能からcsv出力機能-8・-9）。
 *
 * - meibo_labels：ラベル（名前は重ならない）
 * - meibo_label_person：どの人にどのラベルが付いているか。note はその人へのひとこと（浴衣きっかけなら「チラシ」など）
 *
 * ラベルを消すと付いていた分も消える（人は消えない）。人を消すとその人の分も消える。
 * 統合ID・出所・DM 状態には関係しない（別の表）。
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('meibo_labels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique()->comment('ラベル名（重ならない）');
            $table->string('color', 20)->nullable()->comment('バッジの色（画面の色名。空なら既定）');
            $table->timestamps();
        });

        Schema::create('meibo_label_person', function (Blueprint $table) {
            // バックアップ（lazyById）で読めるよう id を持つ
            $table->id();
            $table->foreignId('label_id')->constrained('meibo_labels')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('meibo_persons')->cascadeOnDelete();
            $table->string('note', 255)->default('')->comment('その人へのひとこと（浴衣きっかけの値など）');
            $table->timestamp('created_at')->nullable();
            $table->unique(['label_id', 'person_id']);
            $table->index('person_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('meibo_label_person');
        Schema::dropIfExists('meibo_labels');
    }
};
