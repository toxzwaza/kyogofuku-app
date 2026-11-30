<?php

namespace App\Console\Commands;

use App\Services\Meibo\MeiboBackup;
use App\Services\Meibo\MeiboYukataMarker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * 浴衣から来た人の印を付ける。taskboard page-126（名簿管理機能からcsv出力機能-8）。
 *
 *   php artisan meibo:mark-yukata R11成人名簿.csv --dry-run   … 件数と内訳だけ見る（書かない）
 *   php artisan meibo:mark-yukata R11成人名簿.csv             … バックアップを取ってから、ラベル「浴衣きっかけ」を付ける（note にきっかけの値）
 *
 * 書き換えるのはラベル「浴衣きっかけ」だけ（無ければ作る。統合ID・出所・DM 状態は触らない）。何度流しても同じ結果。
 * 画面・ログに氏名・住所は出さない（件数と理由だけ）。
 */
class MeiboMarkYukata extends Command
{
    protected $signature = 'meibo:mark-yukata
        {file : R11成人名簿.csv（Shift-JIS。12列目が「ゆかたきっかけ」）}
        {--dry-run : 書かずに件数と内訳だけ表示する}
        {--no-backup : 書く前のバックアップを取らない（試験用。本番では付けない）}';

    protected $description = 'R11成人名簿の「ゆかたきっかけ」に記入のある人を名簿と突き合わせ、ラベル「浴衣きっかけ」を付ける（note にきっかけの値）';

    public function handle(MeiboYukataMarker $marker, MeiboBackup $backup): int
    {
        @set_time_limit(0);
        if ((int) ini_get('memory_limit') > 0 && (int) ini_get('memory_limit') < 512) {
            @ini_set('memory_limit', '512M');
        }
        $dry = (bool) $this->option('dry-run');
        $this->line($dry ? '【試しに数えるだけ（--dry-run）。DB には書きません】' : '【ラベル「浴衣きっかけ」を付ける】');

        try {
            if (! $dry) {
                if ($this->option('no-backup')) {
                    $this->warn('バックアップを取りません（--no-backup）');
                } else {
                    foreach ($backup->dump() as $table => $b) {
                        $this->line(sprintf('バックアップ：%s %s 行 → %s', $table, number_format($b['rows']), $b['path']));
                    }
                }
            }
            $s = $marker->run($this->argument('file'), ! $dry);
        } catch (\Throwable $e) {
            $this->error('ラベルを付けられませんでした：' . $e->getMessage());
            Log::error('meibo:mark-yukata 失敗', ['error' => $e->getMessage(), 'dry_run' => $dry]);

            return self::FAILURE;
        }

        $n = fn ($v) => number_format($v);
        $rows = [
            ['CSV の人（見出しを除く）', $n($s['csv_rows'])],
            ['うち「ゆかたきっかけ」に記入のある行', $n($s['yukata_rows'])],
        ];
        foreach ($s['by_value'] as $v => $c) {
            $rows[] = ["　{$v}", $n($c)];
        }
        $rows[] = ['名簿の人に当たった行', $n($s['matched'])];
        $rows[] = ['　うち 2 人以上に当たり、一致の多い 1 人に絞った', $n($s['narrowed_by_hits'])];
        $rows[] = ['　うち 2 人以上に当たり、R11 の人で 1 人に絞った', $n($s['narrowed_by_r11'])];
        foreach ($s['unmatched'] as $why => $c) {
            $rows[] = ["当たらない行：{$why}", $n($c)];
        }
        $rows[] = ['2 人以上に当たって決められない行', $n($s['ambiguous'])];
        $rows[] = ['同じ人に 2 行以上当たった行', $n($s['same_person_rows']) . ($s['conflict'] ? "（うち値が違う {$n($s['conflict'])}）" : '')];
        $rows[] = ['ラベルを付ける人', $n($s['persons'])];
        $rows[] = ['　新しく付ける', $n($s['new'])];
        $rows[] = ['　きっかけの値を変える', $n($s['changed'])];
        $rows[] = ['　もう同じ値が付いている', $n($s['unchanged'])];
        $rows[] = [($dry ? '付けた後の' : '今の') . '「浴衣きっかけ」の人（名簿全体）', $n($s['total_after'])];
        $this->table(['内訳', '件数'], $rows);
        if ($s['unknown_values']) {
            $this->warn('決まった値（' . implode('／', \App\Models\Meibo\MeiboPerson::YUKATA_TRIGGERS) . '）以外の値があります。そのまま入れます：'
                . implode('、', array_map(fn ($v, $c) => "{$v}（{$c}）", array_keys($s['unknown_values']), $s['unknown_values'])));
        }

        Log::info('meibo:mark-yukata ' . ($dry ? '(dry-run)' : '完了'), $s);

        return self::SUCCESS;
    }
}
