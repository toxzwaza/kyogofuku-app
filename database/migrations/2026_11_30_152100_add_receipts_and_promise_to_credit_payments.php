<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * クレジットの「入金の記録」（credit-21）と「繰越メモ」（credit-19）。
 *  - credit_payment_receipts : 1回分の支払いに対する入金（一部入金も1件ずつ残す）
 *  - credit_payments.paid_amount : 入金の合計（receipts から計算して入れておく。一覧で速く出すため）
 *  - credit_payments.promised_on / memo : 支払予定日（例 12/10 に払うと約束）とメモ
 *    予定日を過ぎても払われていなければ、また遅れ（赤）に戻る
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_payment_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_payment_id')->constrained()->cascadeOnDelete();
            $table->date('received_on')->comment('入金日');
            $table->integer('amount')->comment('入金額');
            $table->string('method', 20)->comment('transfer=振込 / counter=窓口');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['credit_payment_id', 'received_on']);
        });

        Schema::table('credit_payments', function (Blueprint $table) {
            $table->integer('paid_amount')->default(0)->after('is_paid')->comment('入金の合計（credit_payment_receipts）');
            $table->date('promised_on')->nullable()->after('note')->comment('支払予定日（繰越の約束）');
            $table->text('memo')->nullable()->after('promised_on')->comment('繰越メモ');
            $table->dateTime('memo_updated_at')->nullable()->after('memo');
            $table->foreignId('memo_updated_by')->nullable()->after('memo_updated_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('credit_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('memo_updated_by');
            $table->dropColumn(['paid_amount', 'promised_on', 'memo', 'memo_updated_at']);
        });
        Schema::dropIfExists('credit_payment_receipts');
    }
};
