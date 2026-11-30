<?php

namespace Tests\Feature\Admin;

use App\Models\CreditCompany;
use App\Models\CreditContract;
use App\Models\CreditPayment;
use App\Models\CreditPaymentReceipt;
use App\Models\Customer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 入金の記録（credit-21）と繰越メモ（credit-19） */
class CreditReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->editor = User::factory()->create(['can_edit_credit' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 自社の契約（30,000円×回数）を作り、支払予定を返す */
    private function ownContract(string $startMonth = '2026-12', int $count = 3, string $company = '自社'): CreditContract
    {
        $customer = Customer::create(['name' => 'テスト　花子']);
        $this->actingAs($this->editor)->post(route('admin.credits.store'), [
            'customer_id' => $customer->id,
            'credit_company_id' => CreditCompany::where('name', $company)->firstOrFail()->id,
            'contract_date' => '2026-11-01',
            'item_name' => '振袖',
            'principal' => 30000 * $count,
            'start_month' => $startMonth,
            'count' => $count,
            'monthly_amount' => 30000,
        ])->assertRedirect();

        return CreditContract::latest('id')->firstOrFail();
    }

    private function receipt(CreditPayment $p, int $amount, string $method = 'transfer', string $on = '2026-12-05')
    {
        return $this->actingAs($this->editor)->post(route('admin.credits.payments.receipts.store', $p), [
            'received_on' => $on, 'amount' => $amount, 'method' => $method,
        ]);
    }

    public function test_partial_receipt_then_full_receipt_marks_paid(): void
    {
        $contract = $this->ownContract(count: 1);
        $p = $contract->payments()->firstOrFail();
        $this->assertSame(CreditPayment::STATUS_UNPAID, $p->status);

        $this->receipt($p, 10000, 'counter')->assertRedirect()->assertSessionHas('success');
        $p->refresh();
        $this->assertFalse($p->is_paid);
        $this->assertSame(10000, $p->paid_amount);
        $this->assertSame(CreditPayment::STATUS_PARTIAL, $p->status);
        $this->assertSame('一部入金', $p->status_label);
        $this->assertSame(20000, $p->remaining);
        $r = CreditPaymentReceipt::firstOrFail();
        $this->assertSame('2026-12-05', $r->received_on->format('Y-m-d'));
        $this->assertSame('窓口', $r->method_label);
        $this->assertSame($this->editor->id, $r->created_by);

        // 残りを入れると支払済。契約も完済になる
        $this->receipt($p, 20000)->assertRedirect();
        $p->refresh();
        $this->assertTrue($p->is_paid);
        $this->assertSame(30000, $p->paid_amount);
        $this->assertSame($this->editor->id, $p->paid_checked_by);
        $this->assertSame(CreditContract::STATUS_COMPLETED, $contract->fresh()->status);
    }

    public function test_receipt_cannot_exceed_remaining_or_use_unknown_method(): void
    {
        $p = $this->ownContract(count: 1)->payments()->firstOrFail();
        $this->receipt($p, 10000);

        $this->receipt($p->refresh(), 25000)->assertSessionHasErrors('amount');
        $this->receipt($p, 0)->assertSessionHasErrors('amount');
        $this->receipt($p, 1000, 'card')->assertSessionHasErrors('method');
        $this->assertSame(1, CreditPaymentReceipt::count());
    }

    public function test_removing_receipt_reverts_to_partial_and_contract_to_active(): void
    {
        $contract = $this->ownContract(count: 1);
        $p = $contract->payments()->firstOrFail();
        $this->receipt($p, 10000);
        $this->receipt($p->refresh(), 20000);
        $this->assertSame(CreditContract::STATUS_COMPLETED, $contract->fresh()->status);

        $last = CreditPaymentReceipt::latest('id')->firstOrFail();
        $this->actingAs($this->editor)->delete(route('admin.credits.receipts.destroy', $last))->assertRedirect();

        $p->refresh();
        $this->assertFalse($p->is_paid);
        $this->assertNull($p->paid_checked_by);
        $this->assertSame(10000, $p->paid_amount);
        $this->assertSame(CreditPayment::STATUS_PARTIAL, $p->status);
        $this->assertSame(CreditContract::STATUS_ACTIVE, $contract->fresh()->status);
    }

    public function test_manual_paid_mark_is_kept_when_receipt_is_recorded_afterwards(): void
    {
        $p = $this->ownContract(count: 1)->payments()->firstOrFail();
        // 今までどおりの「支払済にする」（入金の記録なし）
        $this->actingAs($this->editor)->post(route('admin.credits.payments.paid'), ['ids' => [$p->id], 'is_paid' => true]);
        $this->assertTrue($p->fresh()->is_paid);

        // あとから入金日・受け取り方だけ残しても支払済のまま
        $this->receipt($p->refresh(), 5000)->assertRedirect();
        $this->assertTrue($p->fresh()->is_paid);
        $this->assertSame(CreditPayment::STATUS_PAID, $p->fresh()->status);

        // 未払いに戻すと、入金のある分は一部入金として見える
        $this->actingAs($this->editor)->post(route('admin.credits.payments.paid'), ['ids' => [$p->id], 'is_paid' => false]);
        $this->assertSame(CreditPayment::STATUS_PARTIAL, $p->fresh()->status);
    }

    public function test_viewer_cannot_record_receipt_or_memo(): void
    {
        $p = $this->ownContract(count: 1)->payments()->firstOrFail();
        $viewer = User::factory()->create(['can_edit_credit' => false]);

        $this->actingAs($viewer)->post(route('admin.credits.payments.receipts.store', $p), [
            'received_on' => '2026-12-05', 'amount' => 1000, 'method' => 'transfer',
        ])->assertForbidden();
        $this->actingAs($viewer)->put(route('admin.credits.payments.promise', $p), ['memo' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->getJson(route('admin.credits.payments.show', $p))->assertOk()->assertJsonPath('status', 'unpaid');
        $this->assertSame(0, CreditPaymentReceipt::count());
    }

    public function test_json_response_for_fetch(): void
    {
        $p = $this->ownContract(count: 1)->payments()->firstOrFail();
        $this->actingAs($this->editor)->postJson(route('admin.credits.payments.receipts.store', $p), [
            'received_on' => '2026-12-05', 'amount' => 10000, 'method' => 'transfer',
        ])->assertOk()
            ->assertJsonPath('payment.status', 'partial')
            ->assertJsonPath('payment.remaining', 20000)
            ->assertJsonPath('payment.receipts.0.method_label', '振込');
    }

    public function test_promise_date_keeps_payment_out_of_late_until_it_passes(): void
    {
        Carbon::setTestNow('2027-01-05 10:00:00');
        $contract = $this->ownContract('2026-12', 2);
        $dec = $contract->payments()->whereDate('due_month', '2026-12-01')->firstOrFail();

        // 12月分は1月になって未払い → 遅れ
        $this->assertTrue($dec->isLate());
        $this->assertSame(1, CreditPayment::late()->count());

        // 「1/10 に払う」と約束 → 1/10 までは遅れにしない
        $this->actingAs($this->editor)->put(route('admin.credits.payments.promise', $dec), [
            'promised_on' => '2027-01-10', 'memo' => '1/10 に窓口で払うとのこと',
        ])->assertRedirect();
        $dec->refresh();
        $this->assertTrue($dec->has_memo);
        $this->assertSame($this->editor->id, $dec->memo_updated_by);
        $this->assertFalse($dec->isLate());
        $this->assertSame(0, CreditPayment::late()->count());
        $this->assertSame(1, CreditPayment::withMemo()->count());

        // 予定日当日まではまだ赤にしない。過ぎたらまた遅れ
        $this->assertFalse($dec->isLate(Carbon::parse('2027-01-10')));
        $this->assertTrue($dec->isLate(Carbon::parse('2027-01-11')));
        $this->assertSame(1, CreditPayment::late(Carbon::parse('2027-01-11'))->count());

        // 払われたら遅れではない
        $this->receipt($dec, 30000, 'counter', '2027-01-10');
        $this->assertFalse($dec->fresh()->isLate(Carbon::parse('2027-01-11')));
    }

    public function test_promise_on_current_month_turns_late_when_date_passes(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        $p = $this->ownContract('2026-12', 1)->payments()->firstOrFail();
        $this->assertFalse($p->isLate());

        $this->actingAs($this->editor)->put(route('admin.credits.payments.promise', $p), ['promised_on' => '2026-12-10']);
        $this->assertTrue($p->fresh()->isLate());
    }

    public function test_clearing_promise_removes_memo_mark(): void
    {
        $p = $this->ownContract(count: 1)->payments()->firstOrFail();
        $this->actingAs($this->editor)->put(route('admin.credits.payments.promise', $p), ['promised_on' => '2026-12-10', 'memo' => 'メモ']);
        $this->actingAs($this->editor)->put(route('admin.credits.payments.promise', $p), ['promised_on' => null, 'memo' => '  ']);
        $p->refresh();
        $this->assertNull($p->promised_on);
        $this->assertNull($p->memo);
        $this->assertFalse($p->has_memo);
        $this->assertSame(0, CreditPayment::withMemo()->count());
    }

    public function test_monthly_page_carries_receipt_and_memo_state(): void
    {
        Carbon::setTestNow('2027-01-05 10:00:00');
        $contract = $this->ownContract('2026-12', 2);
        [$dec, $jan] = $contract->payments()->get()->all();
        $this->receipt($jan, 10000, 'counter', '2027-01-04');
        $this->actingAs($this->editor)->put(route('admin.credits.payments.promise', $dec), ['promised_on' => '2027-01-10', 'memo' => '1/10 予定']);

        $this->actingAs($this->editor)->get(route('admin.credits.monthly', ['month' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Credit/Monthly')
                ->where('payments.0.status', 'partial')
                ->where('payments.0.paid_amount', 10000)
                ->where('payments.0.remaining', 20000)
                ->where('payments.0.receipts.0.method_label', '窓口')
                ->has('overdue', 1)
                ->where('overdue.0.is_late', false)
                ->where('overdue.0.promised_on', '2027-01-10')
                ->where('overdue.0.has_memo', true)
                ->where('receiptMethods.transfer', '振込'));
    }

    public function test_unpaid_total_subtracts_partial_receipts(): void
    {
        $contract = $this->ownContract('2026-12', 2);
        $this->receipt($contract->payments()->firstOrFail(), 10000);

        $this->actingAs($this->editor)->get(route('admin.credits.index', ['view' => 'list']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('customers.data.0.contracts.0.unpaid_total', 50000));

        $this->actingAs($this->editor)->getJson(route('admin.customers.credits', $contract->customer_id))
            ->assertOk()
            ->assertJsonPath('contracts.0.unpaid_total', 50000)
            ->assertJsonPath('contracts.0.payments.0.status', 'partial');
    }

    public function test_agency_settle_still_works_with_new_columns(): void
    {
        Carbon::setTestNow('2027-02-10 10:00:00');
        $agency = $this->ownContract('2026-12', 2, 'セディナ');

        $this->assertSame(2, CreditContract::settleAgencyPayments());
        $this->assertSame(CreditContract::STATUS_COMPLETED, $agency->fresh()->status);
        $p = $agency->payments()->firstOrFail();
        $this->assertSame(CreditPayment::STATUS_PAID, $p->status);
        $this->assertSame(0, $p->paid_amount);
        $this->assertSame(0, CreditPayment::late()->count());
    }

    public function test_regenerate_is_refused_when_receipts_exist(): void
    {
        $contract = $this->ownContract(count: 1);
        $this->receipt($contract->payments()->firstOrFail(), 10000);

        $this->actingAs($this->editor)->post(route('admin.credits.regenerate', $contract), [
            'start_month' => '2027-01', 'count' => 1, 'monthly_amount' => 30000,
        ])->assertSessionHasErrors('regenerate');
        $this->assertSame(1, CreditPaymentReceipt::count());
        $this->assertSame('2026-12-01', $contract->payments()->firstOrFail()->due_month->format('Y-m-d'));
    }

    public function test_lump_sum_is_allocated_from_oldest_unpaid_month(): void
    {
        $contract = $this->ownContract(count: 3);
        [$dec, $jan, $feb] = $contract->payments()->get()->all();
        $this->receipt($dec, 10000); // 12月分は一部入金（残り 20,000）

        // 2月分の画面から、まとめて 45,000 円。12月の残り → 1月 → 2月の順に充てる
        $res = $this->actingAs($this->editor)->postJson(route('admin.credits.payments.receipts.store', $feb), [
            'received_on' => '2027-01-10', 'amount' => 45000, 'method' => 'counter', 'note' => 'まとめて', 'spread' => true,
        ])->assertOk();
        $this->assertStringContainsString('12月分 ¥20,000、1月分 ¥25,000', $res->json('message'));

        $dec->refresh(); $jan->refresh(); $feb->refresh();
        $this->assertTrue($dec->is_paid);
        $this->assertSame(30000, $dec->paid_amount);
        $this->assertSame(CreditPayment::STATUS_PARTIAL, $jan->status);
        $this->assertSame(25000, $jan->paid_amount);
        $this->assertSame(CreditPayment::STATUS_UNPAID, $feb->status);
        $this->assertSame(35000, $res->json('payment.contract_remaining'));
        $this->assertSame(3, CreditPaymentReceipt::count());
        $this->assertSame(['まとめて'], CreditPaymentReceipt::where('received_on', '2027-01-10')->distinct()->pluck('note')->all());

        // 契約の残りを超える額は断る。ちょうどなら全部支払済・完済
        $this->actingAs($this->editor)->postJson(route('admin.credits.payments.receipts.store', $feb), [
            'received_on' => '2027-02-10', 'amount' => 35001, 'method' => 'transfer', 'spread' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['amount' => '契約の残り（¥35,000）']);
        $this->actingAs($this->editor)->postJson(route('admin.credits.payments.receipts.store', $feb), [
            'received_on' => '2027-02-10', 'amount' => 35000, 'method' => 'transfer', 'spread' => true,
        ])->assertOk();
        $this->assertSame(0, $contract->payments()->where('is_paid', false)->count());
        $this->assertSame(CreditContract::STATUS_COMPLETED, $contract->fresh()->status);
    }

    public function test_lump_sum_skips_months_marked_paid_by_hand(): void
    {
        $contract = $this->ownContract(count: 2);
        [$dec, $jan] = $contract->payments()->get()->all();
        $this->actingAs($this->editor)->post(route('admin.credits.payments.paid'), ['ids' => [$dec->id], 'is_paid' => true])->assertRedirect();

        $this->actingAs($this->editor)->postJson(route('admin.credits.payments.receipts.store', $dec), [
            'received_on' => '2027-01-10', 'amount' => 30000, 'method' => 'transfer', 'spread' => true,
        ])->assertOk();
        $this->assertSame(0, $dec->fresh()->receipts()->count());
        $this->assertTrue($jan->fresh()->is_paid);
    }
}
