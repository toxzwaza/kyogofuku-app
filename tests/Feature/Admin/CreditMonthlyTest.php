<?php

namespace Tests\Feature\Admin;

use App\Models\CreditCompany;
use App\Models\CreditContract;
use App\Models\CreditPayment;
use App\Models\CreditPaymentReceipt;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 今月の支払確認：1行＝お客様1人・並び・絞り込み・まとめて入金・CSV（credit-17／18／20／22） */
class CreditMonthlyTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->editor = User::factory()->create(['can_edit_credit' => true]);
        $this->staff = User::factory()->create(['name' => '見本 担当']);
        Carbon::setTestNow('2027-01-10 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 契約を作る（毎月 $monthly 円 × $count 回） */
    private function contract(Customer $customer, string $start, int $count, int $monthly = 30000, string $company = '自社', string $item = '振袖'): CreditContract
    {
        $this->actingAs($this->editor)->post(route('admin.credits.store'), [
            'customer_id' => $customer->id,
            'credit_company_id' => CreditCompany::where('name', $company)->firstOrFail()->id,
            'contract_date' => '2026-10-01',
            'item_name' => $item,
            'principal' => $monthly * $count,
            'start_month' => $start,
            'count' => $count,
            'monthly_amount' => $monthly,
            'staff_user_id' => $this->staff->id,
        ])->assertRedirect();

        return CreditContract::latest('id')->firstOrFail();
    }

    private function customer(string $name, ?string $phone = null, ?int $shopId = null): Customer
    {
        return Customer::create(['name' => $name, 'phone_number' => $phone, 'shop_id' => $shopId]);
    }

    private function monthly(array $q = [])
    {
        return $this->actingAs($this->editor)->get(route('admin.credits.monthly', ['month' => '2027-01'] + $q))->assertOk();
    }

    public function test_one_row_per_customer_with_totals_and_contract_rows(): void
    {
        $hanako = $this->customer('見本　花子', '090-0000-0002');
        $this->contract($hanako, '2027-01', 3, 30000, '自社', '振袖');
        $this->contract($hanako, '2027-01', 3, 10000, '現金', '帯');
        // 信販会社の分は出さない
        $this->contract($hanako, '2027-01', 3, 20000, 'JACCS', '訪問着');

        $this->monthly()->assertInertia(fn ($page) => $page
            ->component('Admin/Credit/Monthly')
            ->has('people', 1)
            ->where('people.0.customer.name', '見本　花子')
            ->where('people.0.customer.phone_number', '090-0000-0002')
            ->has('people.0.rows', 2)
            ->where('people.0.month_total', 40000)
            ->where('people.0.month_count', 2)
            ->where('people.0.month_paid_count', 0)
            ->where('people.0.state', 'unpaid')
            ->where('people.0.companies', ['自社', '現金'])
            // 前からある1回分ずつの並びも残る
            ->has('payments', 2));
    }

    public function test_late_people_come_first_by_months_then_amount_and_paid_people_last(): void
    {
        $paid = $this->customer('あ　済');
        $c = $this->contract($paid, '2027-01', 1);
        $c->payments()->update(['is_paid' => true]);

        $twoMonths = $this->customer('い　ふた月');
        $this->contract($twoMonths, '2026-11', 3, 10000);           // 11月・12月が遅れ（2か月・2万円）

        $oneMonthBig = $this->customer('う　ひと月多い');
        $this->contract($oneMonthBig, '2026-12', 2, 50000);         // 12月が遅れ（1か月・5万円）

        $oneMonthSmall = $this->customer('え　ひと月少ない');
        $this->contract($oneMonthSmall, '2026-12', 2, 20000);       // 12月が遅れ（1か月・2万円）

        $onTime = $this->customer('お　今月だけ');
        $this->contract($onTime, '2027-01', 2);

        $this->monthly()->assertInertia(fn ($page) => $page
            ->has('people', 5)
            ->where('people.0.customer.name', 'い　ふた月')
            ->where('people.0.late_months', 2)
            ->where('people.0.late_amount', 20000)
            ->where('people.0.state', 'late')
            ->where('people.1.customer.name', 'う　ひと月多い')
            ->where('people.2.customer.name', 'え　ひと月少ない')
            ->where('people.3.customer.name', 'お　今月だけ')
            ->where('people.3.state', 'unpaid')
            ->where('people.4.customer.name', 'あ　済')
            ->where('people.4.state', 'paid'));
    }

    public function test_partial_remainder_stays_as_that_months_unpaid(): void
    {
        $cu = $this->customer('見本　一部');
        $contract = $this->contract($cu, '2026-12', 2);
        $dec = $contract->payments()->orderBy('due_month')->firstOrFail();
        $dec->recordReceipt('2026-12-20', 10000, CreditPaymentReceipt::METHOD_COUNTER, null, $this->editor);

        $this->monthly()->assertInertia(fn ($page) => $page
            ->where('people.0.late_months', 1)
            ->where('people.0.late_amount', 20000)
            ->where('people.0.remaining', 50000)
            ->where('people.0.bill_total', 50000)
            ->where('people.0.rows.0.due_month', '2026-12')
            ->where('people.0.rows.0.status', 'partial')
            ->where('people.0.rows.0.is_overdue', true));
    }

    public function test_filters_by_name_phone_state_company_shop_staff_item_and_amount(): void
    {
        $shop = Shop::query()->create(['name' => '見本店']);
        $a = $this->customer('見本　花子', '090-1111-2222', $shop->id);
        $this->contract($a, '2026-12', 2, 30000, '自社', '振袖');   // 遅れあり・請求 6万
        $b = $this->customer('試験　次郎', '080-3333-4444');
        $this->contract($b, '2027-01', 2, 10000, '現金', '帯');     // 今月だけ・請求 1万

        $names = fn ($q) => collect($this->monthly($q)->viewData('page')['props']['people'])->pluck('customer.name')->all();

        $this->assertSame(['見本　花子'], $names(['q' => '見本 花子']));
        $this->assertSame(['試験　次郎'], $names(['q' => '33334444']));
        $this->assertSame(['見本　花子'], $names(['state' => 'late']));
        $this->assertSame(['見本　花子', '試験　次郎'], $names(['state' => 'unpaid']));
        $this->assertSame([], $names(['state' => 'paid']));
        $this->assertSame(['試験　次郎'], $names(['company' => (string) CreditCompany::where('name', '現金')->value('id')]));
        $this->assertSame(['見本　花子'], $names(['shop' => (string) $shop->id]));
        $this->assertSame(['試験　次郎'], $names(['shop' => 'none']));
        $this->assertSame(['見本　花子', '試験　次郎'], $names(['staff' => '担当']));
        $this->assertSame(['試験　次郎'], $names(['item' => '帯']));
        $this->assertSame(['見本　花子'], $names(['min' => '50000']));
        $this->assertSame(['試験　次郎'], $names(['max' => '10,000']));
    }

    public function test_receive_bulk_records_receipts_with_date_and_method(): void
    {
        $cu = $this->customer('見本　花子');
        $contract = $this->contract($cu, '2026-12', 3);
        [$dec, $jan] = $contract->payments()->orderBy('due_month')->get()->all();
        $dec->recordReceipt('2026-12-20', 10000, CreditPaymentReceipt::METHOD_COUNTER, null, $this->editor);

        $this->actingAs($this->editor)->post(route('admin.credits.payments.receive'), [
            'ids' => [$dec->id, $jan->id],
            'received_on' => '2027-01-08',
            'method' => 'transfer',
        ])->assertRedirect()->assertSessionHas('success', '2 件を入金済にしました。');

        $dec->refresh();
        $jan->refresh();
        $this->assertTrue($dec->is_paid);
        $this->assertTrue($jan->is_paid);
        $this->assertSame(30000, $dec->paid_amount);
        $this->assertSame($this->editor->id, $jan->paid_checked_by);
        // 一部入金の回は残りの額だけを入金として残す
        $last = $dec->receipts()->reorder('id', 'desc')->firstOrFail();
        $this->assertSame(20000, $last->amount);
        $this->assertSame('2027-01-08', $last->received_on->format('Y-m-d'));
        $this->assertSame('振込', $last->method_label);
        $this->assertSame(30000, (int) $jan->receipts()->sum('amount'));
        $this->assertSame(CreditContract::STATUS_ACTIVE, $contract->fresh()->status);

        $this->monthly()->assertInertia(fn ($page) => $page
            ->where('people.0.state', 'paid')
            ->where('people.0.month_paid_count', 1));
    }

    public function test_receive_bulk_needs_editor_and_valid_input(): void
    {
        $cu = $this->customer('見本　花子');
        $p = $this->contract($cu, '2027-01', 1)->payments()->firstOrFail();
        $viewer = User::factory()->create(['can_edit_credit' => false]);

        $this->actingAs($viewer)->post(route('admin.credits.payments.receive'), [
            'ids' => [$p->id], 'received_on' => '2027-01-08', 'method' => 'transfer',
        ])->assertForbidden();
        $this->actingAs($this->editor)->post(route('admin.credits.payments.receive'), [
            'ids' => [$p->id], 'received_on' => '', 'method' => 'card',
        ])->assertSessionHasErrors(['received_on', 'method']);
        $this->assertFalse($p->fresh()->is_paid);
    }

    public function test_csv_uses_same_filters_one_line_per_payment(): void
    {
        $a = $this->customer('見本　花子', '090-1111-2222');
        $this->contract($a, '2026-12', 2, 30000, '自社', '振袖');
        $b = $this->customer('試験　次郎');
        $this->contract($b, '2027-01', 2, 10000, '現金', '帯');

        $res = $this->actingAs($this->editor)->get(route('admin.credits.monthly.csv', ['month' => '2027-01', 'state' => 'late']));
        $res->assertOk();
        $this->assertStringContainsString(rawurlencode('支払確認_2027-01.csv'), $res->headers->get('Content-Disposition'));
        $csv = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertCount(3, $lines); // 見出し＋12月（遅れ）＋1月
        $this->assertStringContainsString('電話番号', $lines[0]);
        $this->assertStringContainsString('090-1111-2222', $lines[1]);
        $this->assertStringContainsString('2026-12', $lines[1]);
        $this->assertStringContainsString('遅れ', $lines[1]);
        $this->assertStringNotContainsString('試験', $csv);
    }
}
