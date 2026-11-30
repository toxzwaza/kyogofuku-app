<?php

namespace Tests\Feature\Admin;

use App\Models\CreditCompany;
use App\Models\CreditContract;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 顧客詳細から画面を移らずに契約を登録する（credit-25） */
class CreditInlineCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_credit_json_gives_form_options_only_to_editors(): void
    {
        $customer = Customer::create(['name' => '見本　花子']);
        $editor = User::factory()->create(['can_edit_credit' => true, 'name' => '見本 事務']);
        $viewer = User::factory()->create(['can_edit_credit' => false]);

        $this->actingAs($editor)->getJson(route('admin.customers.credits', $customer))
            ->assertOk()
            ->assertJsonPath('canEdit', true)
            ->assertJsonPath('form.customerName', '見本　花子')
            ->assertJsonPath('form.defaultStaffId', $editor->id)
            ->assertJsonFragment(['name' => '自社'])
            ->assertJsonFragment(['name' => '見本 事務']);

        $this->actingAs($viewer)->getJson(route('admin.customers.credits', $customer))
            ->assertOk()
            ->assertJsonPath('canEdit', false)
            ->assertJsonPath('form', null);
    }

    public function test_dialog_payload_creates_contract_and_shows_in_customer_json(): void
    {
        $customer = Customer::create(['name' => '見本　花子']);
        $editor = User::factory()->create(['can_edit_credit' => true]);

        // ダイアログが送る形（数字は文字、空欄は null・空文字のまま）
        $this->actingAs($editor)->postJson(route('admin.credits.store'), [
            'customer_id' => $customer->id,
            'credit_company_id' => (string) CreditCompany::where('name', '自社')->value('id'),
            'contract_date' => '2026-11-30',
            'item_name' => '振袖',
            'principal' => 300000,
            'fee' => null,
            'staff_user_id' => (string) $editor->id,
            'note' => '',
            'is_provisional' => false,
            'provisional_note' => '',
            'start_month' => '2026-12',
            'count' => 10,
            'monthly_amount' => 30000,
            'first_amount' => null,
            'bonus_months' => [],
            'bonus_amount' => null,
        ])->assertCreated()->assertJsonPath('message', '契約を登録しました。');

        $contract = CreditContract::firstOrFail();
        $this->assertSame($customer->id, $contract->customer_id);
        $this->assertSame(10, $contract->payments()->count());

        $this->actingAs($editor)->getJson(route('admin.customers.credits', $customer))
            ->assertJsonCount(1, 'contracts')
            ->assertJsonPath('contracts.0.item_name', '振袖');
    }

    public function test_viewer_cannot_create_from_dialog(): void
    {
        $customer = Customer::create(['name' => '見本　花子']);
        $viewer = User::factory()->create(['can_edit_credit' => false]);

        $this->actingAs($viewer)->postJson(route('admin.credits.store'), [
            'customer_id' => $customer->id, 'principal' => 1, 'start_month' => '2026-12', 'count' => 1, 'monthly_amount' => 1,
        ])->assertForbidden();
        $this->assertSame(0, CreditContract::count());
    }
}
