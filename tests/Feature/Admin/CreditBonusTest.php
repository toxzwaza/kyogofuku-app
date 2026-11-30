<?php

namespace Tests\Feature\Admin;

use App\Models\CreditCompany;
use App\Models\CreditContract;
use App\Models\Customer;
use App\Models\User;
use App\Services\CreditSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** credit-24 ボーナス月／credit-26 支払シミュレーション */
class CreditBonusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function editor(): User
    {
        return User::factory()->create(['can_edit_credit' => true]);
    }

    private function companyId(string $name = '自社'): int
    {
        return CreditCompany::query()->where('name', $name)->firstOrFail()->id;
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'credit_company_id' => $this->companyId(),
            'contract_date' => '2026-11-01',
            'item_name' => '振袖',
            'principal' => 300000,
            'fee' => 0,
            'start_month' => '2026-12',
            'count' => 10,
            'monthly_amount' => 20000,
        ], $override);
    }

    private function amounts(CreditContract $c): array
    {
        return $c->payments()->get()->mapWithKeys(fn ($p) => [$p->due_month->format('Y-m') => $p->amount])->all();
    }

    public function test_schedule_adds_bonus_to_bonus_months(): void
    {
        $rows = CreditSchedule::build('2026-06', 8, 10000, 12000, [12, 7], 30000);

        $this->assertCount(8, $rows);
        $this->assertSame(['2026-06-01', 12000, false], array_values($rows[0]));
        $this->assertSame(['2026-07-01', 40000, true], array_values($rows[1]));
        $this->assertSame(10000, $rows[2]['amount']);
        $this->assertSame(['2026-12-01', 40000, true], array_values($rows[6]));
        $this->assertSame('2027-01-01', $rows[7]['due_month']);
    }

    public function test_bonus_months_are_normalized(): void
    {
        $this->assertSame([7, 12], CreditSchedule::normalizeBonusMonths('12、7, 7'));
        $this->assertSame([1, 8], CreditSchedule::normalizeBonusMonths(['8', 1, 13, 0, 'x']));
        $this->assertSame([], CreditSchedule::normalizeBonusMonths(null));
    }

    public function test_split_total_subtracts_bonus_and_puts_remainder_on_first(): void
    {
        // 12回（2026-12〜2027-11）にボーナス月 7・12 が 2 回。310,000 − 2×30,000 = 250,000 → 20,833 ×12 ＋ 端数 4
        $split = CreditSchedule::splitTotal(310000, '2026-12', 12, [7, 12], 30000);
        $this->assertSame(['monthly_amount' => 20833, 'first_amount' => 20837, 'bonus_times' => 2], $split);
        $total = array_sum(array_column(CreditSchedule::build('2026-12', 12, 20833, 20837, [7, 12], 30000), 'amount'));
        $this->assertSame(310000, $total);

        $this->assertNull(CreditSchedule::splitTotal(10000, '2026-12', 12, [7, 12], 30000));
    }

    public function test_store_with_bonus_months_reflects_on_schedule(): void
    {
        $customer = Customer::create(['name' => '試験　花子']);
        $this->actingAs($this->editor())->post(route('admin.credits.store'), $this->payload([
            'customer_id' => $customer->id,
            'bonus_months' => [7, 12],
            'bonus_amount' => 50000,
        ]))->assertRedirect();

        $c = CreditContract::firstOrFail();
        $this->assertSame([7, 12], $c->bonus_months);
        $this->assertSame(50000, $c->bonus_amount);
        $amounts = $this->amounts($c);
        $this->assertCount(10, $amounts);
        $this->assertSame(70000, $amounts['2026-12']);
        $this->assertSame(20000, $amounts['2027-01']);
        $this->assertSame(70000, $amounts['2027-07']);
        $this->assertSame(20000 * 10 + 50000 * 2, array_sum($amounts));
    }

    public function test_store_without_bonus_keeps_old_behavior(): void
    {
        $customer = Customer::create(['name' => '試験　花子']);
        $this->actingAs($this->editor())->post(route('admin.credits.store'), $this->payload([
            'customer_id' => $customer->id,
            'first_amount' => 21000,
        ]))->assertRedirect();

        $c = CreditContract::firstOrFail();
        $this->assertNull($c->bonus_months);
        $this->assertNull($c->bonus_amount);
        $amounts = $this->amounts($c);
        $this->assertSame(21000, $amounts['2026-12']);
        $this->assertSame(20000, $amounts['2027-07']);
    }

    public function test_bonus_months_without_amount_is_rejected(): void
    {
        $customer = Customer::create(['name' => '試験　花子']);
        $editor = $this->editor();
        $this->actingAs($editor)->post(route('admin.credits.store'), $this->payload([
            'customer_id' => $customer->id,
            'bonus_months' => [7],
        ]))->assertSessionHasErrors('bonus_amount');
        $this->actingAs($editor)->post(route('admin.credits.store'), $this->payload([
            'customer_id' => $customer->id,
            'bonus_amount' => 30000,
        ]))->assertSessionHasErrors('bonus_months');
        $this->actingAs($editor)->post(route('admin.credits.store'), $this->payload([
            'customer_id' => $customer->id,
            'bonus_months' => [13],
            'bonus_amount' => 30000,
        ]))->assertSessionHasErrors('bonus_months.0');
        $this->assertSame(0, CreditContract::count());
    }

    public function test_store_can_answer_json_for_customer_screen(): void
    {
        $customer = Customer::create(['name' => '試験　花子']);
        $this->actingAs($this->editor())->postJson(route('admin.credits.store'), $this->payload([
            'customer_id' => $customer->id,
        ]))->assertCreated()->assertJson(['customer_id' => $customer->id]);
        $this->assertSame(10, CreditContract::firstOrFail()->payments()->count());

        $this->actingAs($this->editor())->postJson(route('admin.credits.store'), $this->payload(['customer_id' => $customer->id, 'count' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors('count');
    }

    public function test_regenerate_applies_and_clears_bonus(): void
    {
        $customer = Customer::create(['name' => '試験　花子']);
        $editor = $this->editor();
        $this->actingAs($editor)->post(route('admin.credits.store'), $this->payload(['customer_id' => $customer->id]));
        $c = CreditContract::firstOrFail();

        $this->actingAs($editor)->post(route('admin.credits.regenerate', $c), [
            'start_month' => '2026-12', 'count' => 6, 'monthly_amount' => 30000,
            'bonus_months' => [12], 'bonus_amount' => 40000,
        ])->assertRedirect();
        $c->refresh();
        $this->assertSame([12], $c->bonus_months);
        $amounts = $this->amounts($c);
        $this->assertCount(6, $amounts);
        $this->assertSame(70000, $amounts['2026-12']);
        $this->assertSame(30000, $amounts['2027-01']);

        // ボーナスなしで作り直すと設定も消える
        $this->actingAs($editor)->post(route('admin.credits.regenerate', $c), [
            'start_month' => '2026-12', 'count' => 6, 'monthly_amount' => 30000,
        ])->assertRedirect();
        $c->refresh();
        $this->assertNull($c->bonus_months);
        $this->assertSame(30000, $this->amounts($c)['2026-12']);
    }

    public function test_imported_contract_is_unchanged(): void
    {
        // 取り込み済みの契約（ボーナスの設定なし、予定は Excel のまま）
        $customer = Customer::create(['name' => '試験　花子']);
        $c = CreditContract::create([
            'customer_id' => $customer->id, 'credit_company_id' => $this->companyId('セディナ'),
            'principal' => 100000, 'status' => CreditContract::STATUS_ACTIVE, 'source_file' => 'あ行/あ/試験.xlsx#C',
        ]);
        $c->payments()->create(['due_month' => '2027-07-01', 'amount' => 55555, 'is_paid' => false]);

        $this->actingAs($this->editor())->get(route('admin.credits.edit', $c))->assertOk()
            ->assertInertia(fn ($page) => $page->where('contract.bonus_months', null)->where('contract.bonus_amount', null));
        $c->refresh();
        $this->assertNull($c->bonus_months);
        $this->assertSame(['2027-07' => 55555], $this->amounts($c));
    }

    public function test_simulation_adds_new_contract_to_current_payments(): void
    {
        $customer = Customer::create(['name' => '試験　花子']);
        $other = Customer::create(['name' => '別の　人']);
        $active = CreditContract::create(['customer_id' => $customer->id, 'credit_company_id' => $this->companyId(), 'principal' => 1, 'status' => 'active']);
        $active->payments()->create(['due_month' => '2026-12-01', 'amount' => 10000, 'is_paid' => false]);
        $active->payments()->create(['due_month' => '2027-01-01', 'amount' => 10000, 'is_paid' => false]);
        $cancelled = CreditContract::create(['customer_id' => $customer->id, 'credit_company_id' => $this->companyId(), 'principal' => 1, 'status' => 'cancelled']);
        $cancelled->payments()->create(['due_month' => '2026-12-01', 'amount' => 99999, 'is_paid' => false]);
        $others = CreditContract::create(['customer_id' => $other->id, 'credit_company_id' => $this->companyId(), 'principal' => 1, 'status' => 'active']);
        $others->payments()->create(['due_month' => '2026-12-01', 'amount' => 77777, 'is_paid' => false]);

        // 閲覧だけのスタッフも使える（保存しない）
        $viewer = User::factory()->create(['can_edit_credit' => false]);
        $res = $this->actingAs($viewer)->getJson(route('admin.customers.credits.simulate', [
            'customer' => $customer->id,
            'start_month' => '2026-12', 'count' => 3, 'monthly_amount' => 20000,
            'bonus_months' => [12], 'bonus_amount' => 30000,
        ]))->assertOk();

        $res->assertJsonPath('rows.0', ['month' => '2026-12', 'current' => 10000, 'added' => 50000, 'total' => 60000, 'is_bonus' => true]);
        $res->assertJsonPath('rows.1', ['month' => '2027-01', 'current' => 10000, 'added' => 20000, 'total' => 30000, 'is_bonus' => false]);
        $res->assertJsonPath('rows.2', ['month' => '2027-02', 'current' => 0, 'added' => 20000, 'total' => 20000, 'is_bonus' => false]);
        $res->assertJsonPath('added_total', 90000);
        $res->assertJsonPath('max_total', 60000);
        $res->assertJsonPath('end_month', '2027-02');
        $this->assertSame(3, CreditContract::count());
    }

    public function test_simulation_from_principal_and_fee_uses_same_split(): void
    {
        $customer = Customer::create(['name' => '試験　花子']);
        $res = $this->actingAs($this->editor())->getJson(route('admin.customers.credits.simulate', [
            'customer' => $customer->id, 'mode' => 'total',
            'start_month' => '2026-12', 'count' => 12, 'principal' => 300000, 'fee' => 10000,
            'bonus_months' => [7, 12], 'bonus_amount' => 30000,
        ]))->assertOk();
        $res->assertJsonPath('monthly_amount', 20833);
        $res->assertJsonPath('first_amount', 20837);
        $res->assertJsonPath('added_total', 310000);
        $res->assertJsonPath('rows.0.added', 50837);

        $this->actingAs($this->editor())->getJson(route('admin.customers.credits.simulate', [
            'customer' => $customer->id, 'mode' => 'total',
            'start_month' => '2026-12', 'count' => 12, 'principal' => 10000,
            'bonus_months' => [7, 12], 'bonus_amount' => 30000,
        ]))->assertUnprocessable()->assertJsonValidationErrors('bonus_amount');
    }
}
