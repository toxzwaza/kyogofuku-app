<?php

namespace Tests\Feature\Admin;

use App\Models\CreditCompany;
use App\Models\CreditContract;
use App\Models\CreditPaymentReceipt;
use App\Models\Customer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ダッシュボードのクレジットのカード（credit-23） */
class OverviewCreditAlertsTest extends TestCase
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

    private function contract(string $name, string $start, int $count, int $monthly, string $company = '自社'): CreditContract
    {
        $customer = Customer::create(['name' => $name]);
        $this->actingAs($this->editor)->post(route('admin.credits.store'), [
            'customer_id' => $customer->id,
            'credit_company_id' => CreditCompany::where('name', $company)->firstOrFail()->id,
            'contract_date' => '2026-10-01',
            'item_name' => '振袖',
            'principal' => $monthly * $count,
            'start_month' => $start,
            'count' => $count,
            'monthly_amount' => $monthly,
        ])->assertRedirect();

        return CreditContract::latest('id')->firstOrFail();
    }

    public function test_editor_sees_month_late_and_promised_today_counts(): void
    {
        // 12月・1月（12月は遅れ）
        $a = $this->contract('見本　花子', '2026-12', 3, 30000);
        $dec = $a->payments()->orderBy('due_month')->firstOrFail();
        $dec->recordReceipt('2026-12-20', 10000, CreditPaymentReceipt::METHOD_COUNTER, null, $this->editor);

        // 1月だけ。今日が支払予定日
        $b = $this->contract('試験　次郎', '2027-01', 2, 10000, '現金');
        $b->payments()->orderBy('due_month')->firstOrFail()->update(['promised_on' => '2027-01-10']);

        // 1月だけ。支払済なので数えない
        $c = $this->contract('見本　済', '2027-01', 1, 5000);
        $c->payments()->update(['is_paid' => true]);

        // 信販会社の分と解約した契約は数えない
        $this->contract('見本　信販', '2026-11', 3, 20000, 'JACCS');
        $this->contract('見本　解約', '2026-12', 2, 20000)->update(['status' => CreditContract::STATUS_CANCELLED]);

        $this->actingAs($this->editor)->get(route('admin.overview'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Overview')
                ->where('credit_alerts.month.count', 2)       // 花子の1月・次郎の1月
                ->where('credit_alerts.month.people', 2)
                ->where('credit_alerts.month.amount', 40000)
                ->where('credit_alerts.late.count', 1)        // 花子の12月（一部入金の残り）
                ->where('credit_alerts.late.people', 1)
                ->where('credit_alerts.late.amount', 20000)
                ->where('credit_alerts.today.count', 1)       // 次郎の1月
                ->where('credit_alerts.today.amount', 10000)
                ->where('credit_alerts.month_label', '2027-01'));
    }

    public function test_promised_day_not_passed_is_not_late(): void
    {
        $a = $this->contract('見本　花子', '2026-12', 2, 30000);
        $a->payments()->orderBy('due_month')->firstOrFail()->update(['promised_on' => '2027-01-15']);

        $this->actingAs($this->editor)->get(route('admin.overview'))
            ->assertInertia(fn ($page) => $page
                ->where('credit_alerts.late.count', 0)
                ->where('credit_alerts.today.count', 0));
    }

    public function test_card_is_hidden_for_users_without_credit_edit(): void
    {
        $this->contract('見本　花子', '2026-12', 2, 30000);
        $viewer = User::factory()->create(['can_edit_credit' => false]);

        $this->actingAs($viewer)->get(route('admin.overview'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('credit_alerts', null));
    }
}
