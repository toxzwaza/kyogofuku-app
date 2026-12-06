<?php

namespace Tests\Feature\Admin;

use App\Models\Meibo\MeiboDmLog;
use App\Models\Meibo\MeiboPerson;
use App\Services\Meibo\MeiboR11MitatsuMarker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * R11成人名簿の「!」（DM 未達）を名簿の DM 状態「未達」にする（meibo:mark-r11-mitatsu）。CSV・人はすべて架空。
 */
class MeiboR11MitatsuTest extends TestCase
{
    use RefreshDatabase;

    /** 最初の試験で RefreshDatabase が migrate を流すときの出力モックが残り、コマンドの出力が消えるのを防ぐ */
    public $mockConsoleOutput = false;

    private string $tmp;

    /** R11成人名簿.csv と同じ並びの見出し（4列目は見出しが空欄で、未達の印「!」が入る） */
    private const HEADER = ['No.', 'ﾌﾘｶﾞﾅ', '氏名', '', '〒(印刷)', '住所１(印刷)', '住所２(印刷)', 'TEL.', 'TEL3.(印刷)', '保護者', '学校名', 'ゆかたきっかけ', ''];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/meibo_mitatsu_test_' . uniqid();
        mkdir($this->tmp);
        config(['meibo.backup_dir' => $this->tmp . '/backup', 'meibo.backup_keep_days' => 30, 'meibo.data_source' => 'db']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    /** R11成人名簿.csv と同じ形（CP932）の架空 CSV。データは 2 行目から */
    private function r11Csv(array $rows, bool $cp932 = true): string
    {
        $path = $this->tmp . '/r11_' . uniqid() . '.csv';
        $lines = [self::HEADER];
        foreach ($rows as $i => $r) {
            $lines[] = [
                (string) ($i + 1), $r['kana'] ?? '', $r['name'], $r['mark'] ?? '', $r['zip'] ?? '', $r['addr1'] ?? '', $r['addr2'] ?? '',
                $r['tel'] ?? '', $r['tel3'] ?? '', '', '架空高校', '', '',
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

    /** 架空の R11 の人 */
    private function person(array $over = []): MeiboPerson
    {
        return MeiboPerson::factory()->r11()->create($over + [
            'name' => '架空　花子', 'kana' => 'カクウ　ハナコ', 'zip' => '910-0001', 'address' => '福井県福井市架空町1丁目2-3',
            'tel' => '0776-00-0001', 'mobile' => null,
        ]);
    }

    private function mark(string $file, array $opts = []): array
    {
        $buf = new BufferedOutput();
        $code = Artisan::call('meibo:mark-r11-mitatsu', ['file' => $file] + $opts, $buf);

        return [$code, $buf->fetch()];
    }

    public function test_default_is_trial_and_writes_nothing(): void
    {
        $p = $this->person();
        $file = $this->r11Csv([['name' => '架空　花子', 'tel' => '0776-00-0001', 'mark' => '!']]);

        [$code, $out] = $this->mark($file);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('試し', $out);
        $this->assertSame('送付可', $p->fresh()->dm_status);
        $this->assertSame(0, MeiboDmLog::count());
        $this->assertDirectoryDoesNotExist($this->tmp . '/backup');
    }

    public function test_apply_matches_and_marks_with_log_and_backup(): void
    {
        $byTel = $this->person();
        $byTwo = $this->person(['name' => '架空　凛', 'kana' => 'カクウ　リン', 'tel' => null, 'zip' => '910-0002', 'address' => '福井市架空町5-6', 'dm_note' => '架空の備考']);
        $oneOnly = $this->person(['name' => '架空　結衣', 'kana' => 'カクウ　ユイ', 'tel' => null, 'zip' => '910-0003', 'address' => '福井市架空町7-8']);
        $noMark = $this->person(['name' => '架空　美咲', 'kana' => 'カクウ　ミサキ', 'tel' => '0776-00-0005']);
        // 名簿にいるが R11 でない人は候補にしない
        $notR11 = MeiboPerson::factory()->create(['name' => '架空　陽菜', 'tel' => '0776-00-0006', 'mobile' => null, 'source_versions' => 'G_R07']);

        $file = $this->r11Csv([
            // 電話だけ一致 → 当たる（全角の「！」も「!」とみる）
            ['name' => '架空 花子', 'kana' => 'ﾍﾞﾂ', 'zip' => '999-9999', 'addr1' => '別の町9-9', 'tel' => '0776000001', 'mark' => '！'],
            // 郵便＋住所の 2 項目が一致 → 当たる
            ['name' => '架空　凛', 'zip' => '910-0002', 'addr1' => '福井県福井市架空町', 'addr2' => '５－６', 'mark' => '!'],
            // 郵便だけ一致 → 見つからない
            ['name' => '架空　結衣', 'zip' => '910-0003', 'addr1' => '別の町1-1', 'mark' => '!'],
            // 印なし → 対象外
            ['name' => '架空　美咲', 'tel' => '0776-00-0005', 'mark' => ''],
            // R11 でない人にしか当たらない → 見つからない
            ['name' => '架空　陽菜', 'tel' => '0776-00-0006', 'mark' => '!'],
        ]);

        [$code, $out] = $this->mark($file, ['--apply' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertNotEmpty(File::glob($this->tmp . '/backup/*'));
        $this->assertSame('未達', $byTel->fresh()->dm_status);
        $this->assertSame(MeiboR11MitatsuMarker::NOTE, $byTel->fresh()->dm_note);
        $this->assertSame('未達', $byTwo->fresh()->dm_status);
        $this->assertSame('架空の備考', $byTwo->fresh()->dm_note, '備考があるときは今の備考のまま');
        $this->assertSame('送付可', $oneOnly->fresh()->dm_status);
        $this->assertSame('送付可', $noMark->fresh()->dm_status);
        $this->assertSame('送付可', $notR11->fresh()->dm_status);

        // 画面で変えたときと同じ形の変更履歴が 1 人 1 行
        $this->assertSame(2, MeiboDmLog::count());
        $log = MeiboDmLog::where('person_id', $byTel->id)->sole();
        $this->assertSame(['送付可', '未達', '', MeiboR11MitatsuMarker::NOTE, null], [$log->old_status, $log->new_status, $log->old_note, $log->note, $log->changed_by_user_id]);

        // 書き換えなかった行は行番号と理由だけ（氏名・電話は出さない）
        $this->assertStringContainsString(MeiboR11MitatsuMarker::WHY_WEAK, $out);
        $this->assertStringContainsString(MeiboR11MitatsuMarker::WHY_NO_NAME, $out);
        $this->assertStringNotContainsString('架空', $out);
        $this->assertStringNotContainsString('0776', $out);
    }

    public function test_stats_by_status_and_idempotent(): void
    {
        $send = $this->person();
        $already = $this->person(['name' => '架空　凛', 'tel' => '0776-00-0002', 'dm_status' => '未達', 'dm_note' => '架空の返送']);
        $stopped = $this->person(['name' => '架空　結衣', 'tel' => '0776-00-0003', 'dm_status' => '停止', 'dm_note' => '架空の停止依頼']);
        $file = $this->r11Csv([
            ['name' => '架空　花子', 'tel' => '0776-00-0001', 'mark' => '!'],
            ['name' => '架空　花子', 'tel' => '0776-00-0001', 'mark' => '!'],
            ['name' => '架空　凛', 'tel' => '0776-00-0002', 'mark' => '!'],
            ['name' => '架空　結衣', 'tel' => '0776-00-0003', 'mark' => '!'],
            ['name' => '架空　不在', 'tel' => '0776-00-0099', 'mark' => '!'],
            ['name' => '架空　空', 'tel' => '0776-00-0098', 'mark' => ''],
            ['name' => '架空　別値', 'tel' => '0776-00-0097', 'mark' => '済'],
        ]);
        $m = app(MeiboR11MitatsuMarker::class);

        $s = $m->run($file, false)['stat'];
        $this->assertSame(7, $s['csv_rows']);
        $this->assertSame(5, $s['target_rows']);
        $this->assertSame(4, $s['matched']);
        $this->assertSame(1, $s['unmatched'][MeiboR11MitatsuMarker::WHY_NO_NAME]);
        $this->assertSame(1, $s['same_person_rows']);
        $this->assertSame(3, $s['persons']);
        $this->assertSame(['送付可' => 1, '未達' => 1, '停止' => 1], $s['by_status']);
        $this->assertSame(1, $s['already']);
        $this->assertSame(1, $s['kept_stopped']);
        $this->assertSame(1, $s['to_change']);
        $this->assertSame(0, $s['changed']);
        $this->assertSame(['済' => 1], $s['other_values']);

        $s = $m->run($file, true)['stat'];
        $this->assertSame(1, $s['changed']);
        $this->assertSame('未達', $send->fresh()->dm_status);
        $this->assertSame('架空の返送', $already->fresh()->dm_note);
        $this->assertSame('停止', $stopped->fresh()->dm_status);

        // 2 回目は何も変わらない
        $s = $m->run($file, true)['stat'];
        $this->assertSame(0, $s['changed']);
        $this->assertSame(2, $s['already']);
        $this->assertSame(1, MeiboDmLog::count());
    }

    public function test_ambiguous_rows_are_not_written_and_listed_with_codes(): void
    {
        // 同じ氏名・同じ電話の R11 の人が 2 人。郵便・住所まで合う方に絞る
        $strong = $this->person();
        $weak = $this->person(['zip' => '910-0999', 'address' => '福井市別町9-9']);
        // 電話だけ合う R11 の人が 2 人 → 決められない
        $amb1 = $this->person(['name' => '架空　結衣', 'tel' => '0776-00-0003', 'zip' => '910-0300', 'address' => '福井市丙3', 'master_code' => 'M800001']);
        $amb2 = $this->person(['name' => '架空　結衣', 'tel' => '0776-00-0003', 'zip' => '910-0400', 'address' => '福井市丁4', 'master_code' => 'M800002']);
        $file = $this->r11Csv([
            ['name' => '架空　花子', 'kana' => 'ｶｸｳ ﾊﾅｺ', 'zip' => '910-0001', 'addr1' => '福井市架空町1丁目2-3', 'tel' => '0776-00-0001', 'mark' => '!'],
            ['name' => '架空　結衣', 'kana' => 'ﾍﾞﾂ', 'zip' => '999-0000', 'tel' => '0776-00-0003', 'mark' => '!'],
        ]);

        [$code, $out] = $this->mark($file, ['--apply' => true, '--no-backup' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertSame('未達', $strong->fresh()->dm_status);
        $this->assertSame('送付可', $weak->fresh()->dm_status);
        $this->assertSame('送付可', $amb1->fresh()->dm_status);
        $this->assertSame('送付可', $amb2->fresh()->dm_status);
        $this->assertStringContainsString('M800001・M800002', $out);
        $this->assertMatchesRegularExpression('/\|\s*3\s*\|\s*2\s*\|\s*2 人以上に当たる/u', $out, 'CSV の 3 行目（No.2）として出る');
    }

    public function test_other_special_value_is_reported_but_not_written(): void
    {
        $p = $this->person(['master_code' => 'M800010']);
        $file = $this->r11Csv([['name' => '架空　花子', 'tel' => '0776-00-0001', 'mark' => '!R8.07架空のメモ']]);

        [$code, $out] = $this->mark($file, ['--apply' => true, '--no-backup' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertSame('送付可', $p->fresh()->dm_status);
        $this->assertSame(0, MeiboDmLog::count());
        $this->assertStringContainsString('!R8.07架空のメモ', $out);
        $this->assertStringContainsString('M800010', $out);
    }

    // ---------------------------------------------------------------- 受取拒否 → 停止（2026-12-06 決定）

    public function test_refuse_trial_shows_stop_rows_and_writes_nothing(): void
    {
        $p = $this->person(['master_code' => 'M800020']);
        $file = $this->r11Csv([
            ['name' => '架空　凛', 'tel' => '0776-00-0002', 'mark' => '!'],
            ['name' => '架空　花子', 'tel' => '0776-00-0001', 'mark' => '!R8.07受取拒否'],
        ]);
        $this->person(['name' => '架空　凛', 'tel' => '0776-00-0002']);

        [$code, $out] = $this->mark($file);

        $this->assertSame(0, $code, $out);
        $this->assertSame('送付可', $p->fresh()->dm_status);
        $this->assertSame(0, MeiboDmLog::count());
        $this->assertMatchesRegularExpression('/停止にする人（送付可・未達の人）\s*\|\s*1\s/u', $out);
        $this->assertMatchesRegularExpression('/未達にする人（送付可の人）\s*\|\s*1\s/u', $out);
        $this->assertMatchesRegularExpression('/\|\s*3\s*\|\s*2\s*\|\s*!R8\.07受取拒否\s*\|\s*M800020\s*\|\s*送付可\s*\|\s*停止にする/u', $out);
        $this->assertStringNotContainsString('架空', $out);
        $this->assertStringNotContainsString('0776', $out);
    }

    public function test_refuse_stops_with_note_and_log(): void
    {
        $empty = $this->person();
        $withNote = $this->person(['name' => '架空　凛', 'tel' => '0776-00-0002', 'dm_status' => '未達', 'dm_note' => '架空の返送']);
        $sameNote = $this->person(['name' => '架空　結衣', 'tel' => '0776-00-0003', 'dm_note' => '架空／R11成人名簿で受取拒否（!R8.07受取拒否）']);
        $stopped = $this->person(['name' => '架空　陽菜', 'tel' => '0776-00-0004', 'dm_status' => '停止', 'dm_note' => '架空の停止依頼']);
        $file = $this->r11Csv([
            ['name' => '架空　花子', 'tel' => '0776-00-0001', 'mark' => '!R8.07受取拒否'],
            ['name' => '架空　凛', 'tel' => '0776-00-0002', 'mark' => '!R8.07受取拒否'],
            ['name' => '架空　結衣', 'tel' => '0776-00-0003', 'mark' => '!R8.07受取拒否'],
            ['name' => '架空　陽菜', 'tel' => '0776-00-0004', 'mark' => '!R8.07受取拒否'],
        ]);
        $m = app(MeiboR11MitatsuMarker::class);

        $s = $m->run($file, true)['stat'];

        $this->assertSame(4, $s['refuse_rows']);
        $this->assertSame(4, $s['refuse_persons']);
        $this->assertSame(1, $s['already_stopped']);
        $this->assertSame(3, $s['stopped']);
        $this->assertSame(0, $s['changed']);

        $this->assertSame(['停止', 'R11成人名簿で受取拒否（!R8.07受取拒否）'], [$empty->fresh()->dm_status, $empty->fresh()->dm_note]);
        $this->assertSame(['停止', '架空の返送／R11成人名簿で受取拒否（!R8.07受取拒否）'], [$withNote->fresh()->dm_status, $withNote->fresh()->dm_note]);
        $this->assertSame(['停止', '架空／R11成人名簿で受取拒否（!R8.07受取拒否）'], [$sameNote->fresh()->dm_status, $sameNote->fresh()->dm_note], '同じ文があれば足さない');
        $this->assertSame(['停止', '架空の停止依頼'], [$stopped->fresh()->dm_status, $stopped->fresh()->dm_note], 'すでに停止の人は変えない');

        $log = MeiboDmLog::where('person_id', $withNote->id)->sole();
        $this->assertSame(['未達', '停止', '架空の返送', '架空の返送／R11成人名簿で受取拒否（!R8.07受取拒否）', null],
            [$log->old_status, $log->new_status, $log->old_note, $log->note, $log->changed_by_user_id]);
        $this->assertSame(3, MeiboDmLog::count());

        // 2 回目は何も変わらない
        $s = $m->run($file, true)['stat'];
        $this->assertSame(0, $s['stopped']);
        $this->assertSame(0, $s['to_stop']);
        $this->assertSame(4, $s['already_stopped']);
        $this->assertSame(3, MeiboDmLog::count());
        $this->assertSame('架空の返送／R11成人名簿で受取拒否（!R8.07受取拒否）', $withNote->fresh()->dm_note);
    }

    public function test_refuse_wins_over_mitatsu_for_same_person(): void
    {
        $p = $this->person();
        $file = $this->r11Csv([
            ['name' => '架空　花子', 'tel' => '0776-00-0001', 'mark' => '!'],
            ['name' => '架空　花子', 'tel' => '0776-00-0001', 'mark' => '!R8.07受取拒否'],
        ]);

        $s = app(MeiboR11MitatsuMarker::class)->run($file, true)['stat'];

        $this->assertSame(1, $s['stopped']);
        $this->assertSame(0, $s['changed']);
        $this->assertSame('停止', $p->fresh()->dm_status);
        $this->assertSame(1, MeiboDmLog::count());
    }

    public function test_unmatched_refuse_row_is_listed_and_not_written(): void
    {
        $file = $this->r11Csv([['name' => '架空　不在', 'tel' => '0776-00-0099', 'mark' => '!R8.07受取拒否']]);

        [$code, $out] = $this->mark($file, ['--apply' => true, '--no-backup' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertSame(0, MeiboDmLog::count());
        $this->assertStringContainsString('【受取拒否】' . MeiboR11MitatsuMarker::WHY_NO_NAME, $out);
    }

    public function test_garbled_name_and_utf8_csv(): void
    {
        $p = $this->person(['name' => '架空　髙子']);
        $file = $this->r11Csv([['name' => '架空　?子', 'tel' => '0776-00-0001', 'mark' => '!']], false);

        $this->mark($file, ['--apply' => true, '--no-backup' => true]);

        $this->assertSame('未達', $p->fresh()->dm_status);
    }

    public function test_wrong_file_fails(): void
    {
        $path = $this->tmp . '/wrong.csv';
        file_put_contents($path, "No.,氏名\n1,架空\n");

        [$code, $out] = $this->mark($path);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('列の並び', $out);
    }
}
