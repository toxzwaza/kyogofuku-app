<?php

namespace Tests\Feature\EventLp;

use App\Models\Event;
use App\Models\EventImage;
use App\Models\Shop;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * イベントごとの LP の出し分け（config/lp_event_overrides.php）：
 * 予約ボタンの文言・FV を押すと予約フォーム・会場画像を押すと Google マップ。
 * 書いていないイベントは今までどおり（lpOverrides が null）。
 *
 * 外への通知は出さない：Mail::fake・Http::fake。DB は使い捨てのテスト用。
 */
class LpEventOverridesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::fake();
        Http::preventStrayRequests();
        config(['app.url' => 'https://example.com']);
    }

    /**
     * @return array{0: Event, 1: EventImage, 2: EventImage, 3: Venue, 4: Venue}
     */
    private function makeEvent(): array
    {
        $event = Event::create([
            'slug' => 'ev-'.uniqid(),
            'title' => '振袖大祭典 in 岡山',
            'description' => '',
            'form_type' => 'reservation',
            'is_public' => true,
        ]);
        $shop = Shop::create(['name' => '岡山店', 'is_active' => true]);
        $event->shops()->attach($shop->id);

        $fv = EventImage::create(['event_id' => $event->id, 'path' => "events/{$event->id}/fv.webp", 'storage_disk' => 'public', 'sort_order' => 1]);
        $venueImage = EventImage::create(['event_id' => $event->id, 'path' => "events/{$event->id}/venue.webp", 'storage_disk' => 'public', 'sort_order' => 2]);

        $okayama = Venue::create(['name' => '京呉服好一 岡山店', 'address' => '岡山県岡山市北区辰巳2-106', 'is_active' => true]);
        $joto = Venue::create(['name' => '京呉服好一 城東店', 'address' => '岡山県岡山市東区沼1310-1', 'is_active' => true]);
        $event->venues()->attach([$okayama->id, $joto->id]);

        return [$event, $fv, $venueImage, $okayama, $joto];
    }

    public function test_event_without_overrides_gets_null(): void
    {
        [$event] = $this->makeEvent();
        config(['lp_event_overrides.events' => []]);

        $this->get(route('event.show', ['slug' => $event->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Event/Show')
                ->where('lpOverrides', null)
            );
    }

    public function test_labels_and_image_actions_are_passed_for_configured_event(): void
    {
        [$event, $fv, $venueImage, $okayama, $joto] = $this->makeEvent();
        config(['lp_event_overrides.events' => [
            $event->id => [
                'cta_inline_label' => '空き状況を確認して予約',
                'cta_fixed_label' => '空き状況を確認して予約',
                'images' => [
                    $fv->id => ['action' => 'reserve'],
                    $venueImage->id => [
                        'action' => 'map_areas',
                        'areas' => [
                            ['venue_id' => $okayama->id, 'left' => 3, 'top' => 28.5, 'width' => 47, 'height' => 23],
                            ['venue_id' => $joto->id, 'left' => 50, 'top' => 28.5, 'width' => 47, 'height' => 23],
                            // このイベントに付いていない会場は出さない
                            ['venue_id' => 99999, 'left' => 3, 'top' => 58, 'width' => 94, 'height' => 25],
                        ],
                    ],
                    // 画像以外の動き（知らないもの）は渡さない
                    123456 => ['action' => 'unknown'],
                ],
            ],
        ]]);

        $this->get(route('event.show', ['slug' => $event->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Event/Show')
                ->where('lpOverrides.ctaInlineLabel', '空き状況を確認して予約')
                ->where('lpOverrides.ctaFixedLabel', '空き状況を確認して予約')
                ->where("lpOverrides.imageActions.{$fv->id}.type", 'reserve')
                ->where("lpOverrides.imageActions.{$venueImage->id}.type", 'map_areas')
                ->has("lpOverrides.imageActions.{$venueImage->id}.areas", 2)
                ->where(
                    "lpOverrides.imageActions.{$venueImage->id}.areas.0.url",
                    'https://www.google.com/maps/search/?api=1&query='.rawurlencode('京呉服好一 岡山店 岡山県岡山市北区辰巳2-106')
                )
                ->where("lpOverrides.imageActions.{$venueImage->id}.areas.0.label", '京呉服好一 岡山店の地図を開く')
                ->where("lpOverrides.imageActions.{$venueImage->id}.areas.1.left", 50)
                ->missing('lpOverrides.imageActions.123456')
            );
    }

    public function test_empty_labels_fall_back_to_default(): void
    {
        [$event, $fv] = $this->makeEvent();
        config(['lp_event_overrides.events' => [
            $event->id => [
                'cta_fixed_label' => '  ',
                'images' => [$fv->id => ['action' => 'reserve']],
            ],
        ]]);

        $this->get(route('event.show', ['slug' => $event->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lpOverrides.ctaInlineLabel', null)
                ->where('lpOverrides.ctaFixedLabel', null)
                ->where("lpOverrides.imageActions.{$fv->id}.type", 'reserve')
            );
    }

    public function test_okayama_config_points_to_existing_ids(): void
    {
        // 岡山（イベント53）の設定：FV（833）→予約、会場（773）→3会場の地図
        $conf = require base_path('config/lp_event_overrides.php');
        $okayama = $conf['events'][53];
        $this->assertSame('空き状況を確認して予約', $okayama['cta_inline_label']);
        $this->assertSame('空き状況を確認して予約', $okayama['cta_fixed_label']);
        $this->assertSame('reserve', $okayama['images'][833]['action']);
        $this->assertSame([1, 9, 17], array_column($okayama['images'][773]['areas'], 'venue_id'));
    }
}
