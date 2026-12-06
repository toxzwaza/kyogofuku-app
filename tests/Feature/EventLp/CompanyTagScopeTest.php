<?php

namespace Tests\Feature\EventLp;

use App\Models\Event;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 社内共通 GTM（GA4・Clarity）を読む画面の範囲。
 *
 * お客さま向けの LP では読み、ログインが要る社内用の画面（管理画面・出勤など）と
 * ログイン画面では読まない（Clarity の録画にお客さま・職員の情報を映さないため）。
 */
class CompanyTagScopeTest extends TestCase
{
    use RefreshDatabase;

    private const COMPANY_GTM = 'GTM-COMPANY1';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.company_gtm_id' => self::COMPANY_GTM]);
    }

    private function staff(): User
    {
        $user = User::factory()->create(['attendance_role' => 'manager']);
        $shop = Shop::create(['name' => 'テスト店', 'is_active' => true]);
        $user->shops()->attach($shop->id);

        return $user;
    }

    public function test_lp_loads_company_gtm(): void
    {
        Event::create([
            'slug' => 'open-event',
            'title' => '振袖展示会',
            'description' => '',
            'form_type' => 'reservation',
            'is_public' => true,
        ]);

        $this->get('/event/open-event')
            ->assertOk()
            ->assertSee('googletagmanager.com/gtm.js', false)
            ->assertSee(self::COMPANY_GTM, false);
    }

    public function test_login_page_does_not_load_company_gtm(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee(self::COMPANY_GTM, false)
            ->assertDontSee('googletagmanager.com', false);
    }

    public static function internalPages(): array
    {
        return [
            '管理画面（イベント一覧）' => ['/admin/events'],
            '管理画面（顧客一覧）' => ['/admin/customers'],
            '出勤' => ['/attendance'],
            '出勤の履歴' => ['/attendance/history'],
            'プロフィール' => ['/profile'],
        ];
    }

    /**
     * @dataProvider internalPages
     */
    public function test_internal_pages_do_not_load_company_gtm(string $path): void
    {
        $this->actingAs($this->staff())
            ->get($path)
            ->assertOk()
            ->assertDontSee(self::COMPANY_GTM, false)
            ->assertDontSee('googletagmanager.com', false)
            ->assertDontSee('clarity.ms', false);
    }
}
