<?php

namespace App\Services\Meibo;

use App\Models\Meibo\MeiboLabel;
use App\Models\Meibo\MeiboPerson;
use App\Support\CsvCell;
use Illuminate\Support\Facades\DB;

/**
 * 名簿の CSV（選んだ人を書き出す）。仕様は taskboard page-121。
 *
 * - 列はプリセット（宛名用＝既定／一覧の全項目）を元に、画面で足し引きする。
 *   生年月日・性別・保護者フリガナは選べる列に入れない（一覧の API でも返していない）
 * - 並びはプリセットで決まる：宛名用＝ラベルと同じ郵便番号順、全項目＝一覧と同じ並び
 * - 文字コードは UTF-8（BOM 付き）か CP932（Shift-JIS）。CP932 に無い字は「?」になるので、出力前に件数を数えられる
 * - 1,000 人ずつ読んでその場で書く（全員をメモリに持たない）
 */
class MeiboCsvExport
{
    /** 列（画面のチェックの並び）→ 見出し */
    public const COLUMN_LABELS = [
        'master_code' => '統合ID',
        'pref' => '都道府県',
        'seijin_year' => '成人式年',
        'name' => '氏名',
        'kana' => 'フリガナ',
        'zip' => '郵便番号',
        'address' => '住所',
        'tel' => '電話',
        'mobile' => '携帯',
        'guardian_name' => '保護者氏名',
        'dm_status' => 'DM状態',
        'dm_note' => 'DM備考',
        'source_versions' => '出所',
        'merge_count' => '統合件数',
        'labels' => 'ラベル',
        'yukata_trigger' => '浴衣きっかけ',
        'addressee_name' => '宛名氏名',
        'addressee_kana' => '宛名フリガナ',
        'tantou' => '担当',
    ];

    /** プリセット：見出し（ファイル名にも使う）・列（この順に出す）・並び */
    public const PRESETS = [
        'address' => [
            'label' => '宛名用',
            'columns' => ['master_code', 'zip', 'pref', 'address', 'addressee_name', 'addressee_kana'],
            'order' => 'label',
        ],
        'all' => [
            'label' => '全項目',
            'columns' => [
                'master_code', 'pref', 'seijin_year', 'name', 'kana', 'zip', 'address', 'tel', 'mobile',
                'guardian_name', 'dm_status', 'dm_note', 'source_versions', 'merge_count', 'labels', 'yukata_trigger',
            ],
            'order' => 'list',
        ],
    ];

    public const ENCODINGS = ['utf8', 'cp932'];

    /** DB から読む列（宛名・担当は読んだ値から作る。ラベル・浴衣きっかけはラベルの表から読む） */
    private const DB_COLUMNS = [
        'id', 'master_code', 'pref', 'seijin_year', 'name', 'kana', 'zip', 'address', 'tel', 'mobile',
        'guardian_name', 'dm_status', 'dm_note', 'source_versions', 'merge_count',
    ];

    /**
     * CP932 に無いが、よく似た字が CP932 にあるもの（Mac・Web から入った字の定番の置き換え）。
     * 〜（波ダッシュ）→～、−（マイナス）→－ など。置き換えても残る字は「?」になる
     */
    private const CP932_FIX = [
        "\u{301C}" => "\u{FF5E}", // 〜 → ～
        "\u{2016}" => "\u{2225}", // ‖ → ∥
        "\u{2212}" => "\u{FF0D}", // − → －
        "\u{00A2}" => "\u{FFE0}", // ¢ → ￠
        "\u{00A3}" => "\u{FFE1}", // £ → ￡
        "\u{00AC}" => "\u{FFE2}", // ¬ → ￢
        "\u{2014}" => "\u{2015}", // — → ―
    ];

    /** 画面（出力のモーダル）に渡す列とプリセット */
    public static function clientConfig(): array
    {
        return [
            'columns' => self::COLUMN_LABELS,
            'presets' => array_map(fn ($p) => ['label' => $p['label'], 'columns' => $p['columns']], self::PRESETS),
            'limit' => (int) config('meibo.select_limit', 50000),
        ];
    }

    /** @var string[] */
    private array $columns;

    private string $addressee;

    private string $tantou;

    private string $encoding;

    /**
     * @param  string[]  $columns  出す列（COLUMN_LABELS のキー。並びは order() で決める）
     */
    public function __construct(
        private string $preset,
        array $columns,
        string $addressee = 'self',
        string $encoding = 'utf8',
        string $tantou = '',
    ) {
        $this->preset = isset(self::PRESETS[$preset]) ? $preset : 'address';
        $this->columns = self::order($this->preset, $columns);
        $this->addressee = $addressee === 'guardian' ? 'guardian' : 'self';
        $this->encoding = in_array($encoding, self::ENCODINGS, true) ? $encoding : 'utf8';
        $this->tantou = trim($tantou);
    }

    /**
     * 出す列の並び：プリセットの列（プリセットの順）→ 足した列（画面の並び）。知らない列・重複は捨てる。
     *
     * @param  string[]  $columns
     * @return string[]
     */
    public static function order(string $preset, array $columns): array
    {
        $want = array_flip(array_intersect($columns, array_keys(self::COLUMN_LABELS)));
        $base = self::PRESETS[$preset]['columns'] ?? [];
        $out = array_values(array_filter($base, fn ($c) => isset($want[$c])));
        foreach (array_keys(self::COLUMN_LABELS) as $c) {
            if (isset($want[$c]) && ! in_array($c, $out, true)) {
                $out[] = $c;
            }
        }

        return $out;
    }

    /** @return string[] */
    public function columns(): array
    {
        return $this->columns;
    }

    public function presetLabel(): string
    {
        return self::PRESETS[$this->preset]['label'];
    }

    public function encodingLabel(): string
    {
        return $this->encoding === 'cp932' ? 'Shift-JIS' : 'UTF-8';
    }

    /**
     * 選んだ id をプリセットの並びにする（名簿にいない人は落ちる。$status があればその DM 状態の人だけ）。
     *
     * @param  int[]  $ids
     * @return int[]
     */
    public function orderedIds(MeiboQuery $query, array $ids, ?string $status): array
    {
        return self::PRESETS[$this->preset]['order'] === 'label'
            ? $query->labelOrder($ids, $status)
            : $query->listOrder($ids, $status);
    }

    /** ファイル名：meibo_<プリセット>_<日時>_<件数>件.csv（県名・検索語・氏名は入れない） */
    public function fileName(int $count, ?\DateTimeInterface $at = null): string
    {
        $at ??= now();

        return sprintf('meibo_%s_%s_%d件.csv', $this->presetLabel(), $at->format('Ymd_His'), $count);
    }

    /** 英字だけのファイル名（Content-Disposition の filename= 用） */
    public function asciiFileName(int $count, ?\DateTimeInterface $at = null): string
    {
        $at ??= now();

        return sprintf('meibo_%s_%s_%d.csv', $this->preset, $at->format('Ymd_His'), $count);
    }

    /**
     * 1 人ずつ、出す列の値（UTF-8・数式よけ済み）を $orderedIds の順に返す。1,000 人ずつ読む。
     *
     * @param  int[]  $orderedIds
     * @return \Generator<int, string[]>
     */
    public function rows(array $orderedIds, int $chunk = 1000): \Generator
    {
        foreach (array_chunk($orderedIds, $chunk) as $part) {
            $rows = DB::table('meibo_persons')->whereIn('id', $part)->get(self::DB_COLUMNS)->keyBy('id');
            $labels = array_intersect($this->columns, ['labels', 'yukata_trigger']) ? MeiboQuery::labelsFor($part) : [];
            foreach ($part as $id) {
                if ($r = $rows->get($id)) {
                    $r->labels = $labels[$id] ?? [];
                    yield array_map(fn ($c) => CsvCell::escapeFormula($this->cell($r, $c)), $this->columns);
                }
            }
        }
    }

    private function cell(object $r, string $column): string
    {
        $s = fn ($v) => $v === null ? '' : (string) $v;
        $toGuardian = $this->addressee === 'guardian' && $s($r->guardian_name) !== '';

        return match ($column) {
            // 宛名はラベルと同じ：保護者宛でも保護者名が無い人は本人宛
            'addressee_name' => $toGuardian ? $s($r->guardian_name) : $s($r->name),
            // 保護者のフリガナは出さない（仕様）ので、保護者宛の人は空にする
            'addressee_kana' => $toGuardian ? '' : $s($r->kana),
            'tantou' => $this->tantou,
            'merge_count' => (string) (int) $r->merge_count,
            // 出所は短い名前（「、」区切り）。知らないコードはコードのまま、出所なしは空
            'source_versions' => MeiboPerson::sourceLabel($r->source_versions),
            // 付いているラベルの名前を「、」でつなぐ（ラベル名の順）
            'labels' => implode('、', array_column($r->labels ?? [], 'name')),
            // ラベル「浴衣きっかけ」の note（きっかけの値）。付いていない人は空
            'yukata_trigger' => (string) (collect($r->labels ?? [])->firstWhere('name', MeiboLabel::YUKATA)['note'] ?? ''),
            default => $s($r->{$column} ?? null),
        };
    }

    /** 見出しの行 */
    public function header(): array
    {
        return array_map(fn ($c) => self::COLUMN_LABELS[$c], $this->columns);
    }

    /**
     * CP932 で書くと「?」になる字を含む人の数（UTF-8 のときは数えない＝0）。
     *
     * @param  int[]  $orderedIds
     */
    public function countUnencodable(array $orderedIds): int
    {
        if ($this->encoding !== 'cp932') {
            return 0;
        }
        $n = 0;
        foreach ($this->rows($orderedIds) as $row) {
            foreach ($row as $v) {
                if (! self::fitsCp932($v)) {
                    $n++;
                    break;
                }
            }
        }

        return $n;
    }

    public static function fitsCp932(string $v): bool
    {
        $v = strtr($v, self::CP932_FIX);

        return mb_convert_encoding(mb_convert_encoding($v, 'CP932', 'UTF-8'), 'UTF-8', 'CP932') === $v;
    }

    /**
     * CSV を $stream に書く（UTF-8 は BOM 付き。CP932 は無い字を「?」にする）。
     *
     * @param  resource  $stream
     * @param  int[]  $orderedIds
     */
    public function write($stream, array $orderedIds): void
    {
        $cp932 = $this->encoding === 'cp932';
        $prevSub = mb_substitute_character();
        if ($cp932) {
            mb_substitute_character(0x3F); // 「?」
        } else {
            fwrite($stream, "\xEF\xBB\xBF");
        }
        try {
            $put = function (array $row) use ($stream, $cp932) {
                if ($cp932) {
                    $row = array_map(fn ($v) => mb_convert_encoding(strtr($v, self::CP932_FIX), 'CP932', 'UTF-8'), $row);
                }
                // escape は空にする：CP932 の「表」「ソ」などは 2 バイト目が \（0x5C）で、既定の escape だと直後の " が二重にならず列が崩れる
                fputcsv($stream, $row, ',', '"', '');
            };
            $put($this->header());
            foreach ($this->rows($orderedIds) as $row) {
                $put($row);
            }
        } finally {
            mb_substitute_character($prevSub);
        }
    }
}
