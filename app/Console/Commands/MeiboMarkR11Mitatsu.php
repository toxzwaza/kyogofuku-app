<?php

namespace App\Console\Commands;

use App\Models\Meibo\MeiboPerson;
use App\Services\Meibo\MeiboBackup;
use App\Services\Meibo\MeiboR11MitatsuMarker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * R11成人名簿で「!」（DM 未達）の付いた人を名簿の DM 状態「未達」に、「!…受取拒否」の人を「停止」にする。
 *
 *   php artisan meibo:mark-r11-mitatsu R11成人名簿.csv           … 試し（既定）。件数と内訳だけ見る（書かない）
 *   php artisan meibo:mark-r11-mitatsu R11成人名簿.csv --apply   … バックアップを取ってから書き換える（送付可→未達、受取拒否は送付可・未達→停止）
 *
 * 突き合わせと書き換えのきまりは MeiboR11MitatsuMarker を参照。何度流しても同じ結果。
 * 画面・ログに氏名・住所・電話は出さない（件数・CSV の行番号・統合ID だけ）。
 */
class MeiboMarkR11Mitatsu extends Command
{
    protected $signature = 'meibo:mark-r11-mitatsu
        {file : R11成人名簿.csv（Shift-JIS。4列目に未達の印「!」）}
        {--apply : 本当に書き換える（付けなければ試しで、DB には書かない）}
        {--no-backup : 書く前のバックアップを取らない（試験用。本番では付けない）}';

    protected $description = 'R11成人名簿の4列目に「!」（DM 未達）の付いた人を名簿と突き合わせ、DM 状態を「未達」に（「!…受取拒否」は「停止」に）する（既定は試し）';

    public function handle(MeiboR11MitatsuMarker $marker, MeiboBackup $backup): int
    {
        @set_time_limit(0);
        if ((int) ini_get('memory_limit') > 0 && (int) ini_get('memory_limit') < 512) {
            @ini_set('memory_limit', '512M');
        }
        $apply = (bool) $this->option('apply');
        $this->line($apply ? '【DM 状態を「未達」「停止」にする（--apply）】' : '【試しに数えるだけ。DB には書きません（書くときは --apply）】');

        try {
            if ($apply) {
                if ($this->option('no-backup')) {
                    $this->warn('バックアップを取りません（--no-backup）');
                } else {
                    foreach ($backup->dump() as $table => $b) {
                        $this->line(sprintf('バックアップ：%s %s 行 → %s', $table, number_format($b['rows']), $b['path']));
                    }
                }
            }
            $r = $marker->run($this->argument('file'), $apply);
        } catch (\Throwable $e) {
            $this->error('処理できませんでした：' . $e->getMessage());
            Log::error('meibo:mark-r11-mitatsu 失敗', ['error' => $e->getMessage(), 'apply' => $apply]);

            return self::FAILURE;
        }

        $s = $r['stat'];
        $n = fn ($v) => number_format($v);
        $rows = [
            ['CSV の人（見出しを除く）', $n($s['csv_rows'])],
            ['「!」だけの行（未達にする対象）', $n($s['target_rows'])],
            ['「!」に「受取拒否」が続く行（停止にする対象）', $n($s['refuse_rows'])],
            ['「!」にほかの文字が続く行（書き換えない・下に別に出す）', $n($s['special_rows'])],
            ['R11 の人 1 人に決まった行', $n($s['matched'])],
            ['　うち 2 人以上に当たり、一致の多い 1 人に絞った', $n($s['narrowed_by_hits'])],
        ];
        foreach ($s['unmatched'] as $why => $c) {
            $rows[] = ["見つからない行：{$why}", $n($c)];
        }
        $rows[] = ['2 人以上に当たって決められない行', $n($s['ambiguous'])];
        $rows[] = ['同じ人に 2 行以上当たった行', $n($s['same_person_rows'])];
        $rows[] = ['当たった人（重なりを除く）', $n($s['persons'])];
        foreach (array_unique([...MeiboPerson::STATUSES, ...array_keys($s['by_status'])]) as $st) {
            $rows[] = ["　今の DM 状態：{$st}", $n($s['by_status'][$st] ?? 0)];
        }
        $rows[] = ['【未達】すでに未達（そのまま）', $n($s['already'])];
        $rows[] = ['【未達】停止など送付可以外（変えない）', $n($s['kept_stopped'])];
        $rows[] = [$apply ? '【未達】未達にした人' : '【未達】未達にする人（送付可の人）', $n($apply ? $s['changed'] : $s['to_change'])];
        $rows[] = ['　うち DM 備考が空なので「' . MeiboR11MitatsuMarker::NOTE . '」を入れる', $n($s['note_filled'])];
        $rows[] = ['【停止】受取拒否で当たった人', $n($s['refuse_persons'])];
        $rows[] = ['【停止】すでに停止（そのまま）', $n($s['already_stopped'])];
        $rows[] = [$apply ? '【停止】停止にした人' : '【停止】停止にする人（送付可・未達の人）', $n($apply ? $s['stopped'] : $s['to_stop'])];
        if ($s['note_too_long']) {
            $rows[] = ['　うち備考が長すぎて受取拒否の文を足せない（停止だけにする）', $n($s['note_too_long'])];
        }
        $this->table(['内訳', '件数'], $rows);

        if ($s['other_values']) {
            $this->warn('4列目に「!」で始まらない値があります（書き換えません）：'
                . implode('、', array_map(fn ($v, $c) => "{$v}（{$c}）", array_keys($s['other_values']), $s['other_values'])));
        }
        if ($r['refuse']) {
            $this->line('');
            $this->line('■ 受取拒否の行（停止にする。DM 備考に「R11成人名簿で受取拒否（印の文字）」を記載）');
            $this->table(['CSV の行', 'No.', '4列目の値', '統合ID', '今の DM 状態', 'すること'], array_map(
                fn ($x) => [$x['row'], $x['no'], $x['value'], $x['code'], $x['status'], $x['action']],
                $r['refuse'],
            ));
        }
        if ($r['special']) {
            $this->line('');
            $this->line('■「!」にほかの文字が続く行（扱いを決めていないので書き換えていません）');
            $this->table(['CSV の行', 'No.', '4列目の値', '当たった統合ID', '今の DM 状態', '見つからない理由'], array_map(
                fn ($x) => [$x['row'], $x['no'], $x['value'], $x['code'] ?? '', $x['status'] ?? '', $x['why'] ?? ''],
                $r['special'],
            ));
        }
        if ($r['unmatched'] || $r['ambiguous']) {
            $this->line('');
            $this->line('■ 書き換えなかった「!」の行（CSV の行番号は見出しが 1 行目。エクセルの行番号と同じ）');
            $list = array_merge(
                array_map(fn ($x) => [$x['row'], $x['no'], ($x['refuse'] ? '【受取拒否】' : '') . $x['why'], ''], $r['unmatched']),
                array_map(fn ($x) => [$x['row'], $x['no'], ($x['refuse'] ? '【受取拒否】' : '') . '2 人以上に当たる', implode('・', $x['codes'])], $r['ambiguous']),
            );
            usort($list, fn ($a, $b) => $a[0] <=> $b[0]);
            $this->table(['CSV の行', 'No.', '理由', '当たった統合ID'], $list);
        }

        Log::info('meibo:mark-r11-mitatsu ' . ($apply ? '完了' : '(試し)'), $s + [
            'unmatched_rows' => array_column($r['unmatched'], 'row'),
            'ambiguous_rows' => array_column($r['ambiguous'], 'row'),
        ]);

        return self::SUCCESS;
    }
}
