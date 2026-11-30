<?php

namespace Tests\Feature\Admin;

use App\Models\CreditCompany;
use App\Models\CreditContract;
use App\Models\Customer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** 見た目の仕上げ：一覧の「遅れだけ」・表の「賞」の印に使う項目（credit-16 の 5） */
class CreditPolishTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->editor = User::factory()->create(['can_edit_credit' => true]);
        Carbon::setTestNow('2027-01-10 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function contract(string $name, string $start, string $company = '自社', array $extra = []): CreditContract
    {
        $customer = Customer::create(['name' => $name]);
        $this->actingAs($this->editor)->post(route('admin.credits.store'), array_merge([
            'customer_id' => $customer->id,
            'credit_company_id' => CreditCompany::where('name', $company)->firstOrFail()->id,
            'contract_date' => '2026-10-01',
            'item_name' => '振袖',
            'principal' => 60000,
            'start_month' => $start,
            'count' => 3,
            'monthly_amount' => 20000,
        ], $extra))->assertRedirect();

        return CreditContract::latest('id')->firstOrFail();
    }

    public function test_index_late_filter_shows_only_customers_with_late_payments(): void
    {
        $this->contract('見本　遅れ', '2026-11');          // 2026-11・12 が未払い → 遅れ
        $this->contract('見本　今月から', '2027-01');      // 今月から → 遅れなし
        $promised = $this->contract('見本　約束', '2026-12');
        // 12月分に先の支払予定日 → 遅れにしない
        $promised->payments()->where('due_month', '2026-12-01')->update(['promised_on' => '2027-01-20']);

        $names = fn ($res) => collect($res->viewData('page')['props']['customers']['data'])->pluck('customer.name')->all();

        $all = $this->actingAs($this->editor)->get(route('admin.credits.index'));
        $this->assertEqualsCanonicalizing(['見本　遅れ', '見本　今月から', '見本　約束'], $names($all));

        $late = $this->actingAs($this->editor)->get(route('admin.credits.index', ['late' => '1']));
        $late->assertInertia(fn (Assert $page) => $page->where('filters.late', '1'));
        $this->assertSame(['見本　遅れ'], $names($late));
    }

    public function test_customer_json_has_bonus_months_for_marks(): void
    {
        $c = $this->contract('見本　賞', '2027-01', '自社', [
            'principal' => 70000, 'bonus_months' => [2], 'bonus_amount' => 10000,
        ]);

        $this->actingAs($this->editor)->getJson(route('admin.customers.credits', $c->customer_id))
            ->assertOk()
            ->assertJsonPath('contracts.0.bonus_months', [2])
            ->assertJsonPath('contracts.0.bonus_amount', 10000);
    }
}
