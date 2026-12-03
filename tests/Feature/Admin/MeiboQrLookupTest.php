<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Meibo\MeiboDmLog;
use App\Models\Meibo\MeiboPerson;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 名簿一覧の「QRで探す」：宛名ラベルの QR（統合ID の文字列そのもの）・手入力の統合ID で 1 人を探す照会。
 * データはすべて架空（Factory）。読むだけで名簿は変えない・番号を操作ログに残さないことも確かめる。
 */
class MeiboQrLookupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meibo.data_source' => 'db']);
    }

    private function user(?string $role = 'manager'): User
    {
        $user = User::factory()->create(['attendance_role' => $role]);
        $shop = Shop::create(['name' => 'テスト店', 'is_active' => true]);
        $user->shops()->attach($shop->id);

        return $user;
    }

    private function lookup(mixed $code, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user())->postJson(route('admin.meibo.data.persons.lookup'), ['code' => $code]);
    }

    public function test_finds_one_person_by_exact_master_code(): void
    {
        $p = MeiboPerson::factory()->create(['master_code' => 'M000123', 'name' => '架空　花子']);
        MeiboPerson::factory()->create(['master_code' => 'M000124']);

        $this->lookup('M000123')->assertOk()
            ->assertJsonPath('id', $p->id)
            ->assertJsonPath('code', 'M000123')
            ->assertJsonPath('name', '架空　花子')
            ->assertJsonStructure(['id', 'code', 'name', 'kana', 'zip', 'address', 'dm_status', 'labels']);

        // 前後の空白・改行（読み取り機の付ける改行など）は外して探す
        $this->lookup(" M000123\n")->assertOk()->assertJsonPath('id', $p->id);
    }

    public function test_not_found_is_404_with_code(): void
    {
        MeiboPerson::factory()->create(['master_code' => 'M000123']);

        $this->lookup('M999999')->assertNotFound()->assertJsonPath('code', 'not_found');
        // 前方一致・部分一致では当てない
        $this->lookup('M00012')->assertNotFound()->assertJsonPath('code', 'not_found');
        // 大文字・小文字が違えば別の番号（DB の照合順序に任せない）
        $this->lookup('m000123')->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_rejects_other_shapes_as_invalid_format(): void
    {
        MeiboPerson::factory()->create(['master_code' => 'M000123']);

        foreach ([
            'https://example.com/M000123', // URL は開かず、統合ID とも見なさない
            'M0001234567890',               // 12 文字より長い
            'M000123;DROP',                 // 決まった字以外
            'Ｍ０００１２３',                 // 全角
            '',
            '   ',
            null,
            ['M000123'],
            123,
        ] as $code) {
            $this->lookup($code)->assertStatus(422)->assertJsonPath('code', 'invalid_format');
        }
    }

    public function test_only_managers_and_logged_in_users_can_lookup(): void
    {
        MeiboPerson::factory()->create(['master_code' => 'M000123']);

        $this->lookup('M000123', $this->user(null))->assertForbidden();

        auth()->logout();
        $this->postJson(route('admin.meibo.data.persons.lookup'), ['code' => 'M000123'])->assertUnauthorized();
    }

    public function test_closed_while_dummy(): void
    {
        config(['meibo.data_source' => 'dummy']);
        MeiboPerson::factory()->create(['master_code' => 'M000123']);

        $this->lookup('M000123')->assertNotFound()->assertJsonMissingPath('id');
    }

    public function test_lookup_changes_nothing_and_leaves_no_activity_log(): void
    {
        $p = MeiboPerson::factory()->create(['master_code' => 'M000123', 'dm_status' => '送付可', 'dm_note' => '']);
        $before = $p->fresh()->toArray();

        $this->lookup('M000123')->assertOk();
        $this->lookup('M999999')->assertNotFound();
        $this->lookup('https://example.com/')->assertStatus(422);

        $this->assertSame($before, $p->fresh()->toArray());
        $this->assertSame(0, MeiboDmLog::count());
        $this->assertSame(0, ActivityLog::count());
    }
}
