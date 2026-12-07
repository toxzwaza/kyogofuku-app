<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventReservation;
use App\Models\GoogleCalendarEventSync;
use App\Models\Shop;
use App\Models\StaffSchedule;
use App\Models\User;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * イベントごとのカレンダーの色：状態を変えたときの塗り直し・まとめて送り直すコマンド・イベント画面の入力チェック
 * Google へは送らない（送る部分を偽物に差し替え、念のため Google のトークンも空にする）
 */
class GoogleCalendarEventColorResyncTest extends TestCase
{
    use RefreshDatabase;

    private FakeCalendarSync $fake;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();

        // 偽物の差し替えが漏れても本物の Google に届かないように、トークンを空にする
        config([
            'services.google.calendar_refresh_token' => null,
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->fake = new FakeCalendarSync();
        $this->app->instance(GoogleCalendarSyncService::class, $this->fake);

        $this->shop = Shop::create(['name' => 'テスト店', 'is_active' => true, 'google_calendar_id' => 'test-calendar']);
    }

    private function event(string $formType = 'reservation', ?int $colorId = 4): Event
    {
        return Event::create([
            'slug' => 'c-'.str_replace('.', '', uniqid('', true)), 'title' => '色テスト', 'form_type' => $formType,
            'google_calendar_color_id' => $colorId,
        ]);
    }

    /** 予約と、カレンダーに入っている印（同期の記録）つきの予定を作る */
    private function reservation(Event $event, string $datetime, string $status = '未対応', bool $synced = true, bool $canceled = false): EventReservation
    {
        $reservation = EventReservation::create([
            'event_id' => $event->id,
            'name' => 'Aさん',
            'email' => 'a@example.com',
            'phone' => '09000000000',
            'status' => $status,
            'reservation_datetime' => $datetime,
            'cancel_flg' => $canceled,
        ]);
        $schedule = StaffSchedule::create([
            'user_id' => User::factory()->create()->id,
            'event_reservation_id' => $reservation->id,
            'title' => 'Aさん/予約',
            'start_at' => $datetime,
            'end_at' => date('Y-m-d H:i:s', strtotime($datetime) + 3600),
            'sync_to_google_calendar' => true,
        ]);
        if ($synced) {
            GoogleCalendarEventSync::create([
                'staff_schedule_id' => $schedule->id,
                'shop_id' => $this->shop->id,
                'google_event_id' => 'g-'.$schedule->id,
                'google_calendar_id' => 'test-calendar',
            ]);
        }

        return $reservation;
    }

    public function test_状態を変えると記号を付け直して送り直す(): void
    {
        $user = User::factory()->create(['attendance_role' => 'manager']);
        $user->shops()->attach($this->shop->id);
        $reservation = $this->reservation($this->event(), now()->addDays(3)->format('Y-m-d 10:00:00'));

        $this->actingAs($user)
            ->patch(route('admin.reservations.status.update', $reservation), ['status' => '確認中'])
            ->assertSessionHasNoErrors();

        // 予約を更新すると予定の件名の作り直しでも送ることがあるので、最後に送った中身で確かめる
        $this->assertNotEmpty($this->fake->sent);
        $last = end($this->fake->sent);
        $this->assertStringStartsWith('○ ', $last['summary']);
        $this->assertSame('4', $last['color']);

        $this->fake->sent = [];
        $this->actingAs($user)
            ->patch(route('admin.reservations.status.update', $reservation), ['status' => '対応完了済み'])
            ->assertSessionHasNoErrors();

        $last = end($this->fake->sent);
        $this->assertStringStartsWith('◎ ', $last['summary']);
        $this->assertSame('4', $last['color']);
    }

    public function test_dry_runは件数と一覧だけで何も送らず個人名も出さない(): void
    {
        $event = $this->event();
        $future = $this->reservation($event, now()->addDays(2)->format('Y-m-d 10:00:00'), '確認中');
        $this->reservation($event, now()->format('Y-m-d 18:00:00'));                       // 今日：対象
        $this->reservation($event, now()->subDay()->format('Y-m-d 10:00:00'));             // 過去：対象外
        $this->reservation($event, now()->addDays(4)->format('Y-m-d 10:00:00'), synced: false);   // 未送信：対象外
        $this->reservation($event, now()->addDays(5)->format('Y-m-d 10:00:00'), canceled: true);  // キャンセル：対象外
        $this->reservation($this->event(), now()->addDays(2)->format('Y-m-d 10:00:00'));  // 別のイベント：対象外

        $this->artisan('calendar:resync-event-colors', ['--event' => $event->id, '--dry-run' => true])
            ->expectsOutputToContain('送り直す予定：2件')
            ->expectsOutputToContain('カレンダーにまだ入っていない予定 1件は対象外')
            ->expectsOutputToContain('--dry-run のため')
            ->doesntExpectOutputToContain('Aさん')
            ->assertSuccessful();

        $this->assertSame([], $this->fake->sent);
        $this->assertNotNull($future->schedule);
    }

    public function test_コマンドは今日以降の対象だけを送り直す(): void
    {
        $event = $this->event('reservation', 2);
        $a = $this->reservation($event, now()->addDays(2)->format('Y-m-d 10:00:00'), '確認中');
        $b = $this->reservation($event, now()->addDays(3)->format('Y-m-d 10:00:00'), '対応完了済み');
        $this->reservation($event, now()->subDays(2)->format('Y-m-d 10:00:00'));

        $this->artisan('calendar:resync-event-colors', ['--event' => $event->id, '--sleep' => 0])
            ->expectsOutputToContain('送り直した予定：2件')
            ->assertSuccessful();

        $sent = collect($this->fake->sent)->keyBy('schedule_id');
        $this->assertCount(2, $sent);
        $this->assertSame('○ Aさん/予約', $sent[$a->schedule->id]['summary']);
        $this->assertSame('◎ Aさん/予約', $sent[$b->schedule->id]['summary']);
        $this->assertSame('2', $sent[$a->schedule->id]['color']);
    }

    public function test_コマンドはイベントの指定が要る(): void
    {
        $this->artisan('calendar:resync-event-colors', ['--dry-run' => true])->assertFailed();
        $this->artisan('calendar:resync-event-colors', ['--event' => 999999, '--dry-run' => true])->assertFailed();
        $this->artisan('calendar:resync-event-colors', ['--event' => $this->event('contact')->id, '--dry-run' => true])->assertFailed();
    }

    public function test_イベント画面で色を保存でき範囲外は弾き送らなければ変えない(): void
    {
        $user = User::factory()->create(['attendance_role' => 'manager']);
        $user->shops()->attach($this->shop->id);
        $event = $this->event('reservation', null);
        $payload = fn (array $extra) => array_merge([
            'title' => '色テスト', 'slug' => $event->slug, 'form_type' => 'reservation', 'is_public' => true,
        ], $extra);

        $this->actingAs($user)->put(route('admin.events.update', $event), $payload(['google_calendar_color_id' => 12]))
            ->assertSessionHasErrors('google_calendar_color_id');
        $this->assertNull($event->fresh()->google_calendar_color_id);

        $this->actingAs($user)->put(route('admin.events.update', $event), $payload(['google_calendar_color_id' => 9]))
            ->assertSessionHasNoErrors();
        $this->assertSame(9, $event->fresh()->google_calendar_color_id);

        // 色の項目を送らない更新（旧画面など）では変えない
        $this->actingAs($user)->put(route('admin.events.update', $event), $payload([]))
            ->assertSessionHasNoErrors();
        $this->assertSame(9, $event->fresh()->google_calendar_color_id);

        // 「自動」に戻す
        $this->actingAs($user)->put(route('admin.events.update', $event), $payload(['google_calendar_color_id' => null]))
            ->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->google_calendar_color_id);
    }
}

/**
 * Google に送らず、送るはずだった中身（件名・色）を貯めるだけの偽物
 */
class FakeCalendarSync extends GoogleCalendarSyncService
{
    /** @var list<array{schedule_id:int, shop_id:int, summary:string, color:?string}> */
    public array $sent = [];

    protected function getShopsForSchedule(StaffSchedule $schedule): array
    {
        return GoogleCalendarEventSync::where('staff_schedule_id', $schedule->id)
            ->with('shop')->get()->pluck('shop')->filter()->values()->all();
    }

    protected function syncToShopCalendar(StaffSchedule $schedule, Shop $shop): void
    {
        $event = $this->buildCalendarEvent($schedule);
        $this->sent[] = [
            'schedule_id' => $schedule->id,
            'shop_id' => $shop->id,
            'summary' => $event->getSummary(),
            'color' => $event->getColorId(),
        ];
    }

    protected function deleteFromShopCalendar(GoogleCalendarEventSync $sync): void
    {
    }
}
