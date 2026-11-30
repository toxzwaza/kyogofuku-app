<?php

namespace App\Console\Commands;

use App\Services\Meibo\MeiboBackup;
use App\Services\Meibo\MeiboImoutoImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * 「11年成人顧客妹」の表を名簿に取り込む。taskboard page-126（名簿管理機能からcsv出力機能-9）。
 *
 *   php artisan meibo:import-r11-imouto 11年成人顧客妹.xlsx --dry-run      … 判定と件数だけ見る（書かない）
 *   php artisan meibo:import-r11-imouto 11年成人顧客妹.xlsx --pick=12=M001234
 *                                                                       … 止まった行の人を決めて取り込む
 *
 * 判定のしかたは MeiboImoutoImporter を参照。書く前に名簿・ラベルの表をバックアップする。
 * 読みを分けた一覧（個人情報入り）は --split-list で指定したファイルにだけ書く（画面・ログには出さない）。
 */
class MeiboImportR11Imouto extends Command
{
    protected $signature = 'meibo:import-r11-imouto
        {file : 11年成人顧客妹の表（xlsx か CSV。見出しに 宛名氏名・郵便番号・都道府県・住所・電話）}
        {--dry-run : 書かずに判定と件数だけ表示する}
        {--pick=* : 止まった行の人を決める。行番号=統合ID（M…）か 行番号=new（新規として足す）。何度でも付けられる}
        {--split-list= : 氏名と読み（フリガナ）を分けた結果の一覧（CSV）を書き出す先。個人情報が入るので共有の場所に置かない}
        {--no-backup : 書く前のバックアップを取らない（試験用。本番では付けない）}';

    protected $description = '11年成人顧客妹の表を名簿と突き合わせて取り込み（同じ人は出所 H_R11妹 を足す・ほかは新規）、全員にラベル「R11成人顧客妹」を付ける';

    public function handle(MeiboImoutoImporter $importer, MeiboBackup $backup): int
    {
        @set_time_limit(0);
        if ((int) ini_get('memory_limit') > 0 && (int) ini_get('memory_limit') < 512) {
            @ini_set('memory_limit', '512M');
        }
        $dry = (bool) $this->option('dry-run');
        $picks = [];
        foreach ((array) $this->option('pick') as $p) {
            if (! preg_match('/^(\d+)=(M\d{6}|\d+|new)$/', trim($p), $m)) {
                $this->error("--pick の形が違います：{$p}（例 --pick=12=M001234 か --pick=12=new）");

                return self::FAILURE;
            }
            $picks[(int) $m[1]] = $m[2];
        }
        $this->line($dry ? '【試しに判定するだけ（--dry-run）。DB には書きません】' : '【取り込み】');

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
            $r = $importer->run($this->argument('file'), ! $dry, $picks);
        } catch (\Throwable $e) {
            $this->error('取り込めませんでした：' . $e->getMessage());
            Log::error('meibo:import-r11-imouto 失敗', ['error' => $e->getMessage(), 'dry_run' => $dry]);

            return self::FAILURE;
        }
        $s = $r['stat'];
        $n = fn ($v) => number_format($v);
        $this->table(['内訳', '件数'], [
            ['表の行', $n($s['rows'])],
            ['同じ人（出所に ' . MeiboImoutoImporter::SOURCE . ' を足す）', $n($s['same'])],
            ['　うち --pick で決めた', $n($s['same_picked'])],
            ['　うちもう ' . MeiboImoutoImporter::SOURCE . ' が付いている（2 回目以降）', $n($s['same_already'])],
            ['　住所を新しくした', $n($s['addr_updated'])],
            ['　電話を新しくした', $n($s['tel_updated'])],
            ['　フリガナを入れた（空だった）', $n($s['kana_filled'])],
            ['新規', $n($s['new'])],
            ['　うち氏名だけ一致（同姓同名の別人）', $n($s['new_same_name'])],
            ['　うち氏名と 1 項目だけ一致（同姓同名の別人）', $n($s['new_one_item'])],
            ['　うち --pick で新規にした', $n($s['new_picked'])],
            ['止めた行（取り込まない）', $n($s['stopped'])],
            ['ラベル「R11成人顧客妹」を新しく付ける', $n($s['label_new'])],
            ['　もう付いている', $n($s['label_already'])],
            [($dry ? '取り込んだ後の' : '今の') . '「R11成人顧客妹」の人', $n($s['label_after'])],
            ['名簿の人数（前 → ' . ($dry ? '取り込んだ後' : '後') . '）', $n($s['persons_before']) . ' → ' . $n($s['persons_after'])],
        ]);
        if ($r['stopped']) {
            $this->warn('止めた行（名前・住所は出しません。候補の統合ID と一致した項目だけ）：');
            foreach ($r['stopped'] as $st) {
                $this->line("　行 {$st['row']}：{$st['why']}");
                foreach ($st['candidates'] as $c) {
                    $this->line("　　候補 {$c['code']}" . ($c['hits'] ? '（一致：' . implode('・', $c['hits']) . '）' : ''));
                }
            }
        }
        if ($path = $this->option('split-list')) {
            $this->writeSplitList($path, $r['split']);
            $this->line("氏名と読みを分けた一覧を書きました：{$path}（個人情報入り。確かめたら消してください）");
        }

        Log::info('meibo:import-r11-imouto ' . ($dry ? '(dry-run)' : '完了'), $s + ['stopped_rows' => array_column($r['stopped'], 'row')]);

        return self::SUCCESS;
    }

    private function writeSplitList(string $path, array $split): void
    {
        $fh = fopen($path, 'w');
        if ($fh === false) {
            throw new \RuntimeException("書けません：{$path}");
        }
        @chmod($path, 0600);
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['行番号', '分ける前（宛名氏名とふりがな）', '氏名', 'フリガナ', '住所', '使わなかった住所のふりがな', '備考'], ',', '"', '');
        foreach ($split as $x) {
            fputcsv($fh, [$x['row'], $x['before'], $x['name'], $x['kana'], $x['address'], $x['address_reading'], $x['kana_missing'] ? 'ふりがなが一部の字にしか無いためフリガナは空' : ''], ',', '"', '');
        }
        fclose($fh);
    }
}
