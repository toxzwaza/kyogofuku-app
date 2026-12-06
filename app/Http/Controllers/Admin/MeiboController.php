<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CsvExportLog;
use App\Models\Meibo\MeiboDmLog;
use App\Models\Meibo\MeiboLabel;
use App\Models\Meibo\MeiboLabelTemplate;
use App\Models\Meibo\MeiboPerson;
use App\Services\Meibo\LabelPdf;
use App\Services\Meibo\MeiboCsvExport;
use App\Services\Meibo\MeiboQuery;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 名簿（成人式 DM 名簿）の画面と、その画面が読む・書くデータ。設計は taskboard page-28。
 *
 * 別の API サーバーは作らず、この kyogofuku-app の 1 機能として DB（meibo_* の表）を直接読み書きする。
 * 画面（Inertia）は resources/js/services/meibo/ のアダプタを通してデータを取る：
 *  - config('meibo.data_source') = 'dummy'（既定）：画面の中の架空データ（dummyAdapter.js）
 *  - 'db'：このコントローラの data* の JSON ルート（ログインのセッション・CSRF つき。dbAdapter.js）
 *
 * 名簿は顧客になる前の方の個人情報（氏名・住所・電話）なので、店舗管理者以上に限る。
 * 汎用の操作ログ（LogActivity）からは外し（検索語＝氏名を URL ごと残さないため）、DM 状態の変更だけ要約を残す。
 */
class MeiboController extends Controller
{
    public const PAGE_SIZE_MAX = 200;

    /** ラベルの見本で一度に引く上限 */
    public const BY_IDS_MAX = 50;

    public function __construct(private MeiboQuery $query)
    {
        $this->middleware(function (Request $request, $next) {
            abort_unless($request->user()?->hasPermission('meibo.use'), 403);

            return $next($request);
        });
    }

    /** 画面が使うデータの取り方：'dummy'／'db' */
    public static function dataSource(): string
    {
        return in_array(config('meibo.data_source'), ['db', 'http'], true) ? 'db' : 'dummy';
    }

    // ---------------------------------------------------------------- 画面

    public function index()
    {
        return $this->render('Admin/Meibo/Index');
    }

    public function labels()
    {
        return $this->render('Admin/Meibo/Labels');
    }

    public function dashboard()
    {
        return $this->render('Admin/Meibo/Dashboard');
    }

    private function render(string $component)
    {
        $source = self::dataSource();

        return Inertia::render($component, [
            'dataSource' => $source,
            // 絞り込みの選択肢は開いたときに渡す（db のときだけ。ダミーは画面の中で作る）
            'meiboOptions' => $source === 'db' ? $this->query->options() : null,
            // CSV 出力のモーダルの列・プリセット（db のときだけ。ダミーのときは CSV のボタンを出さない）
            'meiboExport' => $source === 'db' ? MeiboCsvExport::clientConfig() : null,
        ]);
    }

    // ---------------------------------------------------------------- 読み取り（db のときだけ）

    public function options()
    {
        $this->ensureDb();

        return response()->json($this->query->options());
    }

    public function persons(Request $request)
    {
        $this->ensureDb();
        $f = $this->filters($request);
        $v = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:' . self::PAGE_SIZE_MAX],
        ]);

        return response()->json($this->query->page($f, (int) ($v['page'] ?? 1), (int) ($v['page_size'] ?? 50)));
    }

    public function personIds(Request $request)
    {
        $this->ensureDb();

        return response()->json(['ids' => $this->query->ids($this->filters($request), (int) config('meibo.select_limit', 50000))]);
    }

    public function personsByIds(Request $request)
    {
        $this->ensureDb();
        $ids = MeiboQuery::cleanIds($request->input('ids', ''), self::BY_IDS_MAX);

        return response()->json($this->query->byIds($ids));
    }

    /** 選んだ人の件数・うち R11 の人数（全選択の 5 万件を URL に載せないよう POST で受ける） */
    public function personsSummary(Request $request)
    {
        $this->ensureDb();
        $request->validate(['ids' => ['present', 'array']]);
        $ids = MeiboQuery::cleanIds($request->input('ids', []), (int) config('meibo.select_limit', 50000));

        return response()->json($this->query->summary($ids));
    }

    /**
     * 統合ID で 1 人を探す（名簿一覧の「QRで探す」・手入力）。読むだけで名簿は変えない。
     * 決まった形（MeiboPerson::MASTER_CODE_PATTERN）以外は 422（code: invalid_format）、無ければ 404（code: not_found）。
     * 読んだ番号は操作ログにも Laravel のログにも残さない（admin.meibo.* は LogActivity から外してある）。
     */
    public function lookup(Request $request): JsonResponse
    {
        $this->ensureDb();
        $raw = $request->input('code');
        $code = is_string($raw) ? trim($raw) : null;
        if (! MeiboPerson::isMasterCode($code)) {
            return response()->json(['code' => 'invalid_format', 'message' => '統合IDの形ではありません'], 422);
        }
        // DB の照合順序は大文字・小文字を区別しないので、PHP 側でも完全一致を確かめる
        $person = MeiboPerson::where('master_code', $code)->get()->first(fn ($p) => $p->master_code === $code);
        if (! $person) {
            return response()->json(['code' => 'not_found', 'message' => 'この統合IDの人は名簿にいません'], 404);
        }

        return response()->json(MeiboQuery::listItem($person));
    }

    public function person(MeiboPerson $person)
    {
        $this->ensureDb();

        return response()->json($this->query->detail($person));
    }

    public function stats()
    {
        $this->ensureDb();

        return response()->json($this->query->stats());
    }

    public function map(Request $request)
    {
        $this->ensureDb();

        return response()->json($this->query->map($this->filters($request)));
    }

    // ---------------------------------------------------------------- DM 状態・備考

    /**
     * DM 状態・備考を変える。変わったときだけ変更履歴（誰が・いつ）を残す。1 つのトランザクションで行う。
     */
    public function updateDm(Request $request, MeiboPerson $person)
    {
        $this->ensureDb();
        $v = $request->validate([
            'dm_status' => ['required', Rule::in(MeiboPerson::STATUSES)],
            'dm_note' => ['nullable', 'string', 'max:255'],
        ]);
        $newStatus = $v['dm_status'];
        $newNote = trim((string) ($v['dm_note'] ?? ''));
        $userId = $request->user()->id;

        [$updated, $old] = DB::transaction(function () use ($person, $newStatus, $newNote, $userId) {
            $p = MeiboPerson::whereKey($person->id)->lockForUpdate()->firstOrFail();
            $old = ['status' => $p->dm_status, 'note' => (string) $p->dm_note];
            if ($old['status'] === $newStatus && $old['note'] === $newNote) {
                return [$p, null];
            }
            $p->update(['dm_status' => $newStatus, 'dm_note' => $newNote]);
            MeiboDmLog::create([
                'person_id' => $p->id,
                'old_status' => $old['status'],
                'new_status' => $newStatus,
                'old_note' => $old['note'],
                'note' => $newNote,
                'changed_by_user_id' => $userId,
                'changed_at' => now(),
            ]);

            return [$p, $old];
        });

        if ($old !== null) {
            $this->logDmChange($request, $updated, $old['status'], $newStatus, $old['note'] !== $newNote);
        }

        return response()->json(MeiboQuery::listItem($updated));
    }

    /** 操作ログには要約だけ（誰が・どの番号の人の状態を何から何へ）。氏名・住所・備考の文は残さない */
    private function logDmChange(Request $request, MeiboPerson $p, string $from, string $to, bool $noteChanged): void
    {
        $this->logSummary(
            $request,
            'update',
            'admin.meibo.data.persons.update',
            $from === $to
                ? "名簿 {$p->master_code} の DM 備考を変更"
                : "名簿 {$p->master_code} の DM 状態を変更（{$from}→{$to}）" . ($noteChanged ? '・備考も変更' : ''),
            ['dm_status' => $to, 'dm_note_changed' => $noteChanged],
            ['dm_status' => $from],
            $p->id,
        );
    }

    /** 名簿の操作ログ（要約だけ。氏名・住所・検索語は入れない）。残せなくても本体の処理は止めない */
    private function logSummary(Request $request, string $action, string $routeName, string $description, array $new = [], ?array $old = null, ?int $resourceId = null): void
    {
        try {
            $user = $request->user();
            ActivityLog::create([
                'user_id' => $user->id,
                'shop_id' => $user->shops()->first()?->id,
                'action_type' => $action,
                'resource_type' => 'MeiboPerson',
                'resource_id' => $resourceId,
                'route_name' => $routeName,
                'url' => route('admin.meibo.index'),
                'method' => $request->method(),
                'description' => $description,
                'old_values' => $old,
                'new_values' => $new,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        } catch (\Throwable $e) {
            Log::error('名簿の操作ログを残せませんでした', ['error' => $e->getMessage(), 'route' => $routeName]);
        }
    }

    // ---------------------------------------------------------------- ラベル PDF

    /**
     * 選んだ人の宛名ラベル（A4・10 面／A-One 66732 相当）を PDF で返す。件数は X-Label-Count。
     *
     * - 選んだ人は DM 状態に関わらず印刷する（画面で選んだことを尊重する。名簿管理システムと同じ）
     * - 並びは 郵便番号 → カナ → 氏名（DB の照合順で並べる）
     * - 件数の上限は設けない。数万件でも落ちないよう、1 人ずつ描き（行を溜めない）、
     *   ページは縮めて持ち、できた PDF は一時ファイルから流して消す
     */
    public function labelsPdf(Request $request)
    {
        $this->ensureDb();
        $v = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'sender_zip' => ['nullable', 'string', 'max:10'],
            'sender_address' => ['nullable', 'string', 'max:255'],
            'sender_company' => ['nullable', 'string', 'max:100'],
            'addressee' => ['nullable', Rule::in(['self', 'guardian'])],
            'with_family' => ['nullable', 'boolean'],
            'tantou' => ['nullable', 'string', 'max:60'],
        ], [
            'ids.required' => 'ラベルを作る人を選んでください',
            'ids.min' => 'ラベルを作る人を選んでください',
        ]);
        $ids = MeiboQuery::cleanIds($v['ids'], PHP_INT_MAX);
        if (! $ids) {
            return response()->json(['message' => 'ラベルを作る人を選んでください'], 422);
        }

        @set_time_limit(0);
        self::ensureMemory('512M');

        $ordered = $this->query->labelOrder($ids);
        if (! $ordered) {
            return response()->json(['message' => '選んだ人が名簿に見つかりません（対象 0 件）'], 422);
        }

        $pdf = new LabelPdf([
            'sender' => [
                'zip' => $v['sender_zip'] ?? null,
                'address' => $v['sender_address'] ?? null,
                'company' => $v['sender_company'] ?? null,
            ],
            'addressee' => $v['addressee'] ?? 'self',
            'with_family' => (bool) ($v['with_family'] ?? false),
            'tantou' => trim((string) ($v['tantou'] ?? '')),
        ]);
        foreach ($this->query->labelRows($ordered) as $row) {
            $pdf->add($row);
        }

        $path = tempnam(sys_get_temp_dir(), 'meibo_labels_');
        try {
            $pdf->save($path);
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }
        $this->logSummary($request, 'export', 'admin.meibo.data.labels', "名簿のラベルを発行（{$pdf->count()}件）", ['count' => $pdf->count()]);

        return response()->download($path, 'labels.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Label-Count' => (string) $pdf->count(),
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend(true);
    }

    // ---------------------------------------------------------------- CSV

    /**
     * 出力の前に、出る件数と（CP932 のとき）CP932 に無い字を含む人の数を返す。モーダルの表示用。
     */
    public function exportPreview(Request $request)
    {
        $this->ensureDb();
        [$export, $ids, $status] = $this->exportInput($request);
        @set_time_limit(0);
        $ordered = $export->orderedIds($this->query, $ids, $status);

        return response()->json([
            'selected' => count($ids),
            'count' => count($ordered),
            'unencodable' => $export->countUnencodable($ordered),
        ]);
    }

    /**
     * 選んだ人を CSV で返す（id を POST。仕様は taskboard page-121）。件数は X-Export-Count。
     *
     * - 列はプリセット＋画面での足し引き。並びは宛名用＝郵便番号順、全項目＝一覧の並び
     * - 「送付可だけ」（既定オン）のときは DM 状態が送付可の人だけ
     * - 1,000 人ずつ読んでその場で書く。ログには件数・プリセット・文字コードだけ（氏名・住所・統合ID は残さない）
     */
    public function exportCsv(Request $request)
    {
        $this->ensureDb();
        [$export, $ids, $status] = $this->exportInput($request);
        @set_time_limit(0);

        $ordered = $export->orderedIds($this->query, $ids, $status);
        $count = count($ordered);
        if (! $count) {
            return response()->json([
                'message' => $status ? '出力する人がいません（選んだ人に送付可の人がいません）' : '選んだ人が名簿に見つかりません（対象 0 件）',
            ], 422);
        }

        $at = now();
        $fileName = $export->fileName($count, $at);
        $sendableOnly = $status !== null;

        CsvExportLog::create([
            'user_id' => $request->user()->id,
            'target' => 'meibo',
            // 検索語・氏名は入れない。絞り込みは「送付可だけ」のオンオフだけ
            'filters' => ['sendable_only' => $sendableOnly],
            'columns' => $export->columns(),
            'row_count' => $count,
            'file_name' => $fileName,
        ]);
        $this->logSummary(
            $request,
            'export',
            'admin.meibo.data.export',
            "名簿の CSV を出力（{$count}件・{$export->presetLabel()}・{$export->encodingLabel()}" . ($sendableOnly ? '・送付可だけ' : '') . '）',
            [
                'count' => $count,
                'preset' => $request->input('preset'),
                'encoding' => $request->input('encoding', 'utf8'),
                'sendable_only' => $sendableOnly,
                'columns' => $export->columns(),
            ],
        );

        return new StreamedResponse(function () use ($export, $ordered) {
            $out = fopen('php://output', 'w');
            $export->write($out, $ordered);
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=' . ($request->input('encoding') === 'cp932' ? 'Shift_JIS' : 'UTF-8'),
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $fileName, $export->asciiFileName($count, $at)),
            'X-Export-Count' => (string) $count,
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * CSV の指定を読む：[MeiboCsvExport, 選んだ id, DM 状態の絞り（送付可だけなら '送付可'）]。
     * 選べるのは選択の上限（config('meibo.select_limit')）まで。
     */
    private function exportInput(Request $request): array
    {
        $limit = (int) config('meibo.select_limit', 50000);
        $v = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:' . $limit],
            'preset' => ['required', Rule::in(array_keys(MeiboCsvExport::PRESETS))],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*' => ['string', Rule::in(array_keys(MeiboCsvExport::COLUMN_LABELS))],
            'addressee' => ['nullable', Rule::in(['self', 'guardian'])],
            'encoding' => ['nullable', Rule::in(MeiboCsvExport::ENCODINGS)],
            'sendable_only' => ['nullable', 'boolean'],
            'tantou' => ['nullable', 'string', 'max:60'],
        ], [
            'ids.required' => '出力する人を選んでください',
            'ids.min' => '出力する人を選んでください',
            'ids.max' => "一度に出力できるのは {$limit} 件までです",
            'columns.required' => '出力する列を選んでください',
            'columns.min' => '出力する列を選んでください',
        ]);
        $ids = MeiboQuery::cleanIds($v['ids'], $limit);
        if (! $ids) {
            abort(response()->json(['message' => '出力する人を選んでください'], 422));
        }
        $export = new MeiboCsvExport(
            $v['preset'],
            $v['columns'],
            $v['addressee'] ?? 'self',
            $v['encoding'] ?? 'utf8',
            (string) ($v['tantou'] ?? ''),
        );
        // 既定は「送付可だけ」（業者にそのまま渡るため）。外したときだけ全員
        $status = ($v['sendable_only'] ?? true) ? '送付可' : null;

        return [$export, $ids, $status];
    }

    /** memory_limit が $min より小さいときだけ上げる（-1＝無制限はそのまま） */
    private static function ensureMemory(string $min): void
    {
        $toBytes = function (string $v): int {
            $v = trim($v);
            if ($v === '-1') {
                return PHP_INT_MAX;
            }
            $n = (int) $v;

            return match (strtolower(substr($v, -1))) {
                'g' => $n * 1024 ** 3,
                'm' => $n * 1024 ** 2,
                'k' => $n * 1024,
                default => $n,
            };
        };
        if ($toBytes((string) ini_get('memory_limit')) < $toBytes($min)) {
            @ini_set('memory_limit', $min);
        }
    }

    // ---------------------------------------------------------------- ラベルのテンプレート

    public function templates()
    {
        $this->ensureDb();

        return response()->json(MeiboLabelTemplate::orderBy('id')->get()->map(fn ($t) => $this->templateItem($t)));
    }

    /** 追加。同じ名前があれば 409（画面で上書きの確認をしてから編集を呼ぶ） */
    public function storeTemplate(Request $request)
    {
        $this->ensureDb();
        $data = $this->templateInput($request);
        if (MeiboLabelTemplate::where('name', $data['name'])->exists()) {
            return $this->nameTaken($data['name']);
        }
        try {
            $t = MeiboLabelTemplate::create($data);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return $this->nameTaken($data['name']);
            }
            throw $e;
        }

        return response()->json($this->templateItem($t), 201);
    }

    /** 編集（上書き）。ほかのテンプレートと同じ名前にすると 409 */
    public function updateTemplate(Request $request, MeiboLabelTemplate $template)
    {
        $this->ensureDb();
        $data = $this->templateInput($request);
        if (MeiboLabelTemplate::where('name', $data['name'])->whereKeyNot($template->id)->exists()) {
            return $this->nameTaken($data['name']);
        }
        try {
            $template->update($data);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return $this->nameTaken($data['name']);
            }
            throw $e;
        }

        return response()->json($this->templateItem($template->fresh()));
    }

    public function destroyTemplate(MeiboLabelTemplate $template)
    {
        $this->ensureDb();
        $template->delete();

        return response()->json(['ok' => true]);
    }

    private function templateInput(Request $request): array
    {
        $request->merge(['name' => trim((string) $request->input('name', ''))]);
        $v = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'sender_zip' => ['nullable', 'string', 'max:10'],
            'sender_address' => ['nullable', 'string', 'max:255'],
            'sender_company' => ['nullable', 'string', 'max:100'],
            'addressee' => ['nullable', Rule::in(['self', 'guardian'])],
            'with_family' => ['nullable', 'boolean'],
            'tantou' => ['nullable', 'string', 'max:60'],
        ], [
            'name.required' => 'テンプレート名を入れてください',
        ]);

        return [
            'name' => $v['name'],
            'sender_zip' => (string) ($v['sender_zip'] ?? ''),
            'sender_address' => (string) ($v['sender_address'] ?? ''),
            'sender_company' => (string) ($v['sender_company'] ?? ''),
            'addressee' => $v['addressee'] ?? 'self',
            'with_family' => (bool) ($v['with_family'] ?? true),
            'tantou' => (string) ($v['tantou'] ?? ''),
        ];
    }

    private function templateItem(MeiboLabelTemplate $t): array
    {
        return $t->only(['id', 'name', 'sender_zip', 'sender_address', 'sender_company', 'addressee', 'tantou'])
            + ['with_family' => (bool) $t->with_family];
    }

    private function nameTaken(string $name): JsonResponse
    {
        return response()->json(['message' => "「{$name}」という名前のテンプレートがすでにあります", 'code' => 'name_taken'], 409);
    }

    private function isDuplicate(QueryException $e): bool
    {
        return ($e->errorInfo[1] ?? null) === 1062 || str_contains($e->getMessage(), 'UNIQUE');
    }

    // ---------------------------------------------------------------- 名簿のラベル（浴衣きっかけ・R11成人顧客妹など）

    /** ラベルの一覧（付いている人数つき。名前の順） */
    public function personLabels()
    {
        $this->ensureDb();

        return response()->json($this->labelList());
    }

    /** 作る。同じ名前があれば 409 */
    public function storePersonLabel(Request $request)
    {
        $this->ensureDb();
        $data = $this->personLabelInput($request);
        if (MeiboLabel::where('name', $data['name'])->exists()) {
            return $this->labelNameTaken($data['name']);
        }
        try {
            $label = MeiboLabel::create($data);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return $this->labelNameTaken($data['name']);
            }
            throw $e;
        }
        $this->logSummary($request, 'create', 'admin.meibo.data.person-labels.store', "名簿のラベルを作成（{$label->name}）", ['label_id' => $label->id]);

        return response()->json($this->labelItem($label), 201);
    }

    /** 名前・色を変える。ほかのラベルと同じ名前なら 409 */
    public function updatePersonLabel(Request $request, MeiboLabel $label)
    {
        $this->ensureDb();
        $data = $this->personLabelInput($request);
        if (MeiboLabel::where('name', $data['name'])->whereKeyNot($label->id)->exists()) {
            return $this->labelNameTaken($data['name']);
        }
        $old = $label->name;
        try {
            $label->update($data);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return $this->labelNameTaken($data['name']);
            }
            throw $e;
        }
        $this->logSummary($request, 'update', 'admin.meibo.data.person-labels.update', "名簿のラベルを変更（{$old}→{$label->name}）", ['label_id' => $label->id]);

        return response()->json($this->labelItem($label->fresh()));
    }

    /** 消す（付いていた分も消える。人は消えない）。画面で人数を見せて確認してから呼ぶ */
    public function destroyPersonLabel(Request $request, MeiboLabel $label)
    {
        $this->ensureDb();
        $count = DB::table('meibo_label_person')->where('label_id', $label->id)->count();
        $name = $label->name;
        $label->delete();
        $this->logSummary($request, 'delete', 'admin.meibo.data.person-labels.destroy', "名簿のラベルを削除（{$name}・付いていた {$count} 人）", ['count' => $count]);

        return response()->json(['ok' => true, 'removed' => $count]);
    }

    /** 一括の前に：いまの絞り込みに合う人数・もう付いている人数・新しく付く人数 */
    public function bulkPreviewPersonLabel(Request $request, MeiboLabel $label)
    {
        $this->ensureDb();

        return response()->json($this->bulkCounts($this->filters($request), $label));
    }

    /**
     * いまの絞り込みに合う人全員に付ける（attach）／から外す（detach）。
     * 画面で見せた人数（expected_count＝絞り込みに合う人数）と今の人数が違えば 409（その間に名簿が変わった）。
     * 付けるときはもう付いている人に重ねない（note もそのまま）。1 つの SQL で入れる（5 万人でも行を持たない）。
     */
    public function bulkPersonLabel(Request $request, MeiboLabel $label)
    {
        $this->ensureDb();
        $v = $request->validate([
            'action' => ['required', Rule::in(['attach', 'detach'])],
            'expected_count' => ['required', 'integer', 'min:0'],
        ]);
        $f = $this->filters($request);
        $counts = $this->bulkCounts($f, $label);
        if ($counts['matched'] !== (int) $v['expected_count']) {
            return response()->json([
                'message' => "絞り込みに合う人数が変わりました（{$v['expected_count']} 人 → {$counts['matched']} 人）。もう一度確かめてください",
                'code' => 'count_changed',
                'counts' => $counts,
            ], 409);
        }

        $changed = DB::transaction(function () use ($f, $label, $v) {
            $ids = $this->query->filtered($f)->toBase()->select('meibo_persons.id');
            if ($v['action'] === 'attach') {
                $sel = $this->query->filtered($f)->toBase()
                    ->whereNotExists(fn ($s) => $s->from('meibo_label_person as x')
                        ->whereColumn('x.person_id', 'meibo_persons.id')->where('x.label_id', $label->id))
                    ->selectRaw('?, meibo_persons.id, ?, ?', [$label->id, '', now()]);

                return DB::table('meibo_label_person')->insertUsing(['label_id', 'person_id', 'note', 'created_at'], $sel);
            }

            // MySQL は消す表を副問い合わせで読めないので、id を 5,000 人ずつ読んで消す
            $n = 0;
            foreach ($ids->pluck('meibo_persons.id')->chunk(5000) as $part) {
                $n += DB::table('meibo_label_person')->where('label_id', $label->id)->whereIn('person_id', $part->all())->delete();
            }

            return $n;
        });

        $verb = $v['action'] === 'attach' ? '付与' : '解除';
        $this->logSummary(
            $request,
            'update',
            'admin.meibo.data.person-labels.bulk',
            "名簿のラベル「{$label->name}」を一括{$verb}（絞り込み {$counts['matched']} 人・変わった {$changed} 人）",
            ['label_id' => $label->id, 'action' => $v['action'], 'matched' => $counts['matched'], 'changed' => $changed],
        );

        return response()->json(['changed' => $changed] + $this->bulkCounts($f, $label));
    }

    /** 1 人に付ける（もう付いていれば何もしない） */
    public function attachPersonLabel(Request $request, MeiboPerson $person, MeiboLabel $label)
    {
        $this->ensureDb();
        $added = DB::table('meibo_label_person')->insertOrIgnore([
            'label_id' => $label->id, 'person_id' => $person->id, 'note' => '', 'created_at' => now(),
        ]);
        if ($added) {
            $this->logSummary($request, 'update', 'admin.meibo.data.persons.labels.attach', "名簿 {$person->master_code} にラベル「{$label->name}」を付与", ['label_id' => $label->id], null, $person->id);
        }

        return response()->json(MeiboQuery::listItem($person->fresh()));
    }

    /** 1 人から外す */
    public function detachPersonLabel(Request $request, MeiboPerson $person, MeiboLabel $label)
    {
        $this->ensureDb();
        $removed = DB::table('meibo_label_person')->where('label_id', $label->id)->where('person_id', $person->id)->delete();
        if ($removed) {
            $this->logSummary($request, 'update', 'admin.meibo.data.persons.labels.detach', "名簿 {$person->master_code} からラベル「{$label->name}」を解除", ['label_id' => $label->id], null, $person->id);
        }

        return response()->json(MeiboQuery::listItem($person->fresh()));
    }

    /** 絞り込みに合う人数（matched）・うちもう付いている人数（already）・新しく付く人数（to_attach） */
    private function bulkCounts(array $f, MeiboLabel $label): array
    {
        $matched = $this->query->filtered($f)->count();
        $already = $this->query->filtered($f)->withAnyLabel([$label->id])->count();

        return ['matched' => $matched, 'already' => $already, 'to_attach' => $matched - $already];
    }

    private function labelList(): array
    {
        $counts = DB::table('meibo_label_person')->select('label_id', DB::raw('COUNT(*) as c'))->groupBy('label_id')->pluck('c', 'label_id');

        return MeiboLabel::orderBy('name')->orderBy('id')->get()
            ->map(fn ($l) => $this->labelItem($l, (int) ($counts[$l->id] ?? 0)))->all();
    }

    private function labelItem(MeiboLabel $l, ?int $count = null): array
    {
        return [
            'id' => $l->id,
            'name' => $l->name,
            'color' => (string) $l->color,
            'count' => $count ?? DB::table('meibo_label_person')->where('label_id', $l->id)->count(),
        ];
    }

    private function personLabelInput(Request $request): array
    {
        $request->merge(['name' => trim((string) $request->input('name', ''))]);
        $v = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'color' => ['nullable', Rule::in(MeiboLabel::COLORS)],
        ], [
            'name.required' => 'ラベル名を入れてください',
            'name.max' => 'ラベル名は 60 字までです',
        ]);

        return ['name' => $v['name'], 'color' => $v['color'] ?? null];
    }

    private function labelNameTaken(string $name): JsonResponse
    {
        return response()->json(['message' => "「{$name}」という名前のラベルがすでにあります", 'code' => 'name_taken'], 409);
    }

    // ---------------------------------------------------------------- 共通

    /** 絞り込みの値（形の違う値は捨てる） */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'pref' => ['nullable', 'string', 'max:10'],
            'seijin_year' => ['nullable', 'integer', 'between:1900,2200'],
            'status' => ['nullable', Rule::in(MeiboPerson::STATUSES)],
            'source' => ['nullable', Rule::in(MeiboQuery::sourceFilterValues())],
            'q' => ['nullable', 'string', 'max:100'],
            // ラベルの id（配列か「,」区切り）。どれかが付いている人
            'labels' => ['nullable'],
            'labels.*' => ['integer'],
        ]);
        $v['labels'] = MeiboQuery::cleanIds($v['labels'] ?? [], 50);

        return array_filter($v, fn ($x) => $x !== null && $x !== '' && $x !== []);
    }

    /** データの JSON ルートは db のときだけ開ける（ダミーのあいだは本物の表を読ませない） */
    private function ensureDb(): void
    {
        abort_unless(self::dataSource() === 'db', 404);
    }
}
