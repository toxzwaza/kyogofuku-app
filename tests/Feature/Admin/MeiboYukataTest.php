<?php

namespace Tests\Feature\Admin;

use App\Models\Meibo\MeiboLabel;
use App\Models\Meibo\MeiboPerson;
use App\Models\Shop;
use App\Models\User;
use App\Services\Meibo\MeiboCsvExport;
use App\Services\Meibo\MeiboYukataMarker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * 浴衣から来た人のラベル「浴衣きっかけ」（meibo:mark-yukata・一覧の絞り込み・CSV）。taskboard page-126。CSV・人はすべて架空。
 * きっかけの値はラベルの note（meibo_label_person.note）に入る。
 */
class MeiboYukataTest extends TestCase
{
    use RefreshDatabase;

    /** 最初の試験で RefreshDatabase が migrate を流すときの出力モックが残り、コマンドの出力が消えるのを防ぐ */
    public $mockConsoleOutput = false;

    private string $tmp;

    /** R11成人名簿.csv と同じ並びの見出し（12列目が「ゆかたきっかけ」） */
    private const HEADER = ['No.', 'ﾌﾘｶﾞﾅ', '氏名', '', '〒(印刷)', '住所１(印刷)', '住所２(印刷)', 'TEL.', 'TEL3.(印刷)', '保護者', '学校名', 'ゆかたきっかけ', ''];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/meibo_yukata_test_' . uniqid();
        mkdir($this->tmp);
        config(['meibo.backup_dir' => $this->tmp . '/backup', 'meibo.backup_keep_days' => 30, 'meibo.data_source' => 'db']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    /** R11成人名簿.csv と同じ形（CP932・見出し＋説明行）の架空 CSV */
    private function r11Csv(array $rows, bool $cp932 = true): string
    {
        $path = $this->tmp . '/r11_' . uniqid() . '.csv';
        $lines = [self::HEADER, ['', '', '', '', '（〒）', '（住所）', '', '', '', '', '', '', '']];
        foreach ($rows as $i => $r) {
            $lines[] = [
                (string) ($i + 1), $r['kana'] ?? '', $r['name'], '', $r['zip'] ?? '', $r['addr1'] ?? '', $r['addr2'] ?? '',
                $r['tel'] ?? '', $r['tel3'] ?? '', '', '架空高校', $r['yukata'] ?? '', '',
            ];
        }
        $fh = fopen('php://temp', 'w+');
        foreach ($lines as $l) {
            fputcsv($fh, $l);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        file_put_contents($path, $cp932 ? mb_convert_encoding($csv, 'CP932', 'UTF-8') : "\xEF\xBB\xBF" . $csv);

        return $path;
    }

    /** 架空の R11 の人。yukata_trigger を渡すと、その値を note にしてラベル「浴衣きっかけ」を付けておく */
    private function person(array $over = []): MeiboPerson
    {
        $trigger = $over['yukata_trigger'] ?? null;
        unset($over['yukata_trigger']);
        $p = MeiboPerson::factory()->r11()->create($over + [
            'name' => '架空　花子', 'kana' => 'カクウ　ハナコ', 'zip' => '910-0001', 'address' => '福井県福井市架空町1丁目2-3',
            'tel' => '0776-00-0001', 'mobile' => null,
        ]);
        if ($trigger !== null) {
            DB::table('meibo_label_person')->insert(['label_id' => $this->yukataLabel()->id, 'person_id' => $p->id, 'note' => $trigger, 'created_at' => now()]);
        }

        return $p;
    }

    private function yukataLabel(): MeiboLabel
    {
        return MeiboLabel::findOrCreateByName(MeiboLabel::YUKATA, 'pink');
    }

    /** その人のラベル「浴衣きっかけ」の note（付いていなければ null） */
    private function trig(MeiboPerson $p): ?string
    {
        $v = DB::table('meibo_label_person as lp')->join('meibo_labels as l', 'l.id', '=', 'lp.label_id')
            ->where('l.name', MeiboLabel::YUKATA)->where('lp.person_id', $p->id)->value('lp.note');

        return $v === null ? null : (string) $v;
    }

    private function yukataCount(): int
    {
        return DB::table('meibo_label_person as lp')->join('meibo_labels as l', 'l.id', '=', 'lp.label_id')->where('l.name', MeiboLabel::YUKATA)->count();
    }

    private function mark(string $file, array $opts = []): array
    {
        $buf = new BufferedOutput();
        $code = Artisan::call('meibo:mark-yukata', ['file' => $file] + $opts, $buf);

        return [$code, $buf->fetch()];
    }

    // ---------------------------------------------------------------- 突き合わせ

    public function test_marks_by_phone_or_two_items_and_keeps_unwritten(): void
    {
        $byTel = $this->person();
        $byTwo = $this->person(['name' => '架空　凛', 'kana' => 'カクウ　リン', 'tel' => null, 'zip' => '910-0002', 'address' => '福井市架空町5-6']);
        $oneOnly = $this->person(['name' => '架空　結衣', 'kana' => 'カクウ　ユイ', 'tel' => null, 'zip' => '910-0003', 'address' => '福井市架空町7-8']);
        $unwritten = $this->person(['name' => '架空　陽菜', 'kana' => 'カクウ　ヒナ', 'tel' => '0776-00-0004']);
        $noYukata = $this->person(['name' => '架空　美咲', 'kana' => 'カクウ　ミサキ', 'tel' => '0776-00-0005']);

        $file = $this->r11Csv([
            // 電話だけ一致（住所・フリガナは違う）→ 当たる。全角・表記ゆれの値は 1 つにまとめる
            ['name' => '架空 花子', 'kana' => 'ﾍﾞﾂ', 'zip' => '999-9999', 'addr1' => '別の町9-9', 'tel' => '0776000001', 'yukata' => 'WEBサイト'],
            // 郵便＋住所の 2 項目が一致 → 当たる（住所の書き方が違っても数字の並びで比べる）
            ['name' => '架空　凛', 'kana' => 'ｶｸｳ ﾘﾝ', 'zip' => '910-0002', 'addr1' => '福井県福井市架空町', 'addr2' => '５－６', 'yukata' => 'チラシ／SNS'],
            // 郵便だけ一致 → 当たらない
            ['name' => '架空　結衣', 'kana' => 'ﾍﾞﾂ', 'zip' => '910-0003', 'addr1' => '別の町1-1', 'yukata' => 'チラシ'],
            // 「未記入」はそのまま残す（浴衣から来た人）
            ['name' => '架空　陽菜', 'tel' => '0776-00-0004', 'yukata' => '未記入'],
            // 名簿にいない
            ['name' => '架空　不在', 'tel' => '0776-00-0099', 'yukata' => 'ＳＮＳ'],
            // 浴衣のきっかけが空 → 対象外
            ['name' => '架空　美咲', 'tel' => '0776-00-0005', 'yukata' => ''],
        ]);

        [$code, $out] = $this->mark($file, ['--no-backup' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertSame('Webサイト', $this->trig($byTel));
        $this->assertSame('チラシ・SNS', $this->trig($byTwo));
        $this->assertNull($this->trig($oneOnly));
        $this->assertSame('未記入', $this->trig($unwritten));
        $this->assertNull($this->trig($noYukata));
        $this->assertSame(3, $this->yukataCount());
        // 内訳は件数と理由だけ（氏名・電話は出さない）
        $this->assertStringContainsString('氏名が名簿にいない', $out);
        $this->assertStringContainsString('氏名は合うが一致が1項目以下', $out);
        $this->assertStringNotContainsString('架空', $out);
        $this->assertStringNotContainsString('0776', $out);
    }

    public function test_stats_count_rows_unmatched_and_values(): void
    {
        $this->person();
        $file = $this->r11Csv([
            ['name' => '架空　花子', 'tel' => '0776-00-0001', 'yukata' => 'sns'],
            ['name' => '架空　不在', 'tel' => '0776-00-0099', 'yukata' => '口コミ'],
            ['name' => '架空　空', 'tel' => '0776-00-0098', 'yukata' => ''],
        ]);

        $s = app(MeiboYukataMarker::class)->run($file, false);

        $this->assertSame(3, $s['csv_rows']);
        $this->assertSame(2, $s['yukata_rows']);
        $this->assertSame(['SNS' => 1, '口コミ' => 1], $s['by_value']);
        $this->assertSame(1, $s['matched']);
        $this->assertSame(1, $s['unmatched']['氏名が名簿にいない']);
        $this->assertSame(0, $s['ambiguous']);
        $this->assertSame(1, $s['persons']);
        $this->assertSame(1, $s['new']);
        $this->assertSame([], $s['unknown_values']);
    }

    public function test_two_candidates_are_narrowed_or_left_unmarked(): void
    {
        // 同じ氏名・同じ電話の人が 2 人。郵便・住所まで合う方に絞る
        $strong = $this->person();
        $weak = $this->person(['zip' => '910-0999', 'address' => '福井市別町9-9']);
        // 同じ氏名で電話だけ合う人が 2 人（R11 の人と R11 でない人）→ R11 の人に絞る
        $r11 = $this->person(['name' => '架空　凛', 'kana' => 'カクウ　リン', 'tel' => '0776-00-0002', 'zip' => '910-0100', 'address' => '福井市甲1']);
        $notR11 = MeiboPerson::factory()->create(['name' => '架空　凛', 'kana' => 'カクウ　リン', 'tel' => '0776-00-0002', 'mobile' => null, 'zip' => '910-0200', 'address' => '福井市乙2', 'source_versions' => 'B_市単位']);
        // 同じ氏名で電話だけ合う R11 の人が 2 人 → 決められないので付けない
        $amb1 = $this->person(['name' => '架空　結衣', 'kana' => 'カクウ　ユイ', 'tel' => '0776-00-0003', 'zip' => '910-0300', 'address' => '福井市丙3']);
        $amb2 = $this->person(['name' => '架空　結衣', 'kana' => 'カクウ　ユイ', 'tel' => '0776-00-0003', 'zip' => '910-0400', 'address' => '福井市丁4']);

        $file = $this->r11Csv([
            ['name' => '架空　花子', 'kana' => 'ｶｸｳ ﾊﾅｺ', 'zip' => '910-0001', 'addr1' => '福井市架空町1丁目2-3', 'tel' => '0776-00-0001', 'yukata' => 'チラシ'],
            ['name' => '架空　凛', 'kana' => 'ﾍﾞﾂ', 'zip' => '999-0000', 'tel' => '0776-00-0002', 'yukata' => 'SNS'],
            ['name' => '架空　結衣', 'kana' => 'ﾍﾞﾂ', 'zip' => '999-0000', 'tel' => '0776-00-0003', 'yukata' => '口コミ'],
        ]);

        $s = app(MeiboYukataMarker::class)->run($file, true);

        $this->assertSame('チラシ', $this->trig($strong));
        $this->assertNull($this->trig($weak));
        $this->assertSame('SNS', $this->trig($r11));
        $this->assertNull($this->trig($notR11));
        $this->assertNull($this->trig($amb1));
        $this->assertNull($this->trig($amb2));
        $this->assertSame(1, $s['narrowed_by_hits']);
        $this->assertSame(1, $s['narrowed_by_r11']);
        $this->assertSame(1, $s['ambiguous']);
    }

    public function test_garbled_name_question_mark_matches_any_one_char(): void
    {
        $p = $this->person(['name' => '架空　髙子']);
        $file = $this->r11Csv([['name' => '架空　?子', 'tel' => '0776-00-0001', 'yukata' => '口コミ']]);

        $this->mark($file, ['--no-backup' => true]);

        $this->assertSame('口コミ', $this->trig($p));
    }

    public function test_written_value_wins_over_unwritten_for_same_person(): void
    {
        $p = $this->person();
        $file = $this->r11Csv([
            ['name' => '架空　花子', 'tel' => '0776-00-0001', 'yukata' => '未記入'],
            ['name' => '架空　花子', 'tel' => '0776-00-0001', 'yukata' => 'チラシ'],
        ]);

        $s = app(MeiboYukataMarker::class)->run($file, true);

        $this->assertSame('チラシ', $this->trig($p));
        $this->assertSame(1, $s['persons']);
        $this->assertSame(1, $s['same_person_rows']);
    }

    public function test_unknown_value_is_kept_and_warned(): void
    {
        $p = $this->person();
        $file = $this->r11Csv([['name' => '架空　花子', 'tel' => '0776-00-0001', 'yukata' => '紹介']]);

        [$code, $out] = $this->mark($file, ['--no-backup' => true]);

        $this->assertSame(0, $code);
        $this->assertSame('紹介', $this->trig($p));
        $this->assertStringContainsString('決まった値', $out);
        $this->assertStringContainsString('紹介（1）', $out);
    }

    public function test_utf8_csv_is_also_read(): void
    {
        $p = $this->person();
        $file = $this->r11Csv([['name' => '架空　花子', 'tel' => '0776-00-0001', 'yukata' => 'チラシ']], false);

        $this->mark($file, ['--no-backup' => true]);

        $this->assertSame('チラシ', $this->trig($p));
    }

    // ---------------------------------------------------------------- 書き込みの安全

    public function test_dry_run_does_not_write_or_backup(): void
    {
        $p = $this->person();
        $file = $this->r11Csv([['name' => '架空　花子', 'tel' => '0776-00-0001', 'yukata' => 'チラシ']]);

        [$code, $out] = $this->mark($file, ['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('--dry-run', $out);
        $this->assertNull($this->trig($p));
        $this->assertDirectoryDoesNotExist($this->tmp . '/backup');
    }

    public function test_real_run_backs_up_first_and_is_idempotent_and_touches_nothing_else(): void
    {
        $p = $this->person(['dm_status' => '停止', 'dm_note' => '架空の備考']);
        $before = $p->fresh()->only(['master_code', 'source_versions', 'merge_count', 'dm_status', 'dm_note', 'name', 'address', 'tel']);
        $file = $this->r11Csv([['name' => '架空　花子', 'tel' => '0776-00-0001', 'yukata' => 'チラシ']]);

        [$code] = $this->mark($file);
        $this->assertSame(0, $code);
        $this->assertNotEmpty(File::glob($this->tmp . '/backup/*'));

        $s = app(MeiboYukataMarker::class)->run($file, true);
        $this->assertSame(0, $s['new']);
        $this->assertSame(1, $s['unchanged']);

        $after = $p->fresh();
        $this->assertSame('チラシ', $this->trig($p));
        $this->assertSame($before, $after->only(array_keys($before)));
    }

    public function test_value_change_is_counted_as_changed(): void
    {
        $p = $this->person(['yukata_trigger' => '未記入']);
        $file = $this->r11Csv([['name' => '架空　花子', 'tel' => '0776-00-0001', 'yukata' => 'SNS']]);

        $s = app(MeiboYukataMarker::class)->run($file, true);

        $this->assertSame(1, $s['changed']);
        $this->assertSame('SNS', $this->trig($p));
    }

    public function test_file_without_yukata_column_fails(): void
    {
        $path = $this->tmp . '/wrong.csv';
        file_put_contents($path, "No.,氏名\n1,架空\n");

        [$code, $out] = $this->mark($path, ['--dry-run' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('ゆかたきっかけ', $out);
    }

    public function test_meibo_import_keeps_the_mark(): void
    {
        $p = $this->person(['yukata_trigger' => 'チラシ']);
        $p->refresh();
        $ja = ['統合ID', '都道府県', '成人式年', '生年度', '本人氏名', '本人フリガナ', '生年月日', '性別', '郵便番号', '住所', '固定電話', '携帯電話', '保護者氏名', '保護者フリガナ', '統合元版', '統合件数', 'DM備考'];
        $vals = [$p->master_code, $p->pref, (string) $p->seijin_year, '', $p->name, $p->kana, '', '', $p->zip, '福井市架空町9-9', $p->tel, '', '', '', $p->source_versions, (string) $p->merge_count, ''];
        $path = $this->tmp . '/master.csv';
        $fh = fopen($path, 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $ja);
        fputcsv($fh, $vals);
        fclose($fh);

        $code = Artisan::call('meibo:import', ['file' => $path, '--no-backup' => true]);

        $this->assertSame(0, $code, Artisan::output());
        $this->assertSame('福井市架空町9-9', $p->fresh()->address);
        $this->assertSame('チラシ', $this->trig($p));
    }

    // ---------------------------------------------------------------- 一覧・CSV

    private function manager(): User
    {
        $user = User::factory()->create(['attendance_role' => 'manager']);
        $user->shops()->attach(Shop::create(['name' => 'テスト店', 'is_active' => true])->id);

        return $user;
    }

    public function test_list_filters_by_yukata_label_and_returns_note(): void
    {
        $y = $this->person(['yukata_trigger' => '未記入']);
        $this->person(['name' => '架空　凛']);
        MeiboPerson::factory()->create();

        $res = $this->actingAs($this->manager())->getJson(route('admin.meibo.data.persons.index', ['labels' => (string) $this->yukataLabel()->id]))->assertOk();

        $res->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $y->id)
            ->assertJsonPath('items.0.labels.0.name', MeiboLabel::YUKATA)->assertJsonPath('items.0.labels.0.note', '未記入');
        // 出所の「浴衣」は無くなった（ラベルで絞る）
        $this->actingAs($this->manager())->getJson(route('admin.meibo.data.persons.index', ['source' => 'yukata']))->assertStatus(422);
    }

    public function test_csv_can_add_yukata_column(): void
    {
        $y = $this->person(['yukata_trigger' => 'SNS']);
        $n = $this->person(['name' => '架空　凛', 'zip' => '910-0002']);

        $res = $this->actingAs($this->manager())->post(route('admin.meibo.data.export'), [
            'ids' => [$y->id, $n->id],
            'preset' => 'address',
            'columns' => array_merge(MeiboCsvExport::PRESETS['address']['columns'], ['yukata_trigger']),
        ], ['Accept' => 'application/json']);

        $res->assertOk();
        $lines = array_values(array_filter(preg_split("/\r?\n/", substr($res->streamedContent(), 3))));
        $rows = array_map('str_getcsv', $lines);
        $this->assertSame('浴衣きっかけ', end($rows[0]));
        $this->assertSame(['SNS', ''], [end($rows[1]), end($rows[2])]);
    }
}
