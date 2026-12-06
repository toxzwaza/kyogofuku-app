<?php

namespace App\Services\Meibo;

use App\Models\Meibo\MeiboDmLog;
use App\Models\Meibo\MeiboPerson;
use Illuminate\Support\Facades\DB;

/**
 * R11成人名簿で DM が届かなかった人を「未達」にする（meibo:mark-r11-mitatsu の中身）。
 *
 * R11成人名簿.csv（Shift-JIS）の4列目（見出しは空欄。氏名の右・〒の左）に、お店が DM 未達の人へ「!」を付けている。
 * この列は統合（名簿管理システム scripts/build_master.py の read_r11）で読んでいないので、名簿の人と突き合わせ直す。
 * CSV の行と統合ID の対応は名簿に残っていない（出所に G_R11 が付くだけ）。
 *
 * 突き合わせ（meibo:mark-yukata・build_master.py の r11_hits と同じ物差し）：
 *  - 候補は出所に G_R11 を含む人だけ（R11 の行は取り込みで必ず G_R11 の人になっているため）
 *  - 氏名（NFKC・空白を除く）が同じ人を候補にする。氏名に「?」（Shift-JIS で表せなかった字）があれば任意の1字として探す
 *  - 候補と 電話・郵便・住所（番地の数字の並び）・フリガナ を比べ、「電話が一致」か「2項目以上一致」なら同じ人
 *  - 同じ人が2人以上なら、一番強く一致した人（電話の一致 → 一致した項目の数）。それでも並べば決めない
 *
 * 値の扱い：
 *  - 「!」だけの行 → 未達にする対象
 *  - 「!」で始まり後ろに文字がある行（例「!R8.07受取拒否」）→ 書き換えず、別に報告する（扱いが決まっていないため）
 *  - それ以外の値 → 書き換えず、件数だけ数える
 *
 * 書き換え（$write のときだけ）：今の DM 状態が「送付可」の人だけを「未達」にする。
 *  - 「未達」の人はそのまま（何度流しても同じ結果）。「停止」の人は止めている理由を消さないよう変えない
 *  - DM 備考が空なら NOTE を入れる（あれば今の備考のまま）
 *  - 画面で変えたときと同じく、変更履歴（meibo_dm_logs）を 1 人 1 行残す。誰が変えたかは空（コマンドのため）
 * 画面・ログに氏名・住所・電話は出さない（件数・CSV の行番号・統合ID だけ）。
 */
class MeiboR11MitatsuMarker
{
    public const STATUS = '未達';

    /** DM 備考が空のときに入れる文 */
    public const NOTE = 'R11成人名簿で未達（!）';

    /** R11成人名簿.csv の列（0 始まり）。見出し：No., ﾌﾘｶﾞﾅ, 氏名, (空欄＝未達の印), 〒, 住所１, 住所２, TEL., TEL3., … */
    private const COL_NO = 0;

    private const COL_KANA = 1;

    private const COL_NAME = 2;

    private const COL_MARK = 3;

    private const COL_ZIP = 4;

    private const COL_ADDR1 = 5;

    private const COL_ADDR2 = 6;

    private const COL_TEL = 7;

    private const COL_TEL3 = 8;

    public const WHY_NO_NAME = '氏名が R11 の人にいない';

    public const WHY_WEAK = '氏名は合うが一致が1項目以下';

    /**
     * @return array{stat: array, unmatched: array, ambiguous: array, special: array}
     *   unmatched・ambiguous・special は行ごと（row＝CSV の行番号（見出しが 1 行目）・no＝No. 列・統合ID など。氏名などは入れない）
     */
    public function run(string $path, bool $write): array
    {
        $csv = $this->readRows($path);
        $persons = $this->loadR11Persons();
        $byName = [];
        foreach ($persons as $id => $p) {
            $byName[$p['name']][] = $id;
        }

        $stat = [
            'csv_rows' => $csv['csv_rows'],
            'target_rows' => 0,
            'special_rows' => count($csv['special']),
            'other_values' => $csv['other_values'],
            'matched' => 0,
            'narrowed_by_hits' => 0,
            'unmatched' => [self::WHY_NO_NAME => 0, self::WHY_WEAK => 0],
            'ambiguous' => 0,
            'same_person_rows' => 0,
            'persons' => 0,
            'by_status' => array_fill_keys(MeiboPerson::STATUSES, 0),
            'to_change' => 0,
            'already' => 0,
            'kept_stopped' => 0,
            'note_filled' => 0,
            'changed' => 0,
        ];

        $unmatched = [];
        $ambiguous = [];
        $plan = [];
        foreach ($csv['targets'] as $it) {
            $stat['target_rows']++;
            $m = $this->match($it, $byName, $persons);
            if ($m['why'] !== null) {
                if ($m['why'] === 'ambiguous') {
                    $stat['ambiguous']++;
                    $ambiguous[] = ['row' => $it['row'], 'no' => $it['no'], 'codes' => $m['codes']];
                } else {
                    $stat['unmatched'][$m['why']]++;
                    $unmatched[] = ['row' => $it['row'], 'no' => $it['no'], 'why' => $m['why']];
                }

                continue;
            }
            $stat['matched']++;
            if ($m['narrowed']) {
                $stat['narrowed_by_hits']++;
            }
            if (isset($plan[$m['id']])) {
                $stat['same_person_rows']++;

                continue;
            }
            $plan[$m['id']] = true;
        }

        $toChange = [];
        foreach (array_keys($plan) as $id) {
            $status = $persons[$id]['status'];
            $stat['by_status'][$status] = ($stat['by_status'][$status] ?? 0) + 1;
            if ($status === self::STATUS) {
                $stat['already']++;
            } elseif ($status === '送付可') {
                $toChange[] = $id;
                if ($persons[$id]['note'] === '') {
                    $stat['note_filled']++;
                }
            } else {
                $stat['kept_stopped']++;
            }
        }
        $stat['persons'] = count($plan);
        $stat['to_change'] = count($toChange);

        // 「!」に文字が続く行（受取拒否など）は書き換えず、当たった人と今の状態だけ出す
        $special = [];
        foreach ($csv['special'] as $it) {
            $m = $this->match($it, $byName, $persons);
            $special[] = [
                'row' => $it['row'], 'no' => $it['no'], 'value' => $it['mark'],
                'code' => $m['why'] === null ? $persons[$m['id']]['code'] : null,
                'status' => $m['why'] === null ? $persons[$m['id']]['status'] : null,
                'why' => $m['why'] === 'ambiguous' ? '2 人以上に当たる（' . implode('・', $m['codes']) . '）' : $m['why'],
            ];
        }

        if ($write && $toChange) {
            $stat['changed'] = $this->apply($toChange);
        }

        return ['stat' => $stat, 'unmatched' => $unmatched, 'ambiguous' => $ambiguous, 'special' => $special];
    }

    /**
     * 1 行を R11 の人と突き合わせる
     *
     * @return array{why: ?string, id?: int, narrowed?: bool, codes?: string[]}
     */
    private function match(array $it, array $byName, array $persons): array
    {
        $cands = MeiboYukataMarker::candidates($it, $byName);
        if (! $cands) {
            return ['why' => self::WHY_NO_NAME];
        }
        $score = [];
        foreach ($cands as $id) {
            $h = MeiboYukataMarker::hits($it, $persons[$id]);
            if (in_array('電話', $h, true) || count($h) >= 2) {
                $score[$id] = [(int) in_array('電話', $h, true), count($h)];
            }
        }
        if (! $score) {
            return ['why' => self::WHY_WEAK];
        }
        $best = max($score);
        $same = array_keys(array_filter($score, fn ($k) => $k === $best));
        if (count($same) > 1) {
            $codes = array_map(fn ($id) => $persons[$id]['code'], $same);
            sort($codes);

            return ['why' => 'ambiguous', 'codes' => $codes];
        }

        return ['why' => null, 'id' => (int) $same[0], 'narrowed' => count($score) > 1];
    }

    /** 送付可の人を未達にし、変更履歴を残す（1 つのトランザクション。書く直前に今の状態を確かめ直す） */
    private function apply(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            $changed = 0;
            $now = now();
            foreach (array_chunk($ids, 500) as $part) {
                $logs = [];
                foreach (MeiboPerson::whereKey($part)->lockForUpdate()->get(['id', 'dm_status', 'dm_note']) as $p) {
                    if ($p->dm_status !== '送付可') {
                        continue;
                    }
                    $oldNote = (string) $p->dm_note;
                    $newNote = $oldNote === '' ? self::NOTE : $oldNote;
                    MeiboPerson::whereKey($p->id)->update(['dm_status' => self::STATUS, 'dm_note' => $newNote, 'updated_at' => $now]);
                    $logs[] = [
                        'person_id' => $p->id,
                        'old_status' => '送付可',
                        'new_status' => self::STATUS,
                        'old_note' => $oldNote,
                        'note' => $newNote,
                        'changed_by_user_id' => null,
                        'changed_at' => $now,
                    ];
                    $changed++;
                }
                if ($logs) {
                    MeiboDmLog::insert($logs);
                }
            }

            return $changed;
        });
    }

    /**
     * CSV を読み、4列目の値で分ける（Shift-JIS。UTF-8 でも読める）
     *
     * @return array{csv_rows:int, targets:array, special:array, other_values:array<string,int>}
     */
    private function readRows(string $path): array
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
        if (! $header
            || ! str_contains((string) ($header[self::COL_NAME] ?? ''), '氏名')
            || ! str_contains((string) ($header[self::COL_ZIP] ?? ''), '〒')
            || MeiboYukataMarker::nfkc($header[self::COL_MARK] ?? '') !== '') {
            fclose($fh);
            throw new \RuntimeException('列の並びが R11成人名簿.csv と違います（3列目が氏名・4列目の見出しが空欄・5列目が〒）');
        }
        $out = ['csv_rows' => 0, 'targets' => [], 'special' => [], 'other_values' => []];
        $rowNo = 1;
        while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $rowNo++;
            if ($row === [null]) {
                continue;
            }
            $row = array_pad($row, 13, '');
            $name = MeiboYukataMarker::nameKey($row[self::COL_NAME]);
            if ($name === '') {
                continue;
            }
            // 見出しの2行目（〒欄に数字がない説明行）は除く（build_master.py の read_r11 と同じ）
            $zip = MeiboYukataMarker::nfkc($row[self::COL_ZIP]);
            if ($zip !== '' && ! preg_match('/\d/', $zip)) {
                continue;
            }
            $out['csv_rows']++;
            $mark = preg_replace('/\s+/u', '', MeiboYukataMarker::nfkc($row[self::COL_MARK]));
            if ($mark === '') {
                continue;
            }
            if (! str_starts_with($mark, '!')) {
                $out['other_values'][$mark] = ($out['other_values'][$mark] ?? 0) + 1;

                continue;
            }
            $tels = [];
            foreach ([self::COL_TEL, self::COL_TEL3] as $c) {
                $d = MeiboYukataMarker::digits($row[$c]);
                if (strlen($d) >= 9) {
                    $tels[$d] = true;
                }
            }
            $it = [
                'row' => $rowNo,
                'no' => MeiboYukataMarker::nfkc($row[self::COL_NO]),
                'mark' => $mark,
                'name' => $name,
                'kana' => MeiboYukataMarker::kata($row[self::COL_KANA]),
                'zip' => MeiboYukataMarker::digits($zip),
                // 照合には化けた値も含む元の住所の数字の並びを使う（build_master.py の r11_hits と同じ）
                'addr_nums' => MeiboYukataMarker::addrNums(MeiboYukataMarker::nfkc($row[self::COL_ADDR1]) . MeiboYukataMarker::nfkc($row[self::COL_ADDR2])),
                'tels' => array_keys($tels),
            ];
            if ($mark === '!') {
                $out['targets'][] = $it;
            } else {
                $out['special'][] = $it;
            }
        }
        fclose($fh);

        return $out;
    }

    /**
     * 出所に G_R11 を含む人を照合用の形で持つ（氏名・住所はこのクラスの外に出さない）
     *
     * @return array<int, array>
     */
    private function loadR11Persons(): array
    {
        $persons = [];
        $cols = ['id', 'master_code', 'name', 'kana', 'zip', 'address', 'tel', 'mobile', 'dm_status', 'dm_note'];
        foreach (MeiboPerson::query()->fromR11()->select($cols)->toBase()->lazyById(2000) as $p) {
            $persons[(int) $p->id] = [
                'code' => (string) $p->master_code,
                'name' => MeiboYukataMarker::nameKey($p->name),
                'kana' => MeiboYukataMarker::kata($p->kana),
                'zip' => MeiboYukataMarker::digits($p->zip),
                'addr_nums' => MeiboYukataMarker::addrNums($p->address),
                'tels' => array_values(array_filter([MeiboYukataMarker::digits($p->tel), MeiboYukataMarker::digits($p->mobile)], fn ($t) => $t !== '')),
                'status' => (string) $p->dm_status,
                'note' => (string) $p->dm_note,
            ];
        }

        return $persons;
    }
}
