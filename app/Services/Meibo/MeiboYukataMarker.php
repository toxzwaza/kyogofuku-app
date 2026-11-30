<?php

namespace App\Services\Meibo;

use App\Models\Meibo\MeiboLabel;
use App\Models\Meibo\MeiboPerson;
use Illuminate\Support\Facades\DB;

/**
 * 浴衣から来た人の印を付ける（meibo:mark-yukata の中身）。taskboard page-126。
 *
 * R11成人名簿.csv（Shift-JIS）の「ゆかたきっかけ」列（12列目）に記入のある人を、名簿の人と突き合わせて
 * ラベル「浴衣きっかけ」を付け、そのラベルの note にきっかけの値を入れる（ラベルが無ければ作る）。
 *
 * 突き合わせは R11 取り込み（名簿管理システム scripts/build_master.py の read_r11・r11_hits）と同じ考え方：
 *  - 氏名（NFKC・空白を除く）が同じ人を候補にする。氏名に「?」（Shift-JIS で表せなかった字）があれば任意の1字として探す
 *  - 候補と 電話・郵便・住所（番地の数字の並び）・フリガナ を比べ、「電話が一致」か「2項目以上一致」なら同じ人
 *  - 同じ人の条件を満たす人が2人以上いるときは、一番強く一致した人（電話の一致 → 一致した項目の数。build_master.py と同じ）、
 *    それでも並ぶときは出所に G_R11 を含む人に絞る（R11 の行は取り込みで必ず G_R11 の人になっているため）。
 *    それでも1人に決まらなければ印を付けない（件数と理由だけ出す）
 *
 * 書き換えるのはラベル「浴衣きっかけ」の付き方と note だけ。統合ID・出所・DM 状態などには触らない。
 * CSV に当たらなくなった人からラベルを外すことはしない（画面で付けた人を消さない）。何度流しても同じ結果になる。
 * 画面・ログに氏名・住所は出さない（件数と理由だけ）。
 */
class MeiboYukataMarker
{
    /** R11成人名簿.csv の列（0 始まり）。見出し：No., ﾌﾘｶﾞﾅ, 氏名, (印), 〒, 住所１, 住所２, TEL., TEL3., 保護者, 学校名, ゆかたきっかけ, (続柄) */
    private const COL_KANA = 1;

    private const COL_NAME = 2;

    private const COL_ZIP = 4;

    private const COL_ADDR1 = 5;

    private const COL_ADDR2 = 6;

    private const COL_TEL = 7;

    private const COL_TEL3 = 8;

    private const COL_YUKATA = 11;

    /**
     * @return array 件数（rows・yukata_rows・by_value・unknown_values・marked・already・changed・unmatched・ambiguous など）
     */
    public function run(string $path, bool $write): array
    {
        $rows = $this->readYukataRows($path);

        $stat = [
            'csv_rows' => $rows['csv_rows'],
            'yukata_rows' => count($rows['items']),
            'by_value' => [],
            'unknown_values' => [],
            'matched' => 0,
            'narrowed_by_hits' => 0,
            'narrowed_by_r11' => 0,
            'unmatched' => ['氏名が名簿にいない' => 0, '氏名は合うが一致が1項目以下' => 0],
            'ambiguous' => 0,
            'same_person_rows' => 0,
            'conflict' => 0,
            'persons' => 0,
            'new' => 0,
            'unchanged' => 0,
            'changed' => 0,
            'total_after' => 0,
        ];
        foreach ($rows['items'] as $it) {
            $stat['by_value'][$it['value']] = ($stat['by_value'][$it['value']] ?? 0) + 1;
            if (! in_array($it['value'], MeiboPerson::YUKATA_TRIGGERS, true)) {
                $stat['unknown_values'][$it['value']] = ($stat['unknown_values'][$it['value']] ?? 0) + 1;
            }
        }

        $label = MeiboLabel::where('name', MeiboLabel::YUKATA)->first();
        [$byName, $persons] = $this->loadPersons($label?->id);

        // 人ごとに付ける値（同じ人に2行以上当たったら、「未記入」より書いてある値を優先する）
        $plan = [];
        foreach ($rows['items'] as $it) {
            $cands = self::candidates($it, $byName);
            if (! $cands) {
                $stat['unmatched']['氏名が名簿にいない']++;

                continue;
            }
            // 同じ人の条件を満たす候補と、その一致の強さ（電話が一致しているか, 一致した項目の数）
            $score = [];
            foreach ($cands as $id) {
                $h = self::hits($it, $persons[$id]);
                if (in_array('電話', $h, true) || count($h) >= 2) {
                    $score[$id] = [(int) in_array('電話', $h, true), count($h)];
                }
            }
            if (! $score) {
                $stat['unmatched']['氏名は合うが一致が1項目以下']++;

                continue;
            }
            // 一番強く一致した人に絞る（build_master.py と同じく 電話の一致 → 項目の数 の順で比べる）
            $best = max($score);
            $same = array_keys(array_filter($score, fn ($k) => $k === $best));
            if (count($score) > 1 && count($same) === 1) {
                $stat['narrowed_by_hits']++;
            }
            if (count($same) > 1) {
                $r11 = array_values(array_filter($same, fn ($id) => $persons[$id]['r11']));
                if (count($r11) !== 1) {
                    $stat['ambiguous']++;

                    continue;
                }
                $stat['narrowed_by_r11']++;
                $same = $r11;
            }
            $stat['matched']++;
            $id = $same[0];
            if (isset($plan[$id])) {
                $stat['same_person_rows']++;
                if ($plan[$id] !== $it['value']) {
                    $stat['conflict']++;
                    if ($plan[$id] === '未記入') {
                        $plan[$id] = $it['value'];
                    }
                }

                continue;
            }
            $plan[$id] = $it['value'];
        }

        $stat['persons'] = count($plan);
        $updates = [];
        foreach ($plan as $id => $value) {
            $cur = $persons[$id]['yukata'];
            if ($cur === $value) {
                $stat['unchanged']++;

                continue;
            }
            $cur === null ? $stat['new']++ : $stat['changed']++;
            $updates[$value][] = $id;
        }

        $current = $label ? DB::table('meibo_label_person')->where('label_id', $label->id)->count() : 0;
        if ($write && $updates) {
            DB::transaction(function () use ($updates, &$label) {
                $label ??= MeiboLabel::findOrCreateByName(MeiboLabel::YUKATA, 'pink');
                $now = now();
                foreach ($updates as $value => $ids) {
                    foreach (array_chunk($ids, 500) as $part) {
                        DB::table('meibo_label_person')->upsert(
                            array_map(fn ($id) => ['label_id' => $label->id, 'person_id' => $id, 'note' => $value, 'created_at' => $now], $part),
                            ['label_id', 'person_id'],
                            ['note'],
                        );
                    }
                }
            });
        }
        $stat['total_after'] = $write
            ? DB::table('meibo_label_person')->where('label_id', $label?->id ?? 0)->count()
            : $current + $stat['new'];

        return $stat;
    }

    /** きっかけの値をそろえる（全角・半角、WEBサイト／Webサイト の表記ゆれ） */
    public static function normalizeValue(string $v): string
    {
        $v = self::nfkc($v);
        $v = preg_replace('/\s+/u', '', $v);
        if (preg_match('/^web(サイト)?$/iu', $v)) {
            return 'Webサイト';
        }
        // 「チラシ/SNS」「チラシ、SNS」なども「チラシ・SNS」にまとめる
        if (preg_match('/^チラシ[・\/、,･]SNS$/iu', $v)) {
            return 'チラシ・SNS';
        }
        if (strcasecmp($v, 'sns') === 0) {
            return 'SNS';
        }

        return $v;
    }

    /**
     * CSV から「ゆかたきっかけ」に記入のある行だけを読む（Shift-JIS。UTF-8 でも読める）
     *
     * @return array{csv_rows:int, items:array<int, array>}
     */
    private function readYukataRows(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new \RuntimeException("ファイルを読めません：{$path}");
        }
        $raw = file_get_contents($path);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        } elseif (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'CP932');
        }
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, $raw);
        rewind($fh);
        $header = fgetcsv($fh, 0, ',', '"', '');
        if (! $header || ! isset($header[self::COL_YUKATA]) || ! str_contains((string) $header[self::COL_YUKATA], 'ゆかた')) {
            fclose($fh);
            throw new \RuntimeException('12列目が「ゆかたきっかけ」ではありません。R11成人名簿.csv を渡してください');
        }
        $csvRows = 0;
        $items = [];
        while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            $row = array_pad($row, 13, '');
            $name = self::nameKey($row[self::COL_NAME]);
            if ($name === '') {
                continue;
            }
            // 見出しの2行目（〒欄に数字がない説明行）は除く
            $zip = self::nfkc($row[self::COL_ZIP]);
            if ($zip !== '' && ! preg_match('/\d/', $zip)) {
                continue;
            }
            $csvRows++;
            $value = self::normalizeValue((string) $row[self::COL_YUKATA]);
            if ($value === '') {
                continue;
            }
            $tels = [];
            foreach ([self::COL_TEL, self::COL_TEL3] as $c) {
                $d = self::digits($row[$c]);
                if (strlen($d) >= 9) {
                    $tels[$d] = true;
                }
            }
            $items[] = [
                'name' => $name,
                'kana' => self::kata($row[self::COL_KANA]),
                'zip' => self::digits($zip),
                // 照合には化けた値も含む元の住所の数字の並びを使う（build_master.py の r11_hits と同じ）
                'addr_nums' => self::addrNums(self::nfkc($row[self::COL_ADDR1]) . self::nfkc($row[self::COL_ADDR2])),
                'tels' => array_keys($tels),
                'value' => $value,
            ];
        }
        fclose($fh);

        return ['csv_rows' => $csvRows, 'items' => $items];
    }

    /**
     * 名簿の全員を照合用の形で持つ（約 5 万人。氏名・住所はこのメソッドの外に出さない）。
     * yukata は今付いている「浴衣きっかけ」の note（付いていなければ null）
     *
     * @return array{0: array<string, int[]>, 1: array<int, array>}
     */
    public static function loadPersons(?int $yukataLabelId = null): array
    {
        $byName = [];
        $persons = [];
        $notes = $yukataLabelId
            ? DB::table('meibo_label_person')->where('label_id', $yukataLabelId)->pluck('note', 'person_id')->all()
            : [];
        $cols = ['id', 'name', 'kana', 'zip', 'address', 'tel', 'mobile', 'source_versions'];
        foreach (DB::table('meibo_persons')->select($cols)->lazyById(2000) as $p) {
            $tels = array_values(array_filter([self::digits($p->tel), self::digits($p->mobile)], fn ($t) => $t !== ''));
            $persons[$p->id] = [
                'kana' => self::kata($p->kana),
                'zip' => self::digits($p->zip),
                'addr_nums' => self::addrNums($p->address),
                'tels' => $tels,
                'r11' => in_array(MeiboPerson::R11_SOURCE, array_map('trim', explode('/', (string) $p->source_versions)), true),
                'yukata' => array_key_exists($p->id, $notes) ? (string) $notes[$p->id] : null,
            ];
            $byName[self::nameKey($p->name)][] = (int) $p->id;
        }

        return [$byName, $persons];
    }

    /** 氏名が同じ候補の id。「?」は任意の1字として探す */
    public static function candidates(array $it, array $byName): array
    {
        if (! str_contains($it['name'], '?')) {
            return $byName[$it['name']] ?? [];
        }
        $pat = '/^' . str_replace('\\?', '.', preg_quote($it['name'], '/')) . '$/u';
        $out = [];
        foreach ($byName as $k => $ids) {
            if (preg_match($pat, (string) $k)) {
                array_push($out, ...$ids);
            }
        }

        return $out;
    }

    /** 一致した項目（電話・郵便・住所・フリガナ）。build_master.py の r11_hits と同じ */
    public static function hits(array $it, array $p): array
    {
        $h = [];
        if (array_intersect($it['tels'], $p['tels'])) {
            $h[] = '電話';
        }
        if ($it['zip'] !== '' && $it['zip'] === $p['zip']) {
            $h[] = '郵便';
        }
        if ($it['addr_nums'] && $it['addr_nums'] === $p['addr_nums']) {
            $h[] = '住所';
        }
        if ($it['kana'] !== '' && $it['kana'] === $p['kana']) {
            $h[] = 'フリガナ';
        }

        return $h;
    }

    public static function nfkc($s): string
    {
        $s = (string) $s;

        return trim((string) \Normalizer::normalize($s, \Normalizer::FORM_KC));
    }

    public static function nameKey($s): string
    {
        return preg_replace('/\s+/u', '', self::nfkc($s));
    }

    public static function digits($s): string
    {
        return preg_replace('/\D/', '', self::nfkc($s));
    }

    /** フリガナをカタカナ・空白なしにそろえる */
    public static function kata($s): string
    {
        return mb_convert_kana(self::nameKey($s), 'C', 'UTF-8');
    }

    /** 住所の数字の並び（丁目・番地・号など。表記ゆれを吸収して比べる） */
    public static function addrNums($s): array
    {
        preg_match_all('/\d+/', self::nfkc($s), $m);

        return $m[0];
    }
}
