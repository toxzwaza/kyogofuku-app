<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Event;
use App\Models\EventReservation;
use App\Models\LineBroadcast;
use App\Models\Shop;
use App\Models\User;
use App\Support\Permissions\LegacyRolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 権限機能の整備 段階2：大きな穴をサーバー側でふさぐ
 *  - 店舗の管理（shop.manage）・LINE 一斉配信（line.broadcast）・顧客／予約者 CSV（customer.export）・操作ログ（log.view）
 *  - 顧客・予約の詳細などを、見える店舗グループのものだけにする（group.viewall の人はまたげる）
 */
class PermissionStage2Test extends TestCase
{
    use RefreshDatabase;

    private Shop $okayama;

    private Shop $fukui;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->okayama = Shop::create(['name' => '岡山店', 'is_active' => true, 'group_key' => 'okayama']);
        $this->fukui = Shop::create(['name' => '福井店', 'is_active' => true, 'group_key' => 'fukui']);
    }

    /** 岡山店に所属する一般スタッフ（指定した権限だけを持つ） */
    private function staff(array $permissions = []): User
    {
        $user = User::factory()->withPermissions($permissions)->create();
        $user->shops()->attach($this->okayama->id, ['main' => true]);

        return $user->fresh();
    }

    /** 岡山店に所属する、今の役割のままの管理者 */
    private function legacyManager(string $role): User
    {
        $user = User::factory()->legacyRole($role)->create();
        $user->shops()->attach($this->okayama->id, ['main' => true]);

        return $user->fresh();
    }

    private function reservationAt(?Shop $shop): EventReservation
    {
        $event = Event::create([
            'slug' => 'ev-'.uniqid(),
            'title' => 'イベント',
            'form_type' => 'reservation',
            'is_public' => true,
        ]);
        if ($shop) {
            $event->shops()->attach($shop->id);
        }

        return EventReservation::create([
            'event_id' => $event->id,
            'name' => 'Aさん',
            'email' => 'a@example.com',
            'phone' => '000',
            'reservation_datetime' => now()->addDay(),
        ]);
    }

    // ───────── 1. 店舗の管理 ─────────

    public function test_shop_management_requires_shop_manage(): void
    {
        $this->actingAs($this->staff())->get(route('admin.shops.index'))->assertForbidden();
        $this->actingAs($this->staff())->get(route('admin.shops.create'))->assertForbidden();
        $this->actingAs($this->staff())->get(route('admin.shops.edit', $this->okayama))->assertForbidden();
        $this->actingAs($this->staff())->put(route('admin.shops.update', $this->okayama), ['name' => '書き換え'])->assertForbidden();
        $this->actingAs($this->staff())->delete(route('admin.shops.destroy', $this->okayama))->assertForbidden();
        $this->assertDatabaseHas('shops', ['id' => $this->okayama->id, 'name' => '岡山店']);

        $this->actingAs($this->staff(['shop.manage']))->get(route('admin.shops.index'))->assertOk();
        $this->actingAs($this->staff(['shop.manage']))->get(route('admin.shops.edit', $this->okayama))->assertOk();
    }

    public function test_existing_managers_can_still_manage_shops(): void
    {
        foreach ([LegacyRolePermissions::SHOP_MANAGER, LegacyRolePermissions::ATTENDANCE_MANAGER, LegacyRolePermissions::SYSTEM_ADMIN] as $role) {
            $this->actingAs($this->legacyManager($role))->get(route('admin.shops.index'))->assertOk();
        }
    }

    // ───────── 2. LINE 一斉配信 ─────────

    public function test_line_broadcast_requires_line_broadcast(): void
    {
        $broadcast = LineBroadcast::create([
            'title' => 'テスト広告',
            'text' => 'キャンペーンのお知らせ',
            'status' => LineBroadcast::STATUS_DRAFT,
        ]);

        $staff = $this->staff();
        foreach (Route::getRoutes() as $r) {
            if (! str_starts_with((string) $r->getName(), 'admin.line-broadcasts.')) {
                continue;
            }
            $this->assertContains('can:line.broadcast', $r->gatherMiddleware(), $r->getName().' に権限の確認がない');
        }

        $this->actingAs($staff)->get(route('admin.line-broadcasts.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.line-broadcasts.create'))->assertForbidden();
        $this->actingAs($staff)->post(route('admin.line-broadcasts.store'), ['title' => 'x', 'text' => 'y'])->assertForbidden();
        $this->assertSame(1, LineBroadcast::count());

        $this->actingAs($this->staff(['line.broadcast']))->get(route('admin.line-broadcasts.index'))->assertOk();
        $this->actingAs($this->legacyManager(LegacyRolePermissions::SHOP_MANAGER))->get(route('admin.line-broadcasts.index'))->assertOk();
        $this->assertNotNull($broadcast->id);
    }

    // ───────── 4. 顧客 CSV・予約者 CSV ─────────

    public function test_customer_csv_requires_customer_export(): void
    {
        $this->actingAs($this->staff())->get(route('admin.customers.export'))->assertForbidden();

        $this->actingAs($this->staff(['customer.export']))->get(route('admin.customers.export', ['columns' => ['id']]))->assertOk();
        $this->actingAs($this->legacyManager(LegacyRolePermissions::SHOP_MANAGER))->get(route('admin.customers.export', ['columns' => ['id']]))->assertOk();
    }

    public function test_reservation_csv_requires_customer_export(): void
    {
        $this->actingAs($this->staff())->get(route('admin.events.reservations-export.index'))->assertForbidden();
        $this->actingAs($this->staff())->post(route('admin.events.reservations-export.csv'))->assertForbidden();

        $this->actingAs($this->staff(['customer.export']))->get(route('admin.events.reservations-export.index'))->assertOk();
        $this->actingAs($this->legacyManager(LegacyRolePermissions::ATTENDANCE_MANAGER))->get(route('admin.events.reservations-export.index'))->assertOk();
    }

    public function test_reservation_csv_excludes_other_group_events(): void
    {
        $mine = $this->reservationAt($this->okayama);
        $other = $this->reservationAt($this->fukui);
        $noShop = $this->reservationAt(null);

        // 画面のイベント一覧も、見える店舗グループのものだけ
        $this->actingAs($this->staff(['customer.export']))
            ->get(route('admin.events.reservations-export.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('events', fn ($events) => collect($events)->pluck('id')->sort()->values()->all()
                    === collect([$mine->event_id, $noShop->event_id])->sort()->values()->all()));

        $res = $this->actingAs($this->staff(['customer.export']))
            ->post(route('admin.events.reservations-export.csv'), [
                'event_ids' => [$mine->event_id, $other->event_id, $noShop->event_id],
                'columns' => ['id'],
            ]);
        $res->assertOk();
        $ids = $this->csvReservationIds($res->streamedContent());
        $this->assertContains($mine->id, $ids);
        $this->assertContains($noShop->id, $ids);
        $this->assertNotContains($other->id, $ids);

        // 全店舗グループを見られる人は、他グループの予約も出る
        $res = $this->actingAs($this->staff(['customer.export', 'group.viewall']))
            ->post(route('admin.events.reservations-export.csv'), [
                'event_ids' => [$mine->event_id, $other->event_id],
                'columns' => ['id'],
            ]);
        $this->assertContains($other->id, $this->csvReservationIds($res->streamedContent()));
    }

    /** CSV の1列目（予約 ID）を取り出す */
    private function csvReservationIds(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $lines = array_values(array_filter(preg_split('/\r\n|\n/', $csv)));
        array_shift($lines);

        return array_map(fn ($line) => (int) str_getcsv($line)[0], $lines);
    }

    // ───────── 5. 店舗グループの確認 ─────────

    public function test_other_group_customer_is_forbidden_without_viewall(): void
    {
        $mine = Customer::create(['name' => 'Aさん', 'shop_id' => $this->okayama->id]);
        $other = Customer::create(['name' => 'Bさん', 'shop_id' => $this->fukui->id]);
        $noShop = Customer::create(['name' => 'Cさん', 'shop_id' => null]);

        $staff = $this->staff();
        $this->actingAs($staff)->get(route('admin.customers.show', $mine))->assertOk();
        $this->actingAs($staff)->get(route('admin.customers.show', $noShop))->assertOk();
        $this->actingAs($staff)->get(route('admin.customers.show', $other))->assertForbidden();
        $this->actingAs($staff)->delete(route('admin.customers.destroy', $other))->assertForbidden();
        $this->assertDatabaseHas('customers', ['id' => $other->id]);

        $this->actingAs($this->staff(['group.viewall']))->get(route('admin.customers.show', $other))->assertOk();
        $this->actingAs($this->legacyManager(LegacyRolePermissions::ATTENDANCE_MANAGER))->get(route('admin.customers.show', $other))->assertOk();
    }

    public function test_other_group_reservation_is_forbidden_without_viewall(): void
    {
        $mine = $this->reservationAt($this->okayama);
        $other = $this->reservationAt($this->fukui);
        $noShop = $this->reservationAt(null);

        $staff = $this->staff();
        $this->actingAs($staff)->get(route('admin.reservations.show', $mine))->assertOk();
        $this->actingAs($staff)->get(route('admin.reservations.show', $noShop))->assertOk();
        $this->actingAs($staff)->get(route('admin.reservations.show', $other))->assertForbidden();

        $this->actingAs($this->staff(['group.viewall']))->get(route('admin.reservations.show', $other))->assertOk();
        $this->actingAs($this->legacyManager(LegacyRolePermissions::ATTENDANCE_MANAGER))->get(route('admin.reservations.show', $other))->assertOk();
    }

    /**
     * {customer}・{reservation} を受け取る管理画面のルートは、すべて shop.group を通り、
     * コントローラが Customer・EventReservation として受け取っている（確認の抜けがない）。
     */
    public function test_all_admin_customer_and_reservation_routes_are_group_checked(): void
    {
        $checked = 0;
        foreach (Route::getRoutes() as $r) {
            $params = $r->parameterNames();
            $targets = array_intersect($params, ['customer', 'reservation']);
            if (! str_starts_with((string) $r->getName(), 'admin.') || $targets === []) {
                continue;
            }
            $this->assertContains('shop.group', $r->gatherMiddleware(), $r->getName().' にグループの確認がない');

            $types = [];
            foreach ($r->signatureParameters() as $p) {
                $types[$p->getName()] = $p->getType()?->getName();
            }
            foreach ($targets as $name) {
                $expected = $name === 'customer' ? Customer::class : EventReservation::class;
                $this->assertSame($expected, $types[$name] ?? null, $r->getName()." の {$name} がモデルで受け取られていない");
                $checked++;
            }
        }
        $this->assertGreaterThan(10, $checked);
    }

    // ───────── 6. 操作ログ ─────────

    public function test_activity_logs_require_log_view(): void
    {
        $log = ActivityLog::create([
            'user_id' => null,
            'shop_id' => null,
            'action_type' => 'view',
            'resource_type' => 'Customer',
            'resource_id' => 1,
            'route_name' => 'admin.customers.show',
            'url' => 'https://example.test/admin/customers/1',
            'method' => 'GET',
            'description' => 'log',
        ]);

        $staff = $this->staff();
        $this->actingAs($staff)->get(route('admin.activity-logs.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.activity-logs.show', $log))->assertForbidden();
        $this->actingAs($staff)->delete(route('admin.activity-logs.unblock', '192.0.2.1'))->assertForbidden();

        $this->actingAs($this->staff(['log.view']))->get(route('admin.activity-logs.index'))->assertOk();
        $this->actingAs($this->staff(['log.view']))->get(route('admin.activity-logs.show', $log))->assertOk();
        $this->actingAs($this->legacyManager(LegacyRolePermissions::SHOP_MANAGER))->get(route('admin.activity-logs.index'))->assertOk();
    }

    // ───────── メニュー：画面に渡す権限一覧 ─────────

    public function test_permissions_passed_to_pages_follow_grants(): void
    {
        $this->actingAs($this->staff())->get(route('admin.customers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.permissions', fn ($p) => ! collect($p)->intersect(['shop.manage', 'line.broadcast', 'customer.export', 'log.view'])->count()));

        $this->actingAs($this->legacyManager(LegacyRolePermissions::SHOP_MANAGER))->get(route('admin.customers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.permissions', fn ($p) => collect($p)->intersect(['shop.manage', 'line.broadcast', 'customer.export', 'log.view'])->count() === 4));
    }
}
