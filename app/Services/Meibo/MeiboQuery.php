<?php

namespace App\Services\Meibo;

use App\Models\Meibo\MeiboPerson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 名簿の読み取り（一覧・検索・全選択・詳細・集計・地図）。
 * 返す形は画面のダミー（resources/js/services/meibo/dummyAdapter.js）と同じにそろえる。
 */
class MeiboQuery
{
    /** 一覧で返す項目（画面が使う 15 項目だけ。生年月日・性別・保護者フリガナは返さない）。ほかにラベル（labels）を付けて返す */
    public const LIST_COLUMNS = [
        'id', 'master_code', 'pref', 'seijin_year', 'name', 'kana', 'zip', 'address', 'tel', 'mobile',
        'guardian_name', 'dm_status', 'dm_note', 'source_versions', 'merge_count',
    ];

    /** 出所の絞り込みで「出所なし」を表す値 */
    public const SOURCE_NONE = 'none';

    /**
     * 出所の絞り込みで受け付ける値：出所コード（MeiboPerson::SOURCE_NAMES）・none（出所なし）・
     * r11（＝G_R11。ダッシュボードの「R11成人名簿」の数字から来る）・other（R11 以外。地図の絞り込みで使う）
     *
     * @return string[]
     */
    public static function sourceFilterValues(): array
    {
        return [...array_keys(MeiboPerson::SOURCE_NAMES), self::SOURCE_NONE, 'r11', 'other'];
    }

    /** キーワードで探す列 */
    private const KEYWORD_COLUMNS = ['name', 'kana', 'guardian_name', 'address', 'zip', 'tel', 'mobile'];

    /**
     * 絞り込み：pref・seijin_year・status・source（出所コード 1 つ／none＝出所なし／r11・other＝前からのリンク用）・labels（ラベルの id の配列。どれかが付いている人）・
     * q（キーワード。全角・半角スペースの違いは無視）
     */
    public function filtered(array $f): Builder
    {
        $q = MeiboPerson::query();
        if (! empty($f['pref'])) {
            $q->where('meibo_persons.pref', $f['pref']);
        }
        if (! empty($f['seijin_year'])) {
            $q->where('meibo_persons.seijin_year', (int) $f['seijin_year']);
        }
        if (! empty($f['status'])) {
            $q->where('meibo_persons.dm_status', $f['status']);
        }
        $source = (string) ($f['source'] ?? '');
        if ($source === self::SOURCE_NONE) {
            $q->withoutSource();
        } elseif ($source === 'r11') {
            $q->fromR11();
        } elseif ($source === 'other') {
            $q->notFromR11();
        } elseif (isset(MeiboPerson::SOURCE_NAMES[$source])) {
            $q->fromSource($source);
        }
        if (! empty($f['labels'])) {
            $q->withAnyLabel($f['labels']);
        }
        $kw = self::normalizeKeyword($f['q'] ?? '');
        if ($kw !== '') {
            $like = '%' . addcslashes($kw, '\\%_') . '%';
            $q->where(function (Builder $w) use ($like) {
                foreach (self::KEYWORD_COLUMNS as $col) {
                    $w->orWhereRaw("REPLACE(REPLACE(COALESCE(meibo_persons.{$col}, ''), ' ', ''), '　', '') LIKE ?", [$like]);
                }
            });
        }

        return $q;
    }

    public static function normalizeKeyword(?string $q): string
    {
        return preg_replace('/[\s　]+/u', '', (string) $q);
    }

    /** 一覧の並び（県・成人式年・フリガナ・氏名。同じなら id） */
    private function ordered(Builder $q): Builder
    {
        return $q->orderBy('pref')->orderBy('seijin_year')->orderBy('kana')->orderBy('name')->orderBy('id');
    }

    public function options(): array
    {
        return [
            'prefs' => MeiboPerson::whereNotNull('pref')->distinct()->orderBy('pref')->pluck('pref')->values()->all(),
            'seijin_years' => MeiboPerson::whereNotNull('seijin_year')->distinct()->orderBy('seijin_year')->pluck('seijin_year')->map(fn ($y) => (int) $y)->values()->all(),
            'statuses' => MeiboPerson::STATUSES,
        ];
    }

    public function page(array $f, int $page, int $pageSize): array
    {
        $base = $this->filtered($f);
        $total = (clone $base)->count();
        $items = $this->ordered($base)
            ->forPage(max(1, $page), $pageSize)
            ->get(self::LIST_COLUMNS);

        $labels = self::labelsFor($items->pluck('id')->all());

        return ['items' => $items->map(fn ($p) => self::listItem($p, $labels[$p->id] ?? []))->all(), 'total' => $total];
    }

    /** 全選択用：絞り込みに合う人の id（一覧と同じ並び） */
    public function ids(array $f, int $limit): array
    {
        return $this->ordered($this->filtered($f))->limit($limit)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** 渡した id の順に返す（ラベルの見本用） */
    public function byIds(array $ids): array
    {
        $rows = MeiboPerson::whereIn('id', $ids)->get(self::LIST_COLUMNS)->keyBy('id');
        $labels = self::labelsFor($rows->keys()->all());

        return collect($ids)->map(fn ($id) => $rows->get($id))->filter()->map(fn ($p) => self::listItem($p, $labels[$p->id] ?? []))->values()->all();
    }

    /** 選んだ人の件数と、うち R11 成人名簿の人の数（全選択の 5 万件でも URL に載せずに数えるため POST で受ける） */
    public function summary(array $ids): array
    {
        $count = 0;
        $r11 = 0;
        foreach (array_chunk($ids, 5000) as $chunk) {
            $count += MeiboPerson::whereIn('id', $chunk)->count();
            $r11 += MeiboPerson::whereIn('id', $chunk)->fromR11()->count();
        }

        return ['count' => $count, 'r11' => $r11];
    }

    public function detail(MeiboPerson $p): array
    {
        $logs = $p->dmLogs()->with('changedBy:id,name')->orderByDesc('changed_at')->orderByDesc('id')->get()
            ->map(fn ($l) => [
                'id' => $l->id,
                'changed_at' => $l->changed_at?->format('Y-m-d\TH:i:s'),
                'old_status' => $l->old_status,
                'new_status' => $l->new_status,
                'note' => (string) $l->note,
                'changed_by' => $l->changedBy?->name ?? '（取り込み）',
            ])->all();

        return self::listItem($p, self::labelsFor([$p->id])[$p->id] ?? []) + ['logs' => $logs];
    }

    public function stats(): array
    {
        $byStatus = array_fill_keys(MeiboPerson::STATUSES, 0);
        foreach (MeiboPerson::select('dm_status', DB::raw('COUNT(*) as c'))->groupBy('dm_status')->get() as $r) {
            $byStatus[$r->dm_status] = (int) $r->c;
        }
        $byYear = MeiboPerson::select('pref', 'seijin_year', DB::raw('COUNT(*) as c'))
            ->groupBy('pref', 'seijin_year')->orderBy('pref')->orderBy('seijin_year')->get()
            ->map(fn ($r) => ['pref' => $r->pref, 'seijin_year' => $r->seijin_year === null ? null : (int) $r->seijin_year, 'c' => (int) $r->c])
            ->all();

        return [
            'total' => MeiboPerson::count(),
            'by_status' => $byStatus,
            'by_year' => $byYear,
            'r11' => MeiboPerson::fromR11()->count(),
        ];
    }

    /** 郵便番号ごとの人数（座標つき）。座標の無い郵便番号の人は unmatched に数える */
    public function map(array $f): array
    {
        $base = $this->filtered($f);
        $rows = (clone $base)
            ->join('meibo_zip_geo as g', 'g.zip', '=', 'meibo_persons.zip')
            ->groupBy('meibo_persons.zip', 'meibo_persons.pref', 'g.lat', 'g.lng')
            ->orderByDesc('cnt')
            ->get([
                'meibo_persons.zip', 'meibo_persons.pref', 'g.lat', 'g.lng',
                DB::raw('COUNT(*) as cnt'), DB::raw('MIN(meibo_persons.address) as addr'),
            ]);
        $unmatched = (clone $base)
            ->leftJoin('meibo_zip_geo as g', 'g.zip', '=', 'meibo_persons.zip')
            ->whereNull('g.zip')
            ->count();

        $points = $rows->map(fn ($r) => [
            'zip' => $r->zip,
            'pref' => $r->pref,
            'lat' => (float) $r->lat,
            'lng' => (float) $r->lng,
            'count' => (int) $r->cnt,
            'area' => ($r->pref ?? '') . self::city($r->addr),
        ])->all();

        return [
            'points' => $points,
            'plotted' => array_sum(array_column($points, 'count')),
            'spots' => count($points),
            'unmatched' => $unmatched,
        ];
    }

    /**
     * ラベルの並び（郵便番号 → カナ → 氏名）にした id。選んだ人のうち名簿にいる人だけ。
     * 並べ替えは DB の照合順に任せたいので、表全体の id を並び順で読み（id だけなので 5 万件でも軽い）、
     * 選んだ id だけを残す（数万件の id を IN に並べない）。$status を渡すとその DM 状態の人だけ残す（CSV の「送付可だけ」）。
     *
     * @param  int[]  $ids
     * @return int[]
     */
    public function labelOrder(array $ids, ?string $status = null): array
    {
        return $this->keepSelected(
            DB::table('meibo_persons')->orderBy('zip')->orderBy('kana')->orderBy('name')->orderBy('id'),
            $ids,
            $status,
        );
    }

    /**
     * 一覧の並び（県 → 成人式年 → フリガナ → 氏名 → id）にした id。選んだ人のうち名簿にいる人だけ（CSV の「全項目」用）。
     * $status を渡すとその DM 状態の人だけ残す。
     *
     * @param  int[]  $ids
     * @return int[]
     */
    public function listOrder(array $ids, ?string $status = null): array
    {
        return $this->keepSelected(
            DB::table('meibo_persons')->orderBy('pref')->orderBy('seijin_year')->orderBy('kana')->orderBy('name')->orderBy('id'),
            $ids,
            $status,
        );
    }

    /** 並べた表全体の id を順に読み、選んだ id だけを残す（$status があればその DM 状態の人だけ） */
    private function keepSelected(\Illuminate\Database\Query\Builder $ordered, array $ids, ?string $status): array
    {
        if ($status !== null) {
            $ordered->where('dm_status', $status);
        }
        $want = array_fill_keys($ids, true);
        $out = [];
        foreach ($ordered->select('id')->cursor() as $r) {
            if (isset($want[$r->id])) {
                $out[] = (int) $r->id;
            }
        }

        return $out;
    }

    /**
     * ラベルに使う項目だけを、$orderedIds の順に 1 人ずつ返す（1,000 人ずつ読む。全員を一度に持たない）。
     *
     * @param  int[]  $orderedIds
     */
    public function labelRows(array $orderedIds, int $chunk = 1000): \Generator
    {
        foreach (array_chunk($orderedIds, $chunk) as $part) {
            $rows = DB::table('meibo_persons')
                ->whereIn('id', $part)
                ->get(['id', 'master_code', 'name', 'guardian_name', 'pref', 'zip', 'address'])
                ->keyBy('id');
            foreach ($part as $id) {
                if ($r = $rows->get($id)) {
                    yield (array) $r;
                }
            }
        }
    }

    /** 住所の先頭から市区町村を取り出す（地図のふきだし用。名簿管理システムの _city と同じ） */
    public static function city(?string $addr): string
    {
        if (! $addr) {
            return '';
        }
        if (preg_match('/^(.+?市.+?区|.+?[市区郡].*?[町村]|.+?[市区郡])/u', $addr, $m)) {
            return $m[1];
        }

        return mb_substr($addr, 0, 6);
    }

    /**
     * 人ごとに付いているラベル（[{id, name, color, note}]。ラベル名の順）
     *
     * @param  int[]  $personIds
     * @return array<int, array<int, array>>
     */
    public static function labelsFor(array $personIds): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($personIds)), 1000) as $part) {
            $rows = DB::table('meibo_label_person as lp')
                ->join('meibo_labels as l', 'l.id', '=', 'lp.label_id')
                ->whereIn('lp.person_id', $part)
                ->orderBy('l.name')->orderBy('l.id')
                ->get(['lp.person_id', 'l.id', 'l.name', 'l.color', 'lp.note']);
            foreach ($rows as $r) {
                $out[(int) $r->person_id][] = ['id' => (int) $r->id, 'name' => $r->name, 'color' => (string) $r->color, 'note' => (string) $r->note];
            }
        }

        return $out;
    }

    /** 画面の 1 行の形（管理番号は code。空は ''）。$labels を渡さなければその人のラベルを読む */
    public static function listItem(MeiboPerson $p, ?array $labels = null): array
    {
        $s = fn ($v) => $v === null ? '' : (string) $v;

        return [
            'id' => (int) $p->id,
            'code' => $p->master_code,
            'pref' => $s($p->pref),
            'seijin_year' => $p->seijin_year,
            'name' => $p->name,
            'kana' => $s($p->kana),
            'zip' => $s($p->zip),
            'address' => $s($p->address),
            'tel' => $s($p->tel),
            'mobile' => $s($p->mobile),
            'guardian_name' => $s($p->guardian_name),
            'dm_status' => $p->dm_status,
            'dm_note' => $s($p->dm_note),
            'source_versions' => $s($p->source_versions),
            'merge_count' => (int) $p->merge_count,
            'labels' => $labels ?? (self::labelsFor([$p->id])[$p->id] ?? []),
        ];
    }

    /** @param  Collection|array  $ids */
    public static function cleanIds($ids, int $limit): array
    {
        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }

        return collect($ids)->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->take($limit)->values()->all();
    }
}
