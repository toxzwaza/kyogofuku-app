<?php

namespace Tests\Feature\PhotoSlot;

use App\Models\Customer;
use App\Models\PhotoSlot;
use App\Models\PhotoStudio;
use App\Models\Shop;
use App\Models\StaffSchedule;
use App\Models\User;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery;
use Tests\TestCase;

/**
 * 前撮り管理から枠を消す（前撮り機能作成-8）と、前撮り情報編集から登録を解除する（前撮り機能作成-9）。
 * 岡山・福井のどちらのグループでも同じに動くことを確かめる。
 */
class PhotoSlotDeleteReleaseTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array{user: User, shop: Shop, studio: PhotoStudio}> */
    private array $groups = [];
    private $google;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 09:00:00');
        // Google カレンダーへは送らない（呼ばれたかだけ確かめる）
        $this->google = $this->spy(GoogleCalendarSyncService::class);

        foreach (['okayama' => ['岡山店', '岡山スタジオ'], 'fukui' => ['福井店', '詩仙堂']] as $key => [$shopName, $studioName]) {
            $shop = Shop::create(['name' => $shopName, 'group_key' => $key, 'is_active' => true]);
            $user = User::factory()->create();
            $user->shops()->attach($shop->id);
            $studio = PhotoStudio::create([
                'name' => $studioName, 'shop_group' => $key, 'is_active' => true,
                'default_start_time' => '09:00', 'default_end_time' => '12:00', 'default_capacity' => 2,
            ]);
            $this->groups[$key] = compact('user', 'shop', 'studio');
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public static function groupProvider(): array
    {
        return [['okayama'], ['fukui']];
    }

    private function seats(PhotoStudio $studio, string $date, string $time, int $count): void
    {
        for ($seat = 1; $seat <= $count; $seat++) {
            PhotoSlot::create([
                'photo_studio_id' => $studio->id, 'shoot_date' => $date,
                'shoot_time' => $time.':00', 'seat_no' => $seat,
            ]);
        }
    }

    private function countAt(PhotoStudio $studio, string $date, string $time): int
    {
        return PhotoSlot::where('photo_studio_id', $studio->id)->whereDate('shoot_date', $date)->where('shoot_time', $time.':00')->count();
    }

    private function book(string $group, Customer $customer, string $time)
    {
        $g = $this->groups[$group];

        return $this->actingAs($g['user'])->post(route('admin.customers.photo-slots.store', $customer), [
            'details_undecided' => false,
            'shop_id' => $g['shop']->id,
            'photo_studio_id' => $g['studio']->id,
            'shoot_date' => '2026-12-05',
            'shoot_time' => $time,
        ]);
    }

    // ---- 枠の削除（-8） ----

    /** @dataProvider groupProvider */
    public function test_予約のない時刻の枠は席ごと全部消える(string $group): void
    {
        $g = $this->groups[$group];
        $this->seats($g['studio'], '2026-12-05', '10:00', 3);
        $this->seats($g['studio'], '2026-12-05', '10:30', 2);

        $this->actingAs($g['user'])
            ->deleteJson(route('admin.photo-slots.time-slot.destroy'), [
                'photo_studio_id' => $g['studio']->id, 'shoot_date' => '2026-12-05', 'shoot_time' => '10:00',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(0, $this->countAt($g['studio'], '2026-12-05', '10:00'));
        $this->assertSame(2, $this->countAt($g['studio'], '2026-12-05', '10:30')); // ほかの時刻は残る
    }

    /** @dataProvider groupProvider */
    public function test_予約が1人でも入っている時刻の枠は消えず_先に解除するよう出す(string $group): void
    {
        $g = $this->groups[$group];
        $this->seats($g['studio'], '2026-12-05', '10:00', 2);
        $customer = Customer::create(['name' => '山田 花子']);
        $this->book($group, $customer, '10:00')->assertSessionHasNoErrors();

        $this->actingAs($g['user'])
            ->deleteJson(route('admin.photo-slots.time-slot.destroy'), [
                'photo_studio_id' => $g['studio']->id, 'shoot_date' => '2026-12-05', 'shoot_time' => '10:00',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.error.0', '予約が入っている枠は削除できません。先に予約を解除してください。');

        $this->assertSame(2, $this->countAt($g['studio'], '2026-12-05', '10:00'));
        $this->assertSame(1, StaffSchedule::count());
    }

    public function test_ほかのグループのスタジオの枠は消せない(): void
    {
        $fukui = $this->groups['fukui']['studio'];
        $this->seats($fukui, '2026-12-05', '10:00', 1);

        $this->actingAs($this->groups['okayama']['user'])
            ->deleteJson(route('admin.photo-slots.time-slot.destroy'), [
                'photo_studio_id' => $fukui->id, 'shoot_date' => '2026-12-05', 'shoot_time' => '10:00',
            ])
            ->assertStatus(422);

        $this->assertSame(1, $this->countAt($fukui, '2026-12-05', '10:00'));
    }

    public function test_枠のない時刻を消そうとすると知らせる(): void
    {
        $g = $this->groups['okayama'];

        $this->actingAs($g['user'])
            ->deleteJson(route('admin.photo-slots.time-slot.destroy'), [
                'photo_studio_id' => $g['studio']->id, 'shoot_date' => '2026-12-05', 'shoot_time' => '10:00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('error');
    }

    public function test_予約の入った席1つを消そうとしても消えず_先に解除するよう出す(): void
    {
        $g = $this->groups['okayama'];
        $this->seats($g['studio'], '2026-12-05', '10:00', 1);
        $customer = Customer::create(['name' => '山田 花子']);
        $this->book('okayama', $customer, '10:00');
        $slot = PhotoSlot::where('customer_id', $customer->id)->firstOrFail();

        $this->actingAs($g['user'])
            ->from(route('admin.photo-slots.index'))
            ->delete(route('admin.photo-slots.destroy', $slot))
            ->assertSessionHasErrors(['error' => '予約が入っている枠は削除できません。先に予約を解除してください。']);

        $this->assertNotNull($slot->fresh());
    }

    // ---- 登録の解除（-9） ----

    /** @dataProvider groupProvider */
    public function test_解除すると枠は空きに戻り_前撮り未登録になり_予定とGoogleの予定が消える(string $group): void
    {
        $g = $this->groups[$group];
        $this->seats($g['studio'], '2026-12-05', '10:00', 2);
        $customer = Customer::create(['name' => '山田 花子']);
        $this->book($group, $customer, '10:00')->assertSessionHasNoErrors();
        $slot = PhotoSlot::where('customer_id', $customer->id)->firstOrFail();
        $schedule = StaffSchedule::where('photo_slot_id', $slot->id)->firstOrFail();

        $this->actingAs($g['user'])
            ->delete(route('admin.customers.photo-slots.release', [$customer, $slot]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.customers.show', $customer));

        $slot->refresh();
        $this->assertNull($slot->customer_id);          // 席は残って空きに戻る
        $this->assertSame(0, $slot->shops()->count());
        $this->assertSame(2, $this->countAt($g['studio'], '2026-12-05', '10:00'));
        $this->assertSame(0, $customer->photoSlots()->count()); // 前撮り未登録
        $this->assertSame(0, StaffSchedule::count());
        $this->google->shouldHaveReceived('deleteFromShopCalendars')
            ->with(Mockery::on(fn ($s) => $s instanceof StaffSchedule && $s->id === $schedule->id));
    }

    public function test_詳細未決定の登録を解除すると行が消える(): void
    {
        $g = $this->groups['fukui'];
        $customer = Customer::create(['name' => '山田 花子']);
        $this->actingAs($g['user'])->post(route('admin.customers.photo-slots.store', $customer), [
            'details_undecided' => true, 'shop_id' => $g['shop']->id,
        ])->assertSessionHasNoErrors();
        $slot = PhotoSlot::where('customer_id', $customer->id)->firstOrFail();

        $this->actingAs($g['user'])
            ->delete(route('admin.customers.photo-slots.release', [$customer, $slot]))
            ->assertSessionHasNoErrors();

        $this->assertNull($slot->fresh());
        $this->assertSame(0, $customer->photoSlots()->count());
    }

    public function test_ほかのグループの前撮りは解除できない(): void
    {
        $this->seats($this->groups['fukui']['studio'], '2026-12-05', '10:00', 1);
        $customer = Customer::create(['name' => '山田 花子']);
        $this->book('fukui', $customer, '10:00')->assertSessionHasNoErrors();
        $slot = PhotoSlot::where('customer_id', $customer->id)->firstOrFail();

        $this->actingAs($this->groups['okayama']['user'])
            ->from(route('admin.customers.show', $customer))
            ->delete(route('admin.customers.photo-slots.release', [$customer, $slot]))
            ->assertSessionHasErrors('error');

        $this->assertSame($customer->id, $slot->fresh()->customer_id);
        $this->assertSame(1, StaffSchedule::count());
    }

    public function test_別のお客様の前撮りは解除できない(): void
    {
        $g = $this->groups['okayama'];
        $this->seats($g['studio'], '2026-12-05', '10:00', 1);
        $customer = Customer::create(['name' => '山田 花子']);
        $other = Customer::create(['name' => '佐藤 太郎']);
        $this->book('okayama', $customer, '10:00');
        $slot = PhotoSlot::where('customer_id', $customer->id)->firstOrFail();

        $this->actingAs($g['user'])
            ->delete(route('admin.customers.photo-slots.release', [$other, $slot]))
            ->assertForbidden();

        $this->assertSame($customer->id, $slot->fresh()->customer_id);
    }
}
