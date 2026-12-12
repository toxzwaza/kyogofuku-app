<?php

namespace Tests\Feature\Admin;

use App\Models\Event;
use App\Models\EventReservation;
use App\Models\EventTimeslot;
use App\Models\Shop;
use App\Models\User;
use App\Models\Venue;
use App\Services\Event\EventPublicPageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 予約フォームの「日程が合わない方はこちら」の行き先（イベントごとに管理画面で入れる）と、
 * 会場ごとの空き具合の元になる残り枠（会場ごとに数える）を確かめる
 */
class EventScheduleMismatchUrlTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        $shop = Shop::create(['name' => 'テスト店', 'is_active' => true]);
        $user = User::factory()->create(['attendance_role' => 'manager']);
        $user->shops()->attach($shop->id);

        return $user;
    }

    private function event(): Event
    {
        return Event::create([
            'slug' => 'm-'.str_replace('.', '', uniqid('', true)), 'title' => '日程テスト', 'form_type' => 'reservation',
        ]);
    }

    public function test_行き先を保存でき_httpでないものは弾き_送らなければ変えない(): void
    {
        $user = $this->manager();
        $event = $this->event();
        $payload = fn (array $extra) => array_merge([
            'title' => '日程テスト', 'slug' => $event->slug, 'form_type' => 'reservation', 'is_public' => true,
        ], $extra);

        $this->actingAs($user)->put(route('admin.events.update', $event), $payload(['schedule_mismatch_url' => 'javascript:alert(1)']))
            ->assertSessionHasErrors('schedule_mismatch_url');
        $this->assertNull($event->fresh()->schedule_mismatch_url);

        $url = 'https://kyogofuku-event.com/event/reservation_store';
        $this->actingAs($user)->put(route('admin.events.update', $event), $payload(['schedule_mismatch_url' => $url]))
            ->assertSessionHasNoErrors();
        $this->assertSame($url, $event->fresh()->schedule_mismatch_url);

        // 項目を送らない更新（旧画面など）では変えない
        $this->actingAs($user)->put(route('admin.events.update', $event), $payload([]))
            ->assertSessionHasNoErrors();
        $this->assertSame($url, $event->fresh()->schedule_mismatch_url);

        // 空にするとリンクを出さない
        $this->actingAs($user)->put(route('admin.events.update', $event), $payload(['schedule_mismatch_url' => '']))
            ->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->schedule_mismatch_url);
    }

    public function test_公開ページの残り枠は同じ時刻でも会場ごとに数える(): void
    {
        $event = $this->event();
        $event->update(['is_public' => true]);
        $a = Venue::create(['name' => '城東店', 'is_active' => true]);
        $b = Venue::create(['name' => '岡山店', 'is_active' => true]);
        $start = now()->addDays(5)->setTime(10, 0)->format('Y-m-d H:i:s');
        foreach ([$a, $b] as $venue) {
            EventTimeslot::create(['event_id' => $event->id, 'venue_id' => $venue->id, 'start_at' => $start, 'capacity' => 2, 'is_active' => true]);
        }
        foreach ([1, 2] as $i) {
            EventReservation::create([
                'event_id' => $event->id, 'venue_id' => $a->id, 'reservation_datetime' => $start,
                'name' => "予約{$i}", 'email' => "r{$i}@example.com", 'phone' => '09000000000',
            ]);
        }

        $payload = app(EventPublicPageService::class)->buildShowPayload($event->fresh());
        $slots = collect(json_decode(json_encode($payload['timeslots']), true))->keyBy('venue_id');

        $this->assertSame(0, $slots[$a->id]['remaining_capacity']);
        $this->assertSame(2, $slots[$b->id]['remaining_capacity']);
    }
}
