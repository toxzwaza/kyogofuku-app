<?php

namespace Tests\Feature\Admin;

use App\Models\Meibo\MeiboLabel;
use App\Models\Meibo\MeiboPerson;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 名簿のラベル（作る・名前を変える・消す・1 人に付け外し・絞り込みに合う人へ一括・一覧の絞り込み・CSV）。人はすべて架空。
 */
class MeiboLabelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meibo.data_source' => 'db']);
    }

    private function manager(): User
    {
        $user = User::factory()->create(['attendance_role' => 'manager']);
        $user->shops()->attach(Shop::create(['name' => 'テスト店', 'is_active' => true])->id);

        return $user;
    }

    private function asManager(): static
    {
        return $this->actingAs($this->manager());
    }

    private function attach(MeiboLabel $l, MeiboPerson $p, string $note = ''): void
    {
        DB::table('meibo_label_person')->insert(['label_id' => $l->id, 'person_id' => $p->id, 'note' => $note, 'created_at' => now()]);
    }

    private function labelIdsOf(MeiboPerson $p): array
    {
        return DB::table('meibo_label_person')->where('person_id', $p->id)->orderBy('label_id')->pluck('label_id')->map(fn ($v) => (int) $v)->all();
    }

    // ---------------------------------------------------------------- 作る・変える・消す

    public function test_create_rename_and_name_taken(): void
    {
        $res = $this->asManager()->postJson(route('admin.meibo.data.person-labels.store'), ['name' => '  架空の印  ', 'color' => 'blue'])->assertCreated();
        $res->assertJsonPath('name', '架空の印')->assertJsonPath('color', 'blue')->assertJsonPath('count', 0);
        $id = $res->json('id');

        $this->asManager()->postJson(route('admin.meibo.data.person-labels.store'), ['name' => '架空の印'])
            ->assertStatus(409)->assertJsonPath('code', 'name_taken');
        $this->asManager()->postJson(route('admin.meibo.data.person-labels.store'), ['name' => ''])->assertStatus(422);
        $this->asManager()->postJson(route('admin.meibo.data.person-labels.store'), ['name' => '色が変', 'color' => 'black'])->assertStatus(422);

        $other = MeiboLabel::create(['name' => 'ほかの印']);
        $this->asManager()->putJson(route('admin.meibo.data.person-labels.update', $id), ['name' => 'ほかの印'])
            ->assertStatus(409)->assertJsonPath('code', 'name_taken');
        $this->asManager()->putJson(route('admin.meibo.data.person-labels.update', $id), ['name' => '新しい名前', 'color' => 'green'])
            ->assertOk()->assertJsonPath('name', '新しい名前')->assertJsonPath('color', 'green');

        $list = $this->asManager()->getJson(route('admin.meibo.data.person-labels.index'))->assertOk()->json();
        $this->assertSame(['ほかの印', '新しい名前'], array_column($list, 'name'));
        $this->assertSame($other->id, $list[0]['id']);
    }

    public function test_delete_removes_only_the_label_and_returns_count(): void
    {
        $l = MeiboLabel::create(['name' => '消す印']);
        $keep = MeiboLabel::create(['name' => '残す印']);
        [$a, $b] = MeiboPerson::factory()->count(2)->create();
        $this->attach($l, $a);
        $this->attach($l, $b);
        $this->attach($keep, $a);

        $this->asManager()->getJson(route('admin.meibo.data.person-labels.index'))->assertJsonPath('1.count', 2);
        $this->asManager()->deleteJson(route('admin.meibo.data.person-labels.destroy', $l))->assertOk()->assertJsonPath('removed', 2);

        $this->assertSame(2, MeiboPerson::count());
        $this->assertSame([$keep->id], $this->labelIdsOf($a));
        $this->assertSame([], $this->labelIdsOf($b));
    }

    // ---------------------------------------------------------------- 1 人に付け外し

    public function test_attach_and_detach_one_person(): void
    {
        $l = MeiboLabel::create(['name' => '架空の印', 'color' => 'red']);
        $p = MeiboPerson::factory()->create();
        $before = $p->only(['master_code', 'source_versions', 'dm_status', 'dm_note']);

        $this->asManager()->postJson(route('admin.meibo.data.persons.labels.attach', [$p, $l]))
            ->assertOk()->assertJsonPath('labels.0.name', '架空の印')->assertJsonPath('labels.0.color', 'red');
        // もう付いていれば重ねない
        $this->asManager()->postJson(route('admin.meibo.data.persons.labels.attach', [$p, $l]))->assertOk();
        $this->assertSame(1, DB::table('meibo_label_person')->count());

        $this->asManager()->getJson(route('admin.meibo.data.persons.show', $p))->assertJsonPath('labels.0.id', $l->id);

        $this->asManager()->deleteJson(route('admin.meibo.data.persons.labels.detach', [$p, $l]))->assertOk()->assertJsonPath('labels', []);
        $this->assertSame(0, DB::table('meibo_label_person')->count());
        // 統合ID・出所・DM 状態には触らない
        $this->assertSame($before, $p->fresh()->only(array_keys($before)));
    }

    // ---------------------------------------------------------------- 一括

    public function test_bulk_attach_only_to_filtered_people_and_keeps_existing_note(): void
    {
        $l = MeiboLabel::create(['name' => '架空の印']);
        $fukui = MeiboPerson::factory()->count(3)->create(['pref' => '福井県', 'seijin_year' => 2029]);
        $fukuiOther = MeiboPerson::factory()->create(['pref' => '福井県', 'seijin_year' => 2030]);
        $okayama = MeiboPerson::factory()->create(['pref' => '岡山県', 'seijin_year' => 2029]);
        $this->attach($l, $fukui[0], '前からのメモ');
        $f = ['pref' => '福井県', 'seijin_year' => 2029];

        $this->asManager()->getJson(route('admin.meibo.data.person-labels.bulk-preview', ['label' => $l->id] + $f))
            ->assertOk()->assertExactJson(['matched' => 3, 'already' => 1, 'to_attach' => 2]);

        // 見せた人数と違えば 409（その間に名簿が変わった）
        $this->asManager()->postJson(route('admin.meibo.data.person-labels.bulk', $l), $f + ['action' => 'attach', 'expected_count' => 5])
            ->assertStatus(409)->assertJsonPath('code', 'count_changed')->assertJsonPath('counts.matched', 3);
        $this->assertSame(1, DB::table('meibo_label_person')->count());

        $this->asManager()->postJson(route('admin.meibo.data.person-labels.bulk', $l), $f + ['action' => 'attach', 'expected_count' => 3])
            ->assertOk()->assertJsonPath('changed', 2)->assertJsonPath('already', 3);

        foreach ($fukui as $p) {
            $this->assertSame([$l->id], $this->labelIdsOf($p));
        }
        $this->assertSame([], $this->labelIdsOf($fukuiOther));
        $this->assertSame([], $this->labelIdsOf($okayama));
        $this->assertSame('前からのメモ', DB::table('meibo_label_person')->where('person_id', $fukui[0]->id)->value('note'));

        // もう一度付けても増えない
        $this->asManager()->postJson(route('admin.meibo.data.person-labels.bulk', $l), $f + ['action' => 'attach', 'expected_count' => 3])
            ->assertOk()->assertJsonPath('changed', 0);
        $this->assertSame(3, DB::table('meibo_label_person')->count());
    }

    public function test_bulk_with_keyword_and_label_filter_and_detach(): void
    {
        $l = MeiboLabel::create(['name' => '付ける印']);
        $src = MeiboLabel::create(['name' => '元の印']);
        $a = MeiboPerson::factory()->create(['name' => '架空　一花']);
        $b = MeiboPerson::factory()->create(['name' => '架空　二葉']);
        $c = MeiboPerson::factory()->create(['name' => '別名　三咲']);
        $this->attach($src, $a);
        $this->attach($src, $c);

        // 「元の印」が付いていて、氏名に「架空」を含む人 → a だけ
        $f = ['labels' => (string) $src->id, 'q' => '架空'];
        $this->asManager()->postJson(route('admin.meibo.data.person-labels.bulk', $l), $f + ['action' => 'attach', 'expected_count' => 1])
            ->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame([$l->id, $src->id], $this->labelIdsOf($a));
        $this->assertSame([], $this->labelIdsOf($b));
        $this->assertSame([$src->id], $this->labelIdsOf($c));

        // 外す：条件に合う人からだけ外れる
        $this->attach($l, $c);
        $this->asManager()->postJson(route('admin.meibo.data.person-labels.bulk', $l), $f + ['action' => 'detach', 'expected_count' => 1])
            ->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame([$src->id], $this->labelIdsOf($a));
        $this->assertSame([$l->id, $src->id], $this->labelIdsOf($c));

        $this->asManager()->postJson(route('admin.meibo.data.person-labels.bulk', $l), ['action' => 'erase', 'expected_count' => 0])->assertStatus(422);
    }

    // ---------------------------------------------------------------- 絞り込み・CSV

    public function test_list_filters_by_any_of_labels_with_other_filters(): void
    {
        $x = MeiboLabel::create(['name' => 'X']);
        $y = MeiboLabel::create(['name' => 'Y']);
        $px = MeiboPerson::factory()->create(['pref' => '福井県']);
        $py = MeiboPerson::factory()->create(['pref' => '福井県']);
        $pxy = MeiboPerson::factory()->create(['pref' => '岡山県']);
        MeiboPerson::factory()->create(['pref' => '福井県']);
        $this->attach($x, $px);
        $this->attach($y, $py);
        $this->attach($x, $pxy);
        $this->attach($y, $pxy);

        $ids = fn ($q) => collect($this->asManager()->getJson(route('admin.meibo.data.persons.ids', $q))->assertOk()->json('ids'))->sort()->values()->all();

        $this->assertSame([$px->id, $pxy->id], $ids(['labels' => (string) $x->id]));
        // 複数は「どれかが付いている人」
        $this->assertSame([$px->id, $py->id, $pxy->id], $ids(['labels' => "{$x->id},{$y->id}"]));
        // ほかの絞り込みと組み合わせる
        $this->assertSame([$px->id, $py->id], $ids(['labels' => "{$x->id},{$y->id}", 'pref' => '福井県']));
        $this->asManager()->getJson(route('admin.meibo.data.persons.index', ['labels' => (string) $x->id]))
            ->assertJsonPath('total', 2);
    }

    public function test_csv_has_labels_column(): void
    {
        $a = MeiboLabel::create(['name' => 'あの印']);
        $b = MeiboLabel::create(['name' => 'いの印']);
        $p1 = MeiboPerson::factory()->create(['zip' => '910-0001']);
        $p2 = MeiboPerson::factory()->create(['zip' => '910-0002']);
        $this->attach($b, $p1);
        $this->attach($a, $p1);

        $res = $this->asManager()->post(route('admin.meibo.data.export'), [
            'ids' => [$p1->id, $p2->id],
            'preset' => 'address',
            'columns' => ['master_code', 'labels'],
        ], ['Accept' => 'application/json'])->assertOk();

        $rows = array_map('str_getcsv', array_values(array_filter(preg_split("/\r?\n/", substr($res->streamedContent(), 3)))));
        $this->assertSame(['統合ID', 'ラベル'], $rows[0]);
        $this->assertSame([$p1->master_code, 'あの印、いの印'], $rows[1]);
        $this->assertSame([$p2->master_code, ''], $rows[2]);
    }

    public function test_label_routes_are_closed_while_dummy(): void
    {
        config(['meibo.data_source' => 'dummy']);
        $this->asManager()->getJson(route('admin.meibo.data.person-labels.index'))->assertNotFound();
    }
}
