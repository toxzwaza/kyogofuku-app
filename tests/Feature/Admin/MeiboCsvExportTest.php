<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\CsvExportLog;
use App\Models\Meibo\MeiboPerson;
use App\Models\Shop;
use App\Models\User;
use App\Services\Meibo\MeiboCsvExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 名簿の CSV 出力（POST /admin/meibo/data/export・export/preview）。仕様は taskboard page-121。データはすべて架空。
 */
class MeiboCsvExportTest extends TestCase
{
    use RefreshDatabase;

    private const BOM = "\xEF\xBB\xBF";

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meibo.data_source' => 'db']);
        $this->manager = $this->user('manager');
    }

    private function user(?string $role): User
    {
        $user = User::factory()->create(['attendance_role' => $role]);
        $shop = Shop::create(['name' => 'テスト店', 'is_active' => true]);
        $user->shops()->attach($shop->id);

        return $user;
    }

    private function body(array $ids, array $over = []): array
    {
        return $over + [
            'ids' => $ids,
            'preset' => 'address',
            'columns' => MeiboCsvExport::PRESETS['address']['columns'],
        ];
    }

    private function export(array $body)
    {
        return $this->actingAs($this->manager)->post(route('admin.meibo.data.export'), $body, ['Accept' => 'application/json']);
    }

    /** 応答の CSV を行の配列にする（UTF-8 は BOM を外す。CP932 は UTF-8 に戻してから） */
    private function rows(string $csv, bool $cp932 = false): array
    {
        if ($cp932) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'CP932');
        } else {
            $this->assertStringStartsWith(self::BOM, $csv);
            $csv = substr($csv, 3);
        }
        $lines = array_values(array_filter(preg_split("/\r?\n/", $csv), fn ($l) => $l !== ''));

        return array_map('str_getcsv', $lines);
    }

    // ---------------------------------------------------------------- 権限・切替

    public function test_only_manager_and_not_while_dummy(): void
    {
        $p = MeiboPerson::factory()->create();
        $staff = $this->user(null);
        $this->actingAs($staff)->postJson(route('admin.meibo.data.export'), $this->body([$p->id]))->assertForbidden();
        $this->actingAs($staff)->postJson(route('admin.meibo.data.export.preview'), $this->body([$p->id]))->assertForbidden();
        $this->assertSame(0, CsvExportLog::count());

        config(['meibo.data_source' => 'dummy']);
        $this->export($this->body([$p->id]))->assertNotFound();
    }

    // ---------------------------------------------------------------- 宛名用（既定）

    public function test_address_preset_is_zip_order_and_sendable_only_by_default(): void
    {
        $a = MeiboPerson::factory()->create(['zip' => '920-0001', 'kana' => 'アイ', 'name' => '架空　一']);
        $b = MeiboPerson::factory()->create(['zip' => '910-0001', 'kana' => 'ウエ', 'name' => '架空　二']);
        $stop = MeiboPerson::factory()->status('停止')->create(['zip' => '900-0001']);
        $back = MeiboPerson::factory()->status('未達')->create(['zip' => '900-0002']);
        MeiboPerson::factory()->create(['zip' => '900-0000']); // 選んでいない人は出ない

        $res = $this->export($this->body([$a->id, $b->id, $stop->id, $back->id, 999999]));

        $res->assertOk();
        $res->assertHeader('X-Export-Count', '2');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $rows = $this->rows($res->streamedContent());
        $this->assertSame(['統合ID', '郵便番号', '都道府県', '住所', '宛名氏名', '宛名フリガナ'], $rows[0]);
        $this->assertSame([$b->master_code, $a->master_code], array_column(array_slice($rows, 1), 0));
        $this->assertSame(['架空　二', 'ウエ'], array_slice($rows[1], 4));
    }

    public function test_sendable_only_off_includes_every_status(): void
    {
        $ok = MeiboPerson::factory()->create();
        $stop = MeiboPerson::factory()->status('停止')->create();
        $back = MeiboPerson::factory()->status('未達')->create();

        $res = $this->export($this->body([$ok->id, $stop->id, $back->id], ['sendable_only' => false]));

        $res->assertOk()->assertHeader('X-Export-Count', '3');
        $this->assertCount(4, $this->rows($res->streamedContent()));
    }

    public function test_guardian_addressee_falls_back_to_self_and_never_outputs_guardian_kana(): void
    {
        $withG = MeiboPerson::factory()->create(['zip' => '910-0001', 'name' => '架空　花子', 'kana' => 'カクウ　ハナコ', 'guardian_name' => '架空　一郎', 'guardian_kana' => 'ホゴシャ　フリガナ']);
        $noG = MeiboPerson::factory()->create(['zip' => '910-0002', 'name' => '架空　凛', 'kana' => 'カクウ　リン', 'guardian_name' => null]);

        $res = $this->export($this->body([$withG->id, $noG->id], ['addressee' => 'guardian']));

        $csv = $res->streamedContent();
        $rows = $this->rows($csv);
        $this->assertSame(['架空　一郎', ''], array_slice($rows[1], 4));
        $this->assertSame(['架空　凛', 'カクウ　リン'], array_slice($rows[2], 4));
        $this->assertStringNotContainsString('ホゴシャ', $csv);
    }

    // ---------------------------------------------------------------- 全項目・列の足し引き

    public function test_all_preset_has_list_columns_in_list_order(): void
    {
        $p1 = MeiboPerson::factory()->r11()->create(['pref' => '福井県', 'seijin_year' => 2029, 'kana' => 'イ', 'birth_date' => '2008-05-05', 'gender' => '女']);
        // ラベル：p1 に「浴衣きっかけ」（note＝きっかけ）と「架空の印」、p3 に「架空の印」
        $yukata = \App\Models\Meibo\MeiboLabel::create(['name' => \App\Models\Meibo\MeiboLabel::YUKATA]);
        $mark = \App\Models\Meibo\MeiboLabel::create(['name' => '架空の印']);
        $p2 = MeiboPerson::factory()->create(['pref' => '岡山県', 'seijin_year' => 2030, 'kana' => 'ア', 'source_versions' => 'B_市単位/D_納品/X_未知', 'merge_count' => 3]);
        $p3 = MeiboPerson::factory()->create(['pref' => '福井県', 'seijin_year' => 2028, 'kana' => 'ウ', 'source_versions' => null, 'merge_count' => 1]);
        $p1->update(['source_versions' => 'E_年度別/G_R11/H_R11妹', 'merge_count' => 3]);

        \Illuminate\Support\Facades\DB::table('meibo_label_person')->insert([
            ['label_id' => $yukata->id, 'person_id' => $p1->id, 'note' => 'チラシ・SNS', 'created_at' => now()],
            ['label_id' => $mark->id, 'person_id' => $p1->id, 'note' => '', 'created_at' => now()],
            ['label_id' => $mark->id, 'person_id' => $p3->id, 'note' => '', 'created_at' => now()],
        ]);

        $res = $this->export($this->body([$p1->id, $p2->id, $p3->id], [
            'preset' => 'all',
            'columns' => MeiboCsvExport::PRESETS['all']['columns'],
        ]));

        $rows = $this->rows($res->streamedContent());
        $this->assertSame([
            '統合ID', '都道府県', '成人式年', '氏名', 'フリガナ', '郵便番号', '住所', '電話', '携帯',
            '保護者氏名', 'DM状態', 'DM備考', '出所', '統合件数', 'ラベル', '浴衣きっかけ',
        ], $rows[0]);
        // 一覧の並び：県 → 成人式年 → フリガナ
        $this->assertSame([$p2->master_code, $p3->master_code, $p1->master_code], array_column(array_slice($rows, 1), 0));
        // 成人式年は西暦の数字
        $this->assertSame('2029', $rows[3][2]);
        // 浴衣から来た人はきっかけが入り、それ以外は空
        $this->assertSame(['', '', 'チラシ・SNS'], array_column(array_slice($rows, 1), 15));
        // ラベルは名前の順に「、」でつなぐ（付いていない人は空）
        $this->assertSame(['', '架空の印', '架空の印、浴衣きっかけ'], array_column(array_slice($rows, 1), 14));
        // 出所は短い名前を「、」でつなぐ（知らないコードはそのまま・出所なしは空）。統合件数は別の列の数字
        $this->assertSame(['市単位、納品、X_未知', '', '年度別、R11成人名簿、R11妹'], array_column(array_slice($rows, 1), 12));
        $this->assertSame(['3', '1', '3'], array_column(array_slice($rows, 1), 13));
        $this->assertStringNotContainsString('G_R11', $res->streamedContent());
        // 生年月日・性別は出ない
        $this->assertStringNotContainsString('2008-05-05', $res->streamedContent());
    }

    public function test_added_columns_follow_the_preset_columns(): void
    {
        $p = MeiboPerson::factory()->create(['tel' => '0776-00-1234', 'zip' => '910-0001']);

        $res = $this->export($this->body([$p->id], [
            // 並びを崩して送っても、プリセットの順 → 足した列（画面の並び）になる
            'columns' => ['tantou', 'tel', 'addressee_name', 'zip', 'master_code'],
            'tantou' => '見本担当',
        ]));

        $rows = $this->rows($res->streamedContent());
        $this->assertSame(['統合ID', '郵便番号', '宛名氏名', '電話', '担当'], $rows[0]);
        $this->assertSame([$p->master_code, '910-0001', $p->name, '0776-00-1234', '見本担当'], $rows[1]);
    }

    public function test_columns_outside_the_spec_are_rejected(): void
    {
        $p = MeiboPerson::factory()->create();
        foreach (['birth_date', 'gender', 'guardian_kana', 'id'] as $c) {
            $this->assertArrayNotHasKey($c, MeiboCsvExport::COLUMN_LABELS);
            $this->export($this->body([$p->id], ['columns' => ['master_code', $c]]))
                ->assertStatus(422)->assertJsonValidationErrors('columns.1');
        }
        $this->export($this->body([$p->id], ['columns' => []]))->assertStatus(422);
        $this->export($this->body([$p->id], ['preset' => 'import']))->assertStatus(422);
        $this->export($this->body([$p->id], ['encoding' => 'euc-jp']))->assertStatus(422);
    }

    public function test_formula_like_values_are_escaped(): void
    {
        $p = MeiboPerson::factory()->create(['name' => '=架空', 'address' => '-1丁目', 'zip' => '+910', 'kana' => '@カクウ']);

        $rows = $this->rows($this->export($this->body([$p->id]))->streamedContent());

        $this->assertSame(["'+910", "'-1丁目", "'=架空", "'@カクウ"], [$rows[1][1], $rows[1][3], $rows[1][4], $rows[1][5]]);
    }

    // ---------------------------------------------------------------- 文字コード

    public function test_cp932_has_no_bom_and_counts_unencodable_people(): void
    {
        $plain = MeiboPerson::factory()->create(['zip' => '910-0001', 'name' => '髙橋　﨑子', 'address' => '福井市中央1丁目〜2']);
        $odd = MeiboPerson::factory()->create(['zip' => '910-0002', 'name' => '𠮷田　架空']);
        $body = $this->body([$plain->id, $odd->id], ['encoding' => 'cp932']);

        $this->actingAs($this->manager)->postJson(route('admin.meibo.data.export.preview'), $body)
            ->assertOk()->assertExactJson(['selected' => 2, 'count' => 2, 'unencodable' => 1]);

        $res = $this->export($body);
        $res->assertOk();
        $this->assertStringContainsString('Shift_JIS', $res->headers->get('Content-Type'));
        $csv = $res->streamedContent();
        $this->assertStringStartsNotWith(self::BOM, $csv);
        $this->assertFalse(mb_check_encoding($csv, 'UTF-8') && preg_match('/[^\x00-\x7F]/', $csv) && str_contains($csv, '統合ID'));
        $rows = $this->rows($csv, true);
        $this->assertSame('統合ID', $rows[0][0]);
        $this->assertSame('髙橋　﨑子', $rows[1][4]);
        $this->assertSame('福井市中央1丁目～2', $rows[1][3]);
        $this->assertSame('?田　架空', $rows[2][4]);
    }

    public function test_cp932_quote_after_5c_trail_byte_is_doubled(): void
    {
        // 「表」「ソ」は CP932 で 2 バイト目が 0x5C（\）。直後の " も CSV の決まりどおり "" にする
        $p = MeiboPerson::factory()->create(['address' => '架空表"町ソ"1']);
        $csv = $this->export($this->body([$p->id], ['encoding' => 'cp932']))->assertOk()->streamedContent();

        $this->assertStringContainsString(mb_convert_encoding('"架空表""町ソ""1"', 'CP932', 'UTF-8'), $csv);
        $line = explode("\n", $csv)[1];
        $this->assertSame('架空表"町ソ"1', mb_convert_encoding(str_getcsv($line, ',', '"', '')[3], 'UTF-8', 'CP932'));
    }

    public function test_preview_counts_without_writing_logs(): void
    {
        $ok = MeiboPerson::factory()->create(['name' => '𠮷田　架空']);
        $stop = MeiboPerson::factory()->status('停止')->create();

        $this->actingAs($this->manager)->postJson(route('admin.meibo.data.export.preview'), $this->body([$ok->id, $stop->id]))
            ->assertOk()->assertExactJson(['selected' => 2, 'count' => 1, 'unencodable' => 0]);
        $this->assertSame(0, CsvExportLog::count());
        $this->assertSame(0, ActivityLog::count());
    }

    // ---------------------------------------------------------------- 件数・上限

    public function test_empty_unknown_or_too_many_ids_are_422(): void
    {
        $this->export($this->body([]))->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->export($this->body([999998, 999999]))->assertStatus(422);
        $stop = MeiboPerson::factory()->status('停止')->create();
        $this->export($this->body([$stop->id]))->assertStatus(422)->assertJsonFragment(['message' => '出力する人がいません（選んだ人に送付可の人がいません）']);

        config(['meibo.select_limit' => 2]);
        $ids = MeiboPerson::factory()->count(3)->create()->pluck('id')->all();
        $this->export($this->body($ids))->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->assertSame(0, CsvExportLog::count());
    }

    // ---------------------------------------------------------------- ログ・ファイル名

    public function test_logs_keep_only_summary_without_names_addresses_codes_or_keywords(): void
    {
        $p = MeiboPerson::factory()->create(['name' => '架空　太郎', 'address' => '福井市架空町1丁目', 'zip' => '910-9999']);
        $q = MeiboPerson::factory()->create(['name' => '架空　次郎', 'address' => '福井市架空町2丁目']);

        // 検索語は CSV の指定に入らない（入れても使わない）
        $res = $this->export($this->body([$p->id, $q->id], ['q' => '架空', 'pref' => '福井県', 'encoding' => 'cp932', 'tantou' => '担当者名']));
        $res->assertOk();
        $res->streamedContent();

        $log = ActivityLog::sole();
        $this->assertSame('export', $log->action_type);
        $this->assertSame('admin.meibo.data.export', $log->route_name);
        $this->assertSame('名簿の CSV を出力（2件・宛名用・Shift-JIS・送付可だけ）', $log->description);
        $this->assertSame(2, $log->new_values['count']);
        $this->assertSame('address', $log->new_values['preset']);
        $this->assertSame('cp932', $log->new_values['encoding']);

        $csvLog = CsvExportLog::sole();
        $this->assertSame('meibo', $csvLog->target);
        $this->assertSame(['sendable_only' => true], $csvLog->filters);
        $this->assertSame(MeiboCsvExport::PRESETS['address']['columns'], $csvLog->columns);
        $this->assertSame(2, $csvLog->row_count);
        $this->assertMatchesRegularExpression('/^meibo_宛名用_\d{8}_\d{6}_2件\.csv$/u', $csvLog->file_name);
        $this->assertStringContainsString(rawurlencode($csvLog->file_name), $res->headers->get('Content-Disposition'));

        foreach ([$log->toArray(), $csvLog->toArray()] as $row) {
            $dump = json_encode($row, JSON_UNESCAPED_UNICODE);
            foreach (['架空', '太郎', '福井', '910-9999', '担当者名', $p->master_code, $q->master_code] as $secret) {
                $this->assertStringNotContainsString($secret, $dump, "ログに {$secret} が残っている");
            }
            // 選んだ人の id の一覧も残さない
            $this->assertStringNotContainsString('"ids"', $dump);
        }
    }

    // ---------------------------------------------------------------- 大量件数（架空 5 万人）

    public function test_fifty_thousand_people_stream_in_chunks(): void
    {
        $n = 50000;
        // 架空の 5 万人を SQL 1 本で入れる（行を PHP で組み立てない）
        DB::statement('SET SESSION cte_max_recursion_depth = 100000');
        DB::statement(<<<SQL
            INSERT INTO meibo_persons (master_code, pref, seijin_year, name, kana, zip, address, tel, guardian_name, source_versions, merge_count, dm_status, dm_note, created_at, updated_at)
            WITH RECURSIVE seq (n) AS (SELECT 0 UNION ALL SELECT n + 1 FROM seq WHERE n < {$n} - 1)
            SELECT CONCAT('M8', LPAD(n, 5, '0')), '福井県', 2026 + n % 5, CONCAT('架空　', n), 'カクウ　ハナコ',
                   CONCAT('910-', LPAD(n % 10000, 4, '0')), CONCAT('福井市架空町', n % 50, '丁目', n % 30, '-', n % 20),
                   CONCAT('0776-00-', LPAD(n % 10000, 4, '0')), '架空　一郎', 'B_市単位/D_納品', 2, '送付可', '', NOW(), NOW()
            FROM seq
            SQL);
        $ids = DB::table('meibo_persons')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertCount($n, $ids);

        $start = microtime(true);
        $memBefore = memory_get_peak_usage(true);
        $res = $this->export($this->body($ids, ['preset' => 'all', 'columns' => MeiboCsvExport::PRESETS['all']['columns']]));
        $csv = $res->streamedContent();
        $sec = microtime(true) - $start;

        $res->assertOk()->assertHeader('X-Export-Count', (string) $n);
        $this->assertSame($n + 1, substr_count($csv, "\n"));
        $this->assertLessThan(60, $sec, '5 万件の出力が 60 秒を超えた');
        fwrite(STDERR, sprintf("\n[名簿CSV 架空%d件] %.1f 秒・%.1fMB・ピークメモリ増 %.0fMB\n", $n, $sec, strlen($csv) / 1048576, (memory_get_peak_usage(true) - $memBefore) / 1048576));
    }
}
