<?php

namespace App\Services\Meibo;

use App\Models\Meibo\MeiboDmLog;
use App\Models\Meibo\MeiboPerson;
use Illuminate\Support\Facades\DB;

/**
 * R11成人名簿で DM が届かなかった人を「未達」に、受け取りを拒否した人を「停止」にする（meibo:mark-r11-mitatsu の中身）。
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
 * 4列目の値の扱い（2026-12-06 村上さん決定）：
 *  - 「!」だけ → 未達にする。今「送付可」の人だけ（「未達」「停止」は変えない）。DM 備考が空なら NOTE を入れる
 *  - 「!」で始まり「受取拒否」を含む（例「!R8.07受取拒否」）→ 停止にする。今「送付可」か「未達」の人だけ（「停止」は変えない）。
 *    DM 備考には「R11成人名簿で受取拒否（印の文字そのまま）」を、空なら入れ、あれば末尾に「／」区切りで足す（同じ文があれば足さない）
 *  - 「!」で始まるそれ以外 → 書き換えず、別に報告する（扱いが決まっていないため）
 *  - 「!」で始まらない値 → 書き換えず、件数だけ数える
 *  - 同じ人に未達の行と受取拒否の行の両方が当たったら、停止にする（強いほう）
 *
 * 書き換えは $write のときだけ。画面で変えたときと同じく変更履歴（meibo_dm_logs）を 1 人 1 行残す（誰が変えたかは空）。
 * 何度流しても同じ結果。画面・ログに氏名・住所・電話は出さない（件数・CSV の行番号・統合ID だけ）。
 */
class MeiboR11MitatsuMarker
{
    public const STATUS = '未達';

    public const STOP_STATUS = '停止';

    /** 未達にする人の DM 備考が空のときに入れる文 */
    public const NOTE = 'R11成人名簿で未達（!）';

    /** 受取拒否の印に含まれる文字 */
    public const REFUSE_WORD = '受取拒否';

    /** DM 備考の列の長さ */
    private const NOTE_MAX = 255;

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

    /** 受取拒否の人の DM 備考に入れる文（印の文字はそのまま） */
    public static function refuseNote(string $mark): string
    {
        return 'R11成人名簿で受取拒否（' . $mark . '）';
    }

    /** 受取拒否の文を今の備考に足した結果（空なら文だけ・同じ文があればそのまま・あれば「／」で足す） */
    public static function appendNote(string $current, string $add): string
    {
        if ($current === '') {
            return $add;
        }
        if (str_contains($current, $add)) {
            return $current;
        }

        return $current . '／' . $add;
    }

    /**
     * @return array{stat: array, unmatched: array, ambiguous: array, special: array, refuse: array}
     *   一覧は行ごと（row＝CSV の行番号（見出しが 1 行目）・no＝No. 列・統合ID など。氏名などは入れない）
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
            'target_rows' => count($csv['targets']),
            'refuse_rows' => count($csv['refuse']),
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
            'refuse_matched' => 0,
            'refuse_persons' => 0,
            'to_stop' => 0,
            'already_stopped' => 0,
            'stopped' => 0,
            'note_too_long' => 0,
        ];

        $unmatched = [];
        $ambiguous = [];
        $refuseList = [];
        // 人ごとにすること（mitatsu か stop。stop が勝つ）
        $plan = [];
        $refuseMark = [];
        foreach ([...$csv['targets'], ...$csv['refuse']] as $it) {
            $isRefuse = $it['kind'] === 'refuse';
            $m = $this->match($it, $byName, $persons);
            if ($m['why'] !== null) {
                if ($m['why'] === 'ambiguous') {
                    $stat['ambiguous']++;
                    $ambiguous[] = ['row' => $it['row'], 'no' => $it['no'], 'codes' => $m['codes'], 'refuse' => $isRefuse];
                } else {
                    $stat['unmatched'][$m['why']]++;
                    $unmatched[] = ['row' => $it['row'], 'no' => $it['no'], 'why' => $m['why'], 'refuse' => $isRefuse];
                }

                continue;
            }
            $stat['matched']++;
            if ($m['narrowed']) {
                $stat['narrowed_by_hits']++;
            }
            $id = $m['id'];
            if ($isRefuse) {
                $stat['refuse_matched']++;
                $refuseList[] = ['row' => $it['row'], 'no' => $it['no'], 'value' => $it['mark_raw'], 'id' => $id, 'code' => $persons[$id]['code'], 'status' => $persons[$id]['status']];
                $refuseMark[$id][] = $it['mark_raw'];
            }
            if (isset($plan[$id])) {
                $stat['same_person_rows']++;
            }
            $plan[$id] = ($isRefuse || ($plan[$id] ?? null) === 'stop') ? 'stop' : 'mitatsu';
        }

        $toMitatsu = [];
        $toStop = [];
        foreach ($plan as $id => $action) {
            $p = $persons[$id];
            $stat['by_status'][$p['status']] = ($stat['by_status'][$p['status']] ?? 0) + 1;
            if ($action === 'stop') {
                $stat['refuse_persons']++;
                if ($p['status'] === self::STOP_STATUS) {
                    $stat['already_stopped']++;
                } else {
                    $note = $p['note'];
                    foreach (array_unique($refuseMark[$id]) as $mark) {
                        $note = self::appendNote($note, self::refuseNote($mark));
                    }
                    if (mb_strlen($note) > self::NOTE_MAX) {
                        // 備考に入りきらないときは備考を変えずに停止だけにする
                        $stat['note_too_long']++;
                        $note = $p['note'];
                    }
                    $toStop[$id] = $note;
                }

                continue;
            }
            if ($p['status'] === self::STATUS) {
                $stat['already']++;
            } elseif ($p['status'] === '送付可') {
                $toMitatsu[] = $id;
                if ($p['note'] === '') {
                    $stat['note_filled']++;
                }
            } else {
                $stat['kept_stopped']++;
            }
        }
        $stat['persons'] = count($plan);
        $stat['to_change'] = count($toMitatsu);
        $stat['to_stop'] = count($toStop);

        foreach ($refuseList as &$x) {
            $x['action'] = isset($toStop[$x['id']]) ? '停止にする' : 'そのまま（すでに停止）';
            unset($x['id']);
        }
        unset($x);

        // 「!」に文字が続く行（受取拒否以外）は書き換えず、当たった人と今の状態だけ出す
        $special = [];
        foreach ($csv['special'] as $it) {
            $m = $this->match($it, $byName, $persons);
            $special[] = [
                'row' => $it['row'], 'no' => $it['no'], 'value' => $it['mark_raw'],
                'code' => $m['why'] === null ? $persons[$m['id']]['code'] : null,
                'status' => $m['why'] === null ? $persons[$m['id']]['status'] : null,
                'why' => $m['why'] === 'ambiguous' ? '2 人以上に当たる（' . implode('・', $m['codes']) . '）' : $m['why'],
            ];
        }

        if ($write && ($toMitatsu || $toStop)) {
            [$stat['changed'], $stat['stopped']] = $this->apply($toMitatsu, $toStop);
        }

        return ['stat' => $stat, 'unmatched' => $unmatched, 'ambiguous' => $ambiguous, 'special' => $special, 'refuse' => $refuseList];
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

    /**
     * 書き換える（1 つのトランザクション。書く直前に今の状態を確かめ直す）
     *
     * @param  int[]  $toMitatsu  送付可 → 未達にする人
     * @param  array<int, string>  $toStop  停止にする人 → 書いた後の備考
     * @return array{0:int, 1:int} 未達にした人数・停止にした人数
     */
    private function apply(array $toMitatsu, array $toStop): array
    {
        return DB::transaction(function () use ($toMitatsu, $toStop) {
            $now = now();
            $logs = [];
            $changed = 0;
            $stopped = 0;
            $write = function (MeiboPerson $p, string $status, string $note) use (&$logs, $now) {
                MeiboPerson::whereKey($p->id)->update(['dm_status' => $status, 'dm_note' => $note, 'updated_at' => $now]);
                $logs[] = [
                    'person_id' => $p->id,
                    'old_status' => $p->dm_status,
                    'new_status' => $status,
                    'old_note' => (string) $p->dm_note,
                    'note' => $note,
                    'changed_by_user_id' => null,
                    'changed_at' => $now,
                ];
            };
            foreach (array_chunk(array_keys($toStop), 500) as $part) {
                foreach (MeiboPerson::whereKey($part)->lockForUpdate()->get(['id', 'dm_status', 'dm_note']) as $p) {
                    if ($p->dm_status === self::STOP_STATUS) {
                        continue;
                    }
                    $write($p, self::STOP_STATUS, $toStop[$p->id]);
                    $stopped++;
                }
            }
            foreach (array_chunk($toMitatsu, 500) as $part) {
                foreach (MeiboPerson::whereKey($part)->lockForUpdate()->get(['id', 'dm_status', 'dm_note']) as $p) {
                    if ($p->dm_status !== '送付可') {
                        continue;
                    }
                    $write($p, self::STATUS, (string) $p->dm_note === '' ? self::NOTE : (string) $p->dm_note);
                    $changed++;
                }
            }
            foreach (array_chunk($logs, 500) as $part) {
                MeiboDmLog::insert($part);
            }

            return [$changed, $stopped];
        });
    }

    /**
     * CSV を読み、4列目の値で分ける（Shift-JIS。UTF-8 でも読める）
     *
     * @return array{csv_rows:int, targets:array, refuse:array, special:array, other_values:array<string,int>}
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
        $out = ['csv_rows' => 0, 'targets' => [], 'refuse' => [], 'special' => [], 'other_values' => []];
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
            $kind = $mark === '!' ? 'targets' : (str_contains($mark, self::REFUSE_WORD) ? 'refuse' : 'special');
            $out[$kind][] = [
                'kind' => $kind === 'targets' ? 'mitatsu' : $kind,
                'row' => $rowNo,
                'no' => MeiboYukataMarker::nfkc($row[self::COL_NO]),
                // 備考に入れる印の文字は CSV のまま（前後の空白だけ除く）
                'mark_raw' => trim((string) $row[self::COL_MARK]),
                'name' => $name,
                'kana' => MeiboYukataMarker::kata($row[self::COL_KANA]),
                'zip' => MeiboYukataMarker::digits($zip),
                // 照合には化けた値も含む元の住所の数字の並びを使う（build_master.py の r11_hits と同じ）
                'addr_nums' => MeiboYukataMarker::addrNums(MeiboYukataMarker::nfkc($row[self::COL_ADDR1]) . MeiboYukataMarker::nfkc($row[self::COL_ADDR2])),
                'tels' => array_keys($tels),
            ];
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
