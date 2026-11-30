<?php

namespace App\Services\Meibo;

use App\Models\Meibo\MeiboLabel;
use App\Models\Meibo\MeiboPerson;
use Illuminate\Support\Facades\DB;

/**
 * 「11年成人顧客妹」の表（xlsx か CSV）を名簿に取り込む（meibo:import-r11-imouto の中身）。
 * taskboard page-126（名簿管理機能からcsv出力機能-9）。決めごとは 2026-11-30 村上さん承認。
 *
 * 読む列（見出しの名前で探す）：宛名氏名（氏名＋読み）・氏名・フリガナ・郵便番号・都道府県・住所（＋読み）・電話・携帯。
 * 統合ID・担当・DM備考の列は読まない（統合ID は名簿の統合ID ではなく、DM備考は意味が決まっていない）。
 *
 * 1 行ずつ、名簿の人と突き合わせる（R11 の取り込み・meibo:mark-yukata と同じ物差し）：
 *  - 氏名が同じで「電話が一致」か「2 項目以上一致（電話・郵便・住所の数字の並び・フリガナ）」→ 同じ人。
 *    出所に H_R11妹 を足し（統合件数 +1）、住所・電話は新しいほうにする（数字が同じなら今の表記のまま）。フリガナは空なら入れる
 *  - 同じ人に当てはまる人が 2 人以上いれば自動で決めない（--pick で指定が無ければその行は止める）
 *  - 氏名だけ一致・氏名と 1 項目だけ一致 → 同姓同名の別人として新規（DM 備考に「同姓同名の別人として追加」）
 *  - 氏名が名簿にいない → 新規（統合ID は今の最大の M 番号の続き。既存の統合ID は動かさない）
 *  - 取り込んだ全員（同じ人として足した人も）にラベル「R11成人顧客妹」を付ける
 *
 * 読み：xlsx のセルに付いている Excel のふりがな（入力したときの読み）を、氏名ならフリガナに入れる（カタカナにそろえる）。
 * 住所のふりがなは使わない。セルの文字そのものは切らない（カタカナの名前・建物名を削らないため）。
 * フリガナの列に値があればそちらを使う。
 * 判定を全部先に済ませてから、1 つのトランザクションで書く。2 回目に流しても人は増えない（出所に H_R11妹 がある人を同じ人とみる）。
 * 画面・ログに氏名・住所は出さない（件数・行番号・統合ID だけ）。
 */
class MeiboImoutoImporter
{
    public const SOURCE = 'H_R11妹';

    public const NOTE_SAME_NAME = '同姓同名の別人として追加';

    /** 見出し → 使う名前 */
    private const HEADERS = [
        '宛名氏名' => 'addressee', '氏名' => 'name', 'フリガナ' => 'kana', '郵便番号' => 'zip',
        '都道府県' => 'pref', '住所' => 'address', '電話' => 'tel', '携帯' => 'mobile',
    ];

    /** 郵便番号の上 2 桁 → 県（都道府県の列が空のとき。build_master.py の ZIP_PREF と同じ） */
    private const ZIP_PREF = [
        '91' => '福井県', '92' => '石川県', '65' => '兵庫県', '66' => '兵庫県', '67' => '兵庫県',
        '60' => '京都府', '61' => '京都府', '62' => '京都府',
    ];

    /**
     * @param  array<int, string>  $picks  行番号 → 統合ID（M…）・名簿の id・'new'（新規として足す）
     * @return array{stat: array, stopped: array, split: array}
     */
    public function run(string $path, bool $write, array $picks = []): array
    {
        $rows = $this->readRows($path);
        $label = MeiboLabel::where('name', MeiboLabel::R11_IMOUTO)->first();

        $stat = [
            'rows' => count($rows),
            'same' => 0, 'same_already' => 0, 'same_picked' => 0,
            'new' => 0, 'new_same_name' => 0, 'new_one_item' => 0, 'new_picked' => 0,
            'stopped' => 0,
            'addr_updated' => 0, 'tel_updated' => 0, 'kana_filled' => 0, 'source_added' => 0,
            'label_new' => 0, 'label_already' => 0, 'label_after' => 0,
            'persons_before' => MeiboPerson::count(), 'persons_after' => 0,
        ];
        $stopped = [];

        // ファイルの中の同じ人（氏名・郵便・住所の数字の並びが同じ）は止める（どちらを入れるか人が決める）
        $seen = [];
        foreach ($rows as $no => $it) {
            $seen[$it['name'] . '|' . $it['zip'] . '|' . implode('-', $it['addr_nums'])][] = $no;
        }
        $dupRows = [];
        foreach ($seen as $nos) {
            if (count($nos) > 1) {
                foreach ($nos as $no) {
                    $dupRows[$no] = $nos;
                }
            }
        }

        [$byName, $persons] = MeiboYukataMarker::loadPersons();
        $sources = DB::table('meibo_persons')->whereIn('id', array_merge([], ...array_values(array_intersect_key($byName, array_flip(array_column($rows, 'name'))))))
            ->get(['id', 'master_code', 'source_versions', 'kana', 'zip', 'address', 'tel', 'mobile', 'merge_count'])->keyBy('id');
        $codeToId = $sources->mapWithKeys(fn ($p) => [$p->master_code => (int) $p->id])->all();

        $plans = [];
        foreach ($rows as $no => $it) {
            if (isset($dupRows[$no])) {
                $stopped[] = ['row' => $no, 'why' => 'ファイルの中で同じ人が 2 行以上（行 ' . implode('・', $dupRows[$no]) . '）', 'candidates' => []];

                continue;
            }
            $cands = MeiboYukataMarker::candidates($it, $byName);
            $score = [];
            $best = 0;
            foreach ($cands as $id) {
                $h = MeiboYukataMarker::hits($it, $persons[$id]);
                $best = max($best, count($h));
                if (in_array('電話', $h, true) || count($h) >= 2) {
                    $score[$id] = $h;
                }
            }

            if (array_key_exists($no, $picks)) {
                $pick = $picks[$no];
                if ($pick === 'new') {
                    $plans[$no] = ['kind' => 'new', 'it' => $it, 'note' => $cands ? self::NOTE_SAME_NAME : ''];
                    $stat['new_picked']++;

                    continue;
                }
                $id = ctype_digit($pick) ? (int) $pick : ($codeToId[$pick] ?? null);
                if (! $id || ! in_array($id, $cands, true)) {
                    throw new \RuntimeException("--pick {$no}={$pick}：その行と氏名が同じ名簿の人ではありません");
                }
                $plans[$no] = ['kind' => 'same', 'it' => $it, 'id' => $id];
                $stat['same_picked']++;

                continue;
            }

            if ($score) {
                // 2 回目以降：もう H_R11妹 を足した人がちょうど 1 人いればその人
                $done = array_values(array_filter(array_keys($score), fn ($id) => self::hasSource($sources[$id]->source_versions ?? '')));
                if (count($done) === 1) {
                    $plans[$no] = ['kind' => 'same', 'it' => $it, 'id' => $done[0]];

                    continue;
                }
                if (count($score) > 1) {
                    $stopped[] = [
                        'row' => $no,
                        'why' => '同じ人に当てはまる人が ' . count($score) . ' 人いる（--pick ' . $no . '=統合ID か ' . $no . '=new で決める）',
                        'candidates' => array_map(fn ($id, $h) => ['code' => $sources[$id]->master_code, 'hits' => $h], array_keys($score), $score),
                    ];

                    continue;
                }
                $plans[$no] = ['kind' => 'same', 'it' => $it, 'id' => array_key_first($score)];

                continue;
            }
            $note = '';
            if ($cands) {
                $note = self::NOTE_SAME_NAME;
                $best === 1 ? $stat['new_one_item']++ : $stat['new_same_name']++;
            }
            $plans[$no] = ['kind' => 'new', 'it' => $it, 'note' => $note];
        }
        $stat['stopped'] = count($stopped);

        // 同じ人の 2 行が同じ名簿の人に当たったら止める（どちらの住所・電話にするか人が決める）
        $byTarget = [];
        foreach ($plans as $no => $p) {
            if ($p['kind'] === 'same') {
                $byTarget[$p['id']][] = $no;
            }
        }
        foreach ($byTarget as $id => $nos) {
            if (count($nos) > 1) {
                foreach ($nos as $no) {
                    unset($plans[$no]);
                    $stopped[] = ['row' => $no, 'why' => '同じ名簿の人に 2 行以上当たった（行 ' . implode('・', $nos) . '）', 'candidates' => [['code' => $sources[$id]->master_code, 'hits' => []]]];
                }
            }
        }
        $stat['stopped'] = count($stopped);
        usort($stopped, fn ($a, $b) => $a['row'] <=> $b['row']);

        // 書く中身を決める
        $nextCode = $this->nextCodeNumber();
        $updates = [];
        $inserts = [];
        foreach ($plans as $no => $p) {
            $it = $p['it'];
            if ($p['kind'] === 'same') {
                $cur = $sources[$p['id']];
                $stat['same']++;
                $set = [];
                if ($it['address'] !== '' && (MeiboYukataMarker::addrNums($cur->address) !== $it['addr_nums'] || MeiboYukataMarker::digits($cur->zip) !== $it['zip'])) {
                    $set['address'] = $it['address'];
                    $set['zip'] = $it['zip_raw'] !== '' ? $it['zip_raw'] : $cur->zip;
                    if ($it['pref'] !== '') {
                        $set['pref'] = $it['pref'];
                    }
                    $stat['addr_updated']++;
                }
                $telChanged = false;
                foreach (['tel', 'mobile'] as $col) {
                    if ($it[$col] !== '' && MeiboYukataMarker::digits($it[$col]) !== MeiboYukataMarker::digits($cur->{$col})) {
                        $set[$col] = $it[$col];
                        $telChanged = true;
                    }
                }
                $stat['tel_updated'] += (int) $telChanged;
                if (($cur->kana ?? '') === '' && $it['kana_raw'] !== '') {
                    $set['kana'] = $it['kana_raw'];
                    $stat['kana_filled']++;
                }
                if (self::hasSource($cur->source_versions)) {
                    $stat['same_already']++;
                } else {
                    $set['source_versions'] = self::addSource($cur->source_versions);
                    $set['merge_count'] = (int) $cur->merge_count + 1;
                    $stat['source_added']++;
                }
                $updates[$p['id']] = $set;

                continue;
            }
            $stat['new']++;
            $inserts[$no] = [
                'master_code' => sprintf('M%06d', $nextCode++),
                'pref' => $it['pref'] !== '' ? $it['pref'] : (self::ZIP_PREF[substr($it['zip'], 0, 2)] ?? null),
                'seijin_year' => null,
                'name' => $it['name_raw'],
                'kana' => $it['kana_raw'] !== '' ? $it['kana_raw'] : null,
                'zip' => $it['zip_raw'] !== '' ? $it['zip_raw'] : null,
                'address' => $it['address'] !== '' ? $it['address'] : null,
                'tel' => $it['tel'] !== '' ? $it['tel'] : null,
                'mobile' => $it['mobile'] !== '' ? $it['mobile'] : null,
                'source_versions' => self::SOURCE,
                'merge_count' => 1,
                'dm_status' => '送付可',
                'dm_note' => $p['note'],
            ];
        }

        $labelIds = array_map(fn ($p) => $p['id'], array_filter($plans, fn ($p) => $p['kind'] === 'same'));
        $already = $label && $labelIds
            ? DB::table('meibo_label_person')->where('label_id', $label->id)->whereIn('person_id', $labelIds)->count()
            : 0;
        $stat['label_already'] = $already;
        $stat['label_new'] = count($labelIds) - $already + count($inserts);
        $labelBefore = $label ? DB::table('meibo_label_person')->where('label_id', $label->id)->count() : 0;

        if ($write && ($updates || $inserts)) {
            DB::transaction(function () use ($updates, $inserts, $labelIds, &$label) {
                $now = now();
                foreach ($updates as $id => $set) {
                    if ($set) {
                        DB::table('meibo_persons')->where('id', $id)->update($set + ['updated_at' => $now]);
                    }
                }
                $newIds = [];
                foreach ($inserts as $row) {
                    $newIds[] = DB::table('meibo_persons')->insertGetId($row + ['created_at' => $now, 'updated_at' => $now]);
                }
                $label ??= MeiboLabel::findOrCreateByName(MeiboLabel::R11_IMOUTO, 'purple');
                DB::table('meibo_label_person')->insertOrIgnore(array_map(
                    fn ($id) => ['label_id' => $label->id, 'person_id' => $id, 'note' => '', 'created_at' => $now],
                    array_values(array_merge($labelIds, $newIds)),
                ));
            });
        }

        $stat['persons_after'] = $write ? MeiboPerson::count() : $stat['persons_before'] + count($inserts);
        $stat['label_after'] = $write && $label
            ? DB::table('meibo_label_person')->where('label_id', $label->id)->count()
            : $labelBefore + $stat['label_new'];

        $split = array_map(fn ($it) => $it['split'], $rows);

        return ['stat' => $stat, 'stopped' => $stopped, 'split' => $split];
    }

    public static function hasSource(?string $sources): bool
    {
        return in_array(self::SOURCE, array_map('trim', explode('/', (string) $sources)), true);
    }

    private static function addSource(?string $sources): string
    {
        $list = array_values(array_filter(array_map('trim', explode('/', (string) $sources)), fn ($s) => $s !== ''));
        $list[] = self::SOURCE;

        return implode('/', array_unique($list));
    }

    /** 新しい統合ID の番号（いまある M…（数字 6 桁）の最大の次） */
    private function nextCodeNumber(): int
    {
        $max = DB::table('meibo_persons')->where('master_code', 'regexp', '^M[0-9]{6}$')->max('master_code');

        return ($max ? (int) substr($max, 1) : 0) + 1;
    }

    /** 氏名を「姓 名」（半角スペース 1 つ）にそろえる */
    public static function tidyName(string $s): string
    {
        return trim(preg_replace('/[\s　]+/u', ' ', MeiboYukataMarker::nfkc($s)));
    }

    /**
     * 表を読み、行番号（Excel の行番号。CSV は見出しを 1 行目とした行番号）→ 照合用の形にする
     *
     * @return array<int, array>
     */
    private function readRows(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new \RuntimeException("ファイルを読めません：{$path}");
        }
        $phonetic = [];
        $table = str_ends_with(strtolower($path), '.xlsx') ? SimpleXlsxReader::read($path, $phonetic) : self::readCsv($path);
        if (! $table) {
            throw new \RuntimeException('表が空です');
        }
        $headerNo = array_key_first($table);
        $cols = [];
        foreach ($table[$headerNo] as $i => $h) {
            $key = self::HEADERS[MeiboYukataMarker::nameKey($h)] ?? null;
            if ($key && ! isset($cols[$key])) {
                $cols[$key] = $i;
            }
        }
        foreach (['addressee', 'address', 'zip'] as $need) {
            if (! isset($cols[$need]) && ! ($need === 'addressee' && isset($cols['name']))) {
                throw new \RuntimeException('見出しに「' . array_search($need, self::HEADERS, true) . '」がありません');
            }
        }

        $out = [];
        foreach ($table as $no => $row) {
            if ($no === $headerNo) {
                continue;
            }
            $get = fn ($k) => isset($cols[$k]) ? trim((string) ($row[$cols[$k]] ?? '')) : '';
            $addressee = $get('addressee');
            $nameCol = $get('name');
            if ($addressee === '' && $nameCol === '') {
                continue;
            }
            // 氏名：氏名の列があればそれ、無ければ宛名氏名。読みはフリガナの列 → その列のセルの Excel のふりがな
            $nameKey = $nameCol !== '' ? 'name' : 'addressee';
            $nameRaw = $nameCol !== '' ? $nameCol : $addressee;
            $kanaRaw = $get('kana') !== '' ? $get('kana') : (string) ($phonetic[$no][$cols[$nameKey]] ?? '');
            // Excel のふりがなが一部の字にしか無い（漢字が残る）ときはフリガナにしない（一覧で分かるようにする）
            $kanaMissing = false;
            $kanaSeen = $kanaRaw;
            if ($kanaRaw !== '' && ! preg_match('/^[ァ-ヺー]+$/u', preg_replace('/[\s　]+/u', '', MeiboYukataMarker::kata($kanaRaw)))) {
                $kanaMissing = true;
                $kanaRaw = '';
            }
            $addr = MeiboYukataMarker::nfkc($get('address'));
            $addrReading = isset($cols['address']) ? (string) ($phonetic[$no][$cols['address']] ?? '') : '';

            // 電話：携帯（070・080・090 の 11 桁）は携帯へ、ほかは電話へ
            $tel = '';
            $mobile = MeiboYukataMarker::nfkc($get('mobile'));
            foreach (preg_split('/[\s　,、\/]+/u', MeiboYukataMarker::nfkc($get('tel'))) as $t) {
                if ($t === '') {
                    continue;
                }
                if (preg_match('/^0[789]0\d{8}$/', MeiboYukataMarker::digits($t)) && $mobile === '') {
                    $mobile = $t;
                } elseif ($tel === '') {
                    $tel = $t;
                }
            }
            $zipRaw = MeiboYukataMarker::nfkc($get('zip'));
            $tels = array_values(array_unique(array_filter([MeiboYukataMarker::digits($tel), MeiboYukataMarker::digits($mobile)], fn ($t) => strlen($t) >= 9)));

            $out[$no] = [
                'name' => MeiboYukataMarker::nameKey($nameRaw),
                'name_raw' => self::tidyName($nameRaw),
                'kana' => MeiboYukataMarker::kata($kanaRaw),
                'kana_raw' => MeiboYukataMarker::kata($kanaRaw),
                'zip' => MeiboYukataMarker::digits($zipRaw),
                'zip_raw' => $zipRaw,
                'pref' => MeiboYukataMarker::nfkc($get('pref')),
                'address' => $addr,
                'addr_nums' => MeiboYukataMarker::addrNums($addr),
                'tel' => $tel,
                'mobile' => $mobile,
                'tels' => $tels,
                'split' => [
                    'row' => $no,
                    'before' => $nameRaw . ($kanaSeen !== '' && $get('kana') === '' ? "（ふりがな {$kanaSeen}）" : ''),
                    'kana_missing' => $kanaMissing,
                    'name' => self::tidyName($nameRaw),
                    'kana' => MeiboYukataMarker::kata($kanaRaw),
                    'address' => $addr,
                    'address_reading' => $addrReading,
                ],
            ];
        }

        return $out;
    }

    /** CSV（UTF-8・BOM 付き・CP932）を行番号つきの表にする */
    private static function readCsv(string $path): array
    {
        $raw = file_get_contents($path);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        } elseif (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'CP932');
        }
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, $raw);
        rewind($fh);
        $out = [];
        $no = 0;
        while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $no++;
            if ($row === [null]) {
                continue;
            }
            $out[$no] = $row;
        }
        fclose($fh);

        return $out;
    }
}
