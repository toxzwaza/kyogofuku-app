<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CreditCompany;
use App\Models\CreditContract;
use App\Models\CreditPayment;
use App\Models\CreditPaymentReceipt;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;
use App\Services\CreditSchedule;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * クレジット支払管理（旧：Dropbox の「支払一覧表」Excel）。
 * 閲覧はログインしたスタッフ全員。登録・修正・支払済チェックは can_edit_credit の人だけ。
 */
class CreditController extends Controller
{
    private function ensureCanEdit(Request $request): void
    {
        if (!$request->user()->canEditCredit()) {
            abort(403);
        }
    }

    /** 未払い残額（予定のうち未払いの合計）と次回の支払月を付けたクエリ */
    private function contractQuery()
    {
        return CreditContract::query()
            ->with(['customer:id,name,kana,guardian_name,shop_id', 'customer.shop:id,name', 'company:id,name,needs_check', 'staff:id,name'])
            ->withSum(['payments as scheduled_total' => fn ($q) => $q], 'amount')
            // 未払い残額：一部入金の分は引く
            ->withAggregate(['payments as unpaid_total' => fn ($q) => $q->where('is_paid', false)], 'SUM(credit_payments.amount - credit_payments.paid_amount)', null)
            ->withCount('payments');
    }

    private function contractRow(CreditContract $c): array
    {
        return [
            'id' => $c->id,
            'customer' => $c->customer ? [
                'id' => $c->customer->id,
                'name' => $c->customer->name,
                'kana' => $c->customer->kana,
                'guardian_name' => $c->customer->guardian_name,
                'shop' => $c->customer->shop?->name,
            ] : null,
            'company' => $c->company?->name,
            'needs_check' => (bool) $c->company?->needs_check,
            'contract_date' => $c->contract_date?->format('Y-m-d'),
            'item_name' => $c->item_name,
            'principal' => $c->principal,
            'fee' => $c->fee,
            'staff' => $c->staff_label,
            'status' => $c->status,
            'status_label' => CreditContract::STATUS_LABELS[$c->status] ?? $c->status,
            'note' => $c->note,
            'is_provisional' => (bool) $c->is_provisional,
            'provisional_note' => $c->provisional_note,
            // 表に「賞」を出すため（credit-24）
            'bonus_months' => $c->bonus_months ?: [],
            'bonus_amount' => $c->bonus_amount,
            'scheduled_total' => (int) ($c->scheduled_total ?? 0),
            'unpaid_total' => (int) ($c->unpaid_total ?? 0),
            'payments_count' => (int) ($c->payments_count ?? 0),
        ];
    }

    private function companyOptions()
    {
        return CreditCompany::query()->where('is_active', true)->ordered()->get(['id', 'name', 'needs_check']);
    }

    private function staffOptions()
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    /** 1. クレジット一覧 */
    public function index(Request $request)
    {
        CreditContract::settleAgencyPayments();
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'company' => $request->query('company', ''),
            // 仮登録だけを見るときは、完済・解約も含めて全部出す
            'status' => $request->query('status', $request->query('provisional') === '1' ? 'all' : 'active'),
            'staff' => trim((string) $request->query('staff', '')),
            'shop' => $request->query('shop', ''),
            'provisional' => $request->query('provisional') === '1' ? '1' : '',
            // 遅れのある契約だけ（自社・現金の分。支払予定日を過ぎた回か、予定日のない前の月の未払い）
            'late' => $request->query('late') === '1' ? '1' : '',
        ];

        // 絞り込み（契約に対して）。お客様の一覧と、その中の明細の両方に同じ条件を使う
        $applyFilters = function ($query) use ($filters) {
            if ($filters['q'] !== '') {
                $q = preg_replace('/\s+/u', '', $filters['q']);
                $query->whereHas('customer', function ($cq) use ($q) {
                    $cq->whereRaw("REPLACE(REPLACE(name, ' ', ''), '　', '') LIKE ?", ['%'.$q.'%'])
                        ->orWhereRaw("REPLACE(REPLACE(COALESCE(kana, ''), ' ', ''), '　', '') LIKE ?", ['%'.$q.'%'])
                        ->orWhereRaw("REPLACE(REPLACE(COALESCE(guardian_name, ''), ' ', ''), '　', '') LIKE ?", ['%'.$q.'%']);
                });
            }
            if ($filters['company'] !== '' && $filters['company'] !== null) {
                $query->where('credit_company_id', $filters['company']);
            }
            if (in_array($filters['status'], array_keys(CreditContract::STATUS_LABELS), true)) {
                $query->where('status', $filters['status']);
            }
            if ($filters['staff'] !== '') {
                $s = $filters['staff'];
                $query->where(function ($w) use ($s) {
                    $w->where('staff_name', 'like', '%'.$s.'%')
                        ->orWhereHas('staff', fn ($u) => $u->where('name', 'like', '%'.$s.'%'));
                });
            }
            if ($filters['provisional'] === '1') {
                $query->where('is_provisional', true);
            }
            if ($filters['late'] === '1') {
                $query->whereHas('company', fn ($cq) => $cq->where('needs_check', true))
                    ->whereHas('payments', fn ($pq) => $pq->late());
            }
            if ($filters['shop'] === 'none') {
                $query->whereHas('customer', fn ($cq) => $cq->whereNull('shop_id'));
            } elseif ($filters['shop'] !== '' && $filters['shop'] !== null) {
                $query->whereHas('customer', fn ($cq) => $cq->where('shop_id', $filters['shop']));
            }

            return $query;
        };

        // 表示の切り替え：sheet＝支払状況の表（既定）／list＝契約のリスト
        $view = $request->query('view') === 'list' ? 'list' : 'sheet';
        $months = [];
        $from = $to = null;
        if ($view === 'sheet') {
            // 表に出す12か月（既定：5か月前〜6か月後）
            try {
                $from = $request->query('from')
                    ? Carbon::createFromFormat('Y-m', $request->query('from'))->startOfMonth()
                    : now()->startOfMonth()->subMonths(5);
            } catch (\Throwable $e) {
                $from = now()->startOfMonth()->subMonths(5);
            }
            $to = $from->copy()->addMonths(11);
            for ($m = $from->copy(); $m->lte($to); $m->addMonth()) {
                $months[] = $m->format('Y-m');
            }
            $filters['from'] = $from->format('Y-m');
        }
        $filters['view'] = $view;

        // 1行＝お客様1人。条件に合う契約を持つお客様を 50 人ずつ
        $matched = $applyFilters(CreditContract::query());
        $customerQuery = Customer::query()
            ->with('shop:id,name')
            ->whereIn('id', (clone $matched)->select('customer_id'));
        if ($view === 'sheet') {
            $customerQuery->orderByRaw("COALESCE(NULLIF(kana, ''), name)")->orderBy('id');
        } else {
            // 新しい契約のあるお客様が上
            $customerQuery->orderByDesc(
                $applyFilters(CreditContract::query())->selectRaw('MAX(contract_date)')->whereColumn('credit_contracts.customer_id', 'customers.id')
            )->orderByDesc('id');
        }
        $customers = $customerQuery->paginate(50, ['id', 'name', 'kana', 'guardian_name', 'shop_id'])->withQueryString();

        // そのページのお客様の契約（明細）
        $detail = $applyFilters($this->contractQuery())->whereIn('customer_id', $customers->pluck('id'));
        if ($view === 'sheet') {
            $detail->with(['payments' => fn ($p) => $p->whereBetween('due_month', [$from->toDateString(), $to->toDateString()])]);
        }
        $byCustomer = $detail->orderByDesc('contract_date')->orderByDesc('id')->get()->groupBy('customer_id');

        $customers->through(function ($cu) use ($byCustomer, $view) {
            $rows = ($byCustomer[$cu->id] ?? collect())->map(function ($c) use ($view) {
                $row = $this->contractRow($c);
                if ($view === 'sheet') {
                    $row['cells'] = $c->payments->mapWithKeys(fn ($p) => [
                        $p->due_month->format('Y-m') => array_merge(
                            ['amount' => (int) $p->amount, 'is_paid' => (bool) $p->is_paid],
                            $p->payState(),
                        ),
                    ]);
                }

                return $row;
            })->values();

            return [
                'id' => $cu->id,
                'customer' => [
                    'id' => $cu->id,
                    'name' => $cu->name,
                    'kana' => $cu->kana,
                    'guardian_name' => $cu->guardian_name,
                    'shop' => $cu->shop?->name,
                ],
                'contracts' => $rows,
                'contract_count' => $rows->count(),
                'principal_total' => (int) $rows->sum('principal'),
                'unpaid_total' => (int) $rows->sum('unpaid_total'),
                'latest_date' => $rows->max('contract_date'),
                'companies' => $rows->map(fn ($r) => $r['company'] ?? '（未定）')->unique()->values(),
                'staffs' => $rows->pluck('staff')->filter()->unique()->values(),
                'active_count' => $rows->where('status', CreditContract::STATUS_ACTIVE)->count(),
                'provisional_count' => $rows->where('is_provisional', true)->count(),
                'needs_check' => $rows->contains('needs_check', true),
            ];
        });

        return Inertia::render('Admin/Credit/Index', [
            'customers' => $customers,
            'contractTotal' => (clone $matched)->count(),
            'months' => $months,
            'thisMonth' => now()->format('Y-m'),
            'filters' => $filters,
            'companies' => $this->companyOptions(),
            'shops' => Shop::query()->orderBy('id')->get(['id', 'name']),
            'provisionalCount' => CreditContract::query()->where('is_provisional', true)->count(),
            'canEdit' => $request->user()->canEditCredit(),
        ]);
    }

    /** 2. 今月の支払確認（自社・現金だけ） */
    /** 今月の支払確認の絞り込み条件（画面・CSV 共通） */
    private function monthlyFilters(Request $request): array
    {
        $int = fn ($k) => ($v = $request->query($k)) !== null && $v !== '' && is_numeric(str_replace(',', '', $v)) ? (int) str_replace(',', '', $v) : null;

        return [
            'q' => trim((string) $request->query('q', '')),
            'state' => in_array($request->query('state'), ['unpaid', 'late', 'paid'], true) ? $request->query('state') : '',
            'company' => (string) $request->query('company', ''),
            'shop' => (string) $request->query('shop', ''),
            'staff' => trim((string) $request->query('staff', '')),
            'item' => trim((string) $request->query('item', '')),
            'min' => $int('min'),
            'max' => $int('max'),
        ];
    }

    private function monthlyMonth(Request $request): Carbon
    {
        $monthParam = $request->query('month');
        try {
            return $monthParam ? Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth() : now()->startOfMonth();
        } catch (\Throwable $e) {
            return now()->startOfMonth();
        }
    }

    /** 自社・現金の支払予定（解約を除く）に、契約への絞り込みをかけたクエリ */
    private function monthlyBase(array $f)
    {
        return CreditPayment::query()
            ->with(['contract.customer:id,name,kana,guardian_name,phone_number,shop_id', 'contract.customer.shop:id,name', 'contract.company:id,name', 'contract.staff:id,name', 'checker:id,name', 'receipts.creator:id,name'])
            ->whereHas('contract', function ($q) use ($f) {
                $q->where('status', '!=', CreditContract::STATUS_CANCELLED)
                    ->whereHas('company', fn ($c) => $c->where('needs_check', true));
                if ($f['company'] !== '') {
                    $q->where('credit_company_id', $f['company']);
                }
                if ($f['item'] !== '') {
                    $q->where('item_name', 'like', '%'.$f['item'].'%');
                }
                if ($f['staff'] !== '') {
                    $s = $f['staff'];
                    $q->where(fn ($w) => $w->where('staff_name', 'like', '%'.$s.'%')
                        ->orWhereHas('staff', fn ($u) => $u->where('name', 'like', '%'.$s.'%')));
                }
                if ($f['q'] !== '' || $f['shop'] !== '') {
                    $q->whereHas('customer', function ($cq) use ($f) {
                        if ($f['q'] !== '') {
                            $k = preg_replace('/\s+/u', '', $f['q']);
                            $tel = preg_replace('/\D/', '', $f['q']);
                            $cq->where(function ($w) use ($k, $tel) {
                                $w->whereRaw("REPLACE(REPLACE(name, ' ', ''), '　', '') LIKE ?", ['%'.$k.'%'])
                                    ->orWhereRaw("REPLACE(REPLACE(COALESCE(kana, ''), ' ', ''), '　', '') LIKE ?", ['%'.$k.'%'])
                                    ->orWhereRaw("REPLACE(REPLACE(COALESCE(guardian_name, ''), ' ', ''), '　', '') LIKE ?", ['%'.$k.'%']);
                                if (strlen($tel) >= 3) {
                                    $w->orWhereRaw("REPLACE(COALESCE(phone_number, ''), '-', '') LIKE ?", ['%'.$tel.'%']);
                                }
                            });
                        }
                        if ($f['shop'] === 'none') {
                            $cq->whereNull('shop_id');
                        } elseif ($f['shop'] !== '') {
                            $cq->where('shop_id', $f['shop']);
                        }
                    });
                }
            });
    }

    private function monthlyRow(CreditPayment $p, Carbon $month): array
    {
        return [
            'id' => $p->id,
            'due_month' => $p->due_month->format('Y-m'),
            'amount' => $p->amount,
            'is_paid' => $p->is_paid,
            'is_overdue' => $p->due_month->lt($month),
            'paid_checked_at' => $p->paid_checked_at?->format('Y-m-d H:i'),
            'checker' => $p->checker?->name,
            'contract_id' => $p->contract->id,
            'customer' => $p->contract->customer ? ['id' => $p->contract->customer->id, 'name' => $p->contract->customer->name, 'guardian_name' => $p->contract->customer->guardian_name] : null,
            'company' => $p->contract->company?->name,
            'item_name' => $p->contract->item_name,
            'staff' => $p->contract->staff_label,
            'receipts' => $p->receipts->map->toRow()->values(),
        ] + $p->payState();
    }

    /**
     * 今月の支払確認：1行＝お客様1人（credit-17／18／20／22）。
     * その月の予定と、前の月までの未払いをお客様ごとにまとめ、
     * 遅れのある人を上（遅れの月が多い順 → 遅れの金額が多い順）、すべて支払済の人を下にする。
     */
    private function monthlyPeople(Carbon $month, array $f): array
    {
        $thisMonth = $this->monthlyBase($f)->whereDate('due_month', $month->toDateString())->get();
        $overdue = $this->monthlyBase($f)->whereDate('due_month', '<', $month->toDateString())
            ->where('is_paid', false)->orderBy('due_month')->get();

        $people = $thisMonth->concat($overdue)
            ->groupBy(fn ($p) => $p->contract->customer_id)
            ->map(function ($ps) use ($month) {
                $cu = $ps->first()->contract->customer;
                $rows = $ps->sortBy([fn ($a, $b) => $a->due_month <=> $b->due_month, fn ($a, $b) => $a->id <=> $b->id])
                    ->map(fn ($p) => $this->monthlyRow($p, $month))->values();
                $now = $rows->where('is_overdue', false);
                $late = $rows->where('is_late', true);
                $remaining = (int) $rows->sum('remaining');
                $state = $late->isNotEmpty() ? 'late' : ($remaining > 0 ? 'unpaid' : 'paid');

                return [
                    'customer' => $cu ? [
                        'id' => $cu->id,
                        'name' => $cu->name,
                        'kana' => $cu->kana,
                        'guardian_name' => $cu->guardian_name,
                        'phone_number' => $cu->phone_number,
                        'shop' => $cu->shop?->name,
                    ] : null,
                    'rows' => $rows,
                    'month_total' => (int) $now->sum('amount'),
                    'month_count' => $now->count(),
                    'month_paid_count' => $now->where('is_paid', true)->count(),
                    // 請求額：今月の分＋前の月までの未払いの残り（金額の絞り込みに使う）
                    'bill_total' => (int) $now->sum('amount') + (int) $rows->where('is_overdue', true)->sum('remaining'),
                    'remaining' => $remaining,
                    'late_months' => $late->pluck('due_month')->unique()->count(),
                    'late_amount' => (int) $late->sum('remaining'),
                    'has_memo' => $rows->contains('has_memo', true),
                    'companies' => $rows->pluck('company')->map(fn ($c) => $c ?? '（未定）')->unique()->values(),
                    'staffs' => $rows->pluck('staff')->filter()->unique()->values(),
                    'state' => $state,
                ];
            })
            ->filter(function ($g) use ($f) {
                if ($f['state'] !== '' && $g['state'] !== $f['state'] && ! ($f['state'] === 'unpaid' && $g['state'] === 'late')) {
                    return false;
                }
                if ($f['min'] !== null && $g['bill_total'] < $f['min']) {
                    return false;
                }

                return $f['max'] === null || $g['bill_total'] <= $f['max'];
            })
            ->sort(function ($a, $b) {
                return [($a['state'] === 'paid'), -$a['late_months'], -$a['late_amount'], $a['customer']['kana'] ?: $a['customer']['name'] ?? '']
                    <=> [($b['state'] === 'paid'), -$b['late_months'], -$b['late_amount'], $b['customer']['kana'] ?: $b['customer']['name'] ?? ''];
            })
            ->values();

        return ['people' => $people, 'thisMonth' => $thisMonth, 'overdue' => $overdue];
    }

    public function monthly(Request $request)
    {
        CreditContract::settleAgencyPayments();
        $month = $this->monthlyMonth($request);
        $filters = $this->monthlyFilters($request);
        $data = $this->monthlyPeople($month, $filters);
        $row = fn (CreditPayment $p) => $this->monthlyRow($p, $month);

        return Inertia::render('Admin/Credit/Monthly', [
            'month' => $month->format('Y-m'),
            'people' => $data['people'],
            // 1回分ずつの並び（前からある形。試験と互換のため残す）
            'payments' => $data['thisMonth']
                ->sortBy(fn ($p) => $p->contract->customer->kana ?? $p->contract->customer->name ?? '')
                ->values()->map($row),
            'overdue' => $data['overdue']->map($row)->values(),
            'filters' => $filters,
            'companies' => CreditCompany::query()->where('is_active', true)->where('needs_check', true)->ordered()->get(['id', 'name']),
            'shops' => Shop::query()->orderBy('id')->get(['id', 'name']),
            'today' => now()->toDateString(),
            'receiptMethods' => CreditPaymentReceipt::METHOD_LABELS,
            'canEdit' => $request->user()->canEditCredit(),
        ]);
    }

    /** 今月の支払確認の CSV（画面と同じ条件。1行＝1回分） */
    public function monthlyCsv(Request $request)
    {
        CreditContract::settleAgencyPayments();
        $month = $this->monthlyMonth($request);
        $people = $this->monthlyPeople($month, $this->monthlyFilters($request))['people'];
        $stateLabels = ['late' => '遅れあり', 'unpaid' => '未払いあり', 'paid' => '支払済'];

        return response()->streamDownload(function () use ($people, $stateLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['お客様', 'かな', '保護者', '電話番号', '店舗', 'お客様の状態', '支払月', '支払方法', '商品', '担当', '金額', '入金済', '残り', 'この回の状態', '遅れ', '支払予定日', 'メモ']);
            foreach ($people as $g) {
                foreach ($g['rows'] as $r) {
                    fputcsv($out, [
                        $g['customer']['name'] ?? '', $g['customer']['kana'] ?? '', $g['customer']['guardian_name'] ?? '',
                        $g['customer']['phone_number'] ?? '', $g['customer']['shop'] ?? '', $stateLabels[$g['state']],
                        $r['due_month'], $r['company'], $r['item_name'], $r['staff'],
                        $r['amount'], $r['paid_amount'], $r['remaining'], $r['status_label'],
                        $r['is_late'] ? '遅れ' : '', $r['promised_on'], $r['memo'],
                    ]);
                }
            }
            fclose($out);
        }, '支払確認_'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * まとめて入金済にする（お客様の行のチェック）。
     * 未払いの回ごとに、残りの額を入金日・受け取り方つきで入金として残し、支払済にする。
     */
    public function receiveBulk(Request $request)
    {
        $this->ensureCanEdit($request);

        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:credit_payments,id',
            'received_on' => 'required|date',
            'method' => 'required|in:'.implode(',', array_keys(CreditPaymentReceipt::METHOD_LABELS)),
        ]);

        $count = 0;
        DB::transaction(function () use ($validated, $request, &$count) {
            $payments = CreditPayment::query()->whereIn('id', $validated['ids'])->where('is_paid', false)->lockForUpdate()->get();
            foreach ($payments as $p) {
                if ($p->remaining > 0) {
                    $p->recordReceipt($validated['received_on'], $p->remaining, $validated['method'], null, $request->user());
                } else {
                    $p->update(['is_paid' => true, 'paid_checked_at' => now(), 'paid_checked_by' => $request->user()->id]);
                    $p->contract?->refreshStatus();
                }
                $count++;
            }
        });

        return back()->with('success', $count > 0 ? "{$count} 件を入金済にしました。" : '入金済にする回はありませんでした。');
    }

    /** 支払済チェックを付ける／外す（まとめて） */
    public function markPaid(Request $request)
    {
        $this->ensureCanEdit($request);

        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:credit_payments,id',
            'is_paid' => 'required|boolean',
        ]);

        DB::transaction(function () use ($validated, $request) {
            $payments = CreditPayment::query()->whereIn('id', $validated['ids'])->get();
            foreach ($payments as $p) {
                $p->update([
                    'is_paid' => $validated['is_paid'],
                    'paid_checked_at' => $validated['is_paid'] ? now() : null,
                    'paid_checked_by' => $validated['is_paid'] ? $request->user()->id : null,
                ]);
            }
            CreditContract::query()->whereIn('id', $payments->pluck('credit_contract_id')->unique())
                ->get()->each->refreshStatus();
        });

        return back()->with('success', $validated['is_paid'] ? '支払済にしました。' : '未払いに戻しました。');
    }

    /** 1回分の支払いの入金とメモ（JSON。今月の支払確認のダイアログ用） */
    public function paymentDetail(Request $request, CreditPayment $creditPayment)
    {
        $creditPayment->load(['receipts.creator:id,name', 'memoUpdater:id,name']);

        return response()->json($this->paymentDetailRow($creditPayment));
    }

    /**
     * 入金を記録する（一部入金も可。合計が予定額に届いたら支払済）。
     * spread が付いていれば、まとめて入金として、この契約の古い月の未払いから順に充てる。
     */
    public function storeReceipt(Request $request, CreditPayment $creditPayment)
    {
        $this->ensureCanEdit($request);

        $spread = $request->boolean('spread');
        $contract = $creditPayment->contract;
        $max = $spread
            ? $contract->remainingTotal()
            : max(0, (int) $creditPayment->amount - (int) $creditPayment->paid_amount);
        $validated = $request->validate([
            'received_on' => 'required|date',
            'amount' => 'required|integer|min:1|max:'.$max,
            'method' => 'required|in:'.implode(',', array_keys(CreditPaymentReceipt::METHOD_LABELS)),
            'note' => 'nullable|string|max:255',
        ], [
            'amount.max' => $max <= 0
                ? ($spread ? 'この契約に未払いの回はありません。' : 'この回は入金済みです。')
                : ($spread ? '入金額は契約の残り（¥'.number_format($max).'）までにしてください。' : '入金額は残り（¥'.number_format($max).'）までにしてください。'),
        ]);

        if ($spread) {
            $done = $contract->allocateReceipt(
                $validated['received_on'],
                (int) $validated['amount'],
                $validated['method'],
                $validated['note'] ?? null,
                $request->user(),
            );
            $parts = collect($done)->map(fn ($d) => $d['payment']->due_month->format('n').'月分 ¥'.number_format($d['amount']))->implode('、');

            return $this->paymentResponse($request, $creditPayment->refresh(), '古い月から順に充てました（'.$parts.'）。');
        }

        $creditPayment->recordReceipt(
            $validated['received_on'],
            (int) $validated['amount'],
            $validated['method'],
            $validated['note'] ?? null,
            $request->user(),
        );

        return $this->paymentResponse($request, $creditPayment->refresh(), $creditPayment->is_paid ? '入金を記録し、支払済にしました。' : '入金を記録しました（一部入金）。');
    }

    /** 入金の記録を取り消す */
    public function destroyReceipt(Request $request, CreditPaymentReceipt $creditPaymentReceipt)
    {
        $this->ensureCanEdit($request);

        $payment = $creditPaymentReceipt->payment;
        $payment->removeReceipt($creditPaymentReceipt, $request->user());

        return $this->paymentResponse($request, $payment->refresh(), '入金の記録を取り消しました。');
    }

    /** 繰越メモ（支払予定日・メモ）を残す。両方空にすると消える */
    public function savePromise(Request $request, CreditPayment $creditPayment)
    {
        $this->ensureCanEdit($request);

        $validated = $request->validate([
            'promised_on' => 'nullable|date',
            'memo' => 'nullable|string|max:2000',
        ]);
        $creditPayment->savePromise($validated['promised_on'] ?? null, $validated['memo'] ?? null, $request->user());

        return $this->paymentResponse($request, $creditPayment->refresh(), 'メモを保存しました。');
    }

    private function paymentDetailRow(CreditPayment $p): array
    {
        $p->loadMissing(['receipts.creator:id,name', 'memoUpdater:id,name']);

        return [
            'id' => $p->id,
            'due_month' => $p->due_month->format('Y-m'),
            'amount' => (int) $p->amount,
            'is_paid' => (bool) $p->is_paid,
            'receipts' => $p->receipts->map->toRow()->values(),
            'memo_updated_at' => $p->memo_updated_at?->format('Y-m-d H:i'),
            'memo_updater' => $p->memoUpdater?->name,
            'contract_remaining' => $p->contract ? $p->contract->remainingTotal() : 0,
        ] + $p->payState();
    }

    /** 画面（Inertia）からは元の画面へ戻し、fetch からは JSON を返す */
    private function paymentResponse(Request $request, CreditPayment $p, string $message)
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'payment' => $this->paymentDetailRow($p)]);
        }

        return back()->with('success', $message);
    }

    /** 4. 契約登録フォーム */
    public function create(Request $request)
    {
        $this->ensureCanEdit($request);

        $customer = $request->query('customer_id') ? Customer::query()->find($request->query('customer_id'), ['id', 'name', 'kana']) : null;

        return Inertia::render('Admin/Credit/Form', [
            'contract' => null,
            'customer' => $customer,
            'companies' => $this->companyOptions(),
            'staffs' => $this->staffOptions(),
            'defaultStaffId' => $request->user()->id,
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureCanEdit($request);

        $validated = $request->validate(array_merge($this->contractRules($request), [
            'customer_id' => 'nullable|required_without:new_customer_name|exists:customers,id',
            'new_customer_name' => 'nullable|required_without:customer_id|string|max:255',
            'new_customer_kana' => 'nullable|string|max:255',
        ], $this->scheduleRules()));
        $this->ensureBonusComplete($validated);

        $contract = $this->createContract($validated, $request);

        // 顧客詳細などから画面を移らずに登録するとき（JSON で受け取る）
        if ($request->wantsJson()) {
            return response()->json([
                'contract_id' => $contract->id,
                'customer_id' => $contract->customer_id,
                'message' => '契約を登録しました。',
            ], 201);
        }

        return redirect()->route('admin.credits.edit', $contract)
            ->with('success', '契約を登録しました。月ごとの金額はこの画面で直せます。');
    }

    /**
     * 契約の登録（お客様の新規作成・支払予定の作成まで）。
     * 契約登録の画面からも、顧客詳細からも同じ処理を使う。
     */
    private function createContract(array $validated, Request $request): CreditContract
    {
        return DB::transaction(function () use ($validated, $request) {
            $customerId = $validated['customer_id'] ?? null;
            if (!$customerId) {
                // 新しい顧客。所属店舗は分からないので空のまま（あとで顧客画面から登録）
                $customerId = Customer::create([
                    'name' => trim(preg_replace('/\s+/u', '　', $validated['new_customer_name'])),
                    'kana' => $validated['new_customer_kana'] ?? null,
                ])->id;
            }

            $contract = CreditContract::create(array_merge($this->contractAttributes($validated), [
                'is_provisional' => (bool) ($validated['is_provisional'] ?? false),
                'provisional_note' => ($validated['is_provisional'] ?? false) ? ($validated['provisional_note'] ?? null) : null,
                'customer_id' => $customerId,
                'status' => CreditContract::STATUS_ACTIVE,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]));
            $this->applySchedule($contract, $validated);

            return $contract;
        });
    }

    /** 契約の編集（支払予定の表つき） */
    public function edit(Request $request, CreditContract $creditContract)
    {
        CreditContract::settleAgencyPayments();
        $creditContract->load(['customer:id,name,kana', 'payments.checker:id,name', 'confirmer:id,name']);

        return Inertia::render('Admin/Credit/Form', [
            'contract' => array_merge($creditContract->only([
                'id', 'credit_company_id', 'item_name', 'principal', 'fee', 'staff_user_id', 'staff_name', 'status', 'note', 'source_file',
                'is_provisional', 'provisional_note', 'bonus_months', 'bonus_amount',
            ]), [
                'contract_date' => $creditContract->contract_date?->format('Y-m-d'),
                'confirmed_at' => $creditContract->confirmed_at?->format('Y-m-d H:i'),
                'confirmer' => $creditContract->confirmer?->name,
                'payments' => $creditContract->payments->map(fn ($p) => [
                    'id' => $p->id,
                    'due_month' => $p->due_month->format('Y-m'),
                    'amount' => $p->amount,
                    'is_paid' => $p->is_paid,
                    'checker' => $p->checker?->name,
                    'paid_checked_at' => $p->paid_checked_at?->format('Y-m-d'),
                ] + $p->payState()),
            ]),
            'customer' => $creditContract->customer,
            'companies' => $this->companyOptions(),
            'staffs' => $this->staffOptions(),
            'defaultStaffId' => null,
            'canEdit' => $request->user()->canEditCredit(),
        ]);
    }

    public function update(Request $request, CreditContract $creditContract)
    {
        $this->ensureCanEdit($request);

        $validated = $request->validate(array_merge($this->contractRules($request), [
            'status' => 'required|in:'.implode(',', array_keys(CreditContract::STATUS_LABELS)),
            'payments' => 'array',
            'payments.*.id' => 'required|integer',
            'payments.*.amount' => 'required|integer|min:0',
            'payments.*.is_paid' => 'required|boolean',
        ]));

        DB::transaction(function () use ($validated, $request, $creditContract) {
            $creditContract->update(array_merge(
                $this->contractAttributes($validated),
                $this->provisionalAttributes($creditContract, $validated, $request),
                [
                    'status' => $validated['status'],
                    'updated_by' => $request->user()->id,
                ],
            ));

            $existing = $creditContract->payments()->get()->keyBy('id');
            foreach ($validated['payments'] ?? [] as $row) {
                $p = $existing->get($row['id']);
                if (!$p) {
                    continue;
                }
                $changes = ['amount' => (int) $row['amount']];
                if ((bool) $row['is_paid'] !== $p->is_paid) {
                    $changes['is_paid'] = (bool) $row['is_paid'];
                    $changes['paid_checked_at'] = $row['is_paid'] ? now() : null;
                    $changes['paid_checked_by'] = $row['is_paid'] ? $request->user()->id : null;
                }
                $p->update($changes);
            }
            if ($validated['status'] !== CreditContract::STATUS_CANCELLED) {
                $creditContract->refresh()->refreshStatus();
            }
        });

        $confirmed = $creditContract->wasChanged('is_provisional') && ! $creditContract->is_provisional;

        return back()->with('success', $confirmed ? '保存して、仮登録を外しました。' : '保存しました。');
    }

    /** 予定を作り直す（回数・月額から） */
    public function regenerate(Request $request, CreditContract $creditContract)
    {
        $this->ensureCanEdit($request);

        $validated = $request->validate($this->scheduleRules());
        $this->ensureBonusComplete($validated);

        // 作り直すと予定が消え、入金の記録も一緒に消えてしまうので止める
        if (CreditPaymentReceipt::query()->whereIn('credit_payment_id', $creditContract->payments()->select('id'))->exists()) {
            return back()->withErrors(['regenerate' => '入金の記録がある契約は予定を作り直せません。月ごとの金額を直してください。']);
        }

        DB::transaction(function () use ($validated, $creditContract) {
            $this->applySchedule($creditContract, $validated);
            $creditContract->refreshStatus();
        });

        return back()->with('success', '支払予定を作り直しました。');
    }

    /** 3. 顧客詳細の「クレジット」タブ用（JSON） */
    public function forCustomer(Request $request, Customer $customer)
    {
        CreditContract::settleAgencyPayments();
        $contracts = $this->contractQuery()
            ->with('payments')
            ->where('customer_id', $customer->id)
            ->orderBy('contract_date')
            ->orderBy('id')
            ->get();

        return response()->json([
            'contracts' => $contracts->map(fn ($c) => array_merge($this->contractRow($c), [
                'payments' => $c->payments->map(fn ($p) => [
                    'id' => $p->id,
                    'due_month' => $p->due_month->format('Y-m'),
                    'amount' => $p->amount,
                    'is_paid' => $p->is_paid,
                ] + $p->payState()),
            ])),
            'canEdit' => $canEdit = $request->user()->canEditCredit(),
            // 顧客詳細から画面を移らずに契約を登録するときの選択肢（credit-25。編集できる人だけ）
            'form' => $canEdit ? [
                'customerName' => $customer->name,
                'companies' => $this->companyOptions(),
                'staffs' => $this->staffOptions(),
                'defaultStaffId' => $request->user()->id,
            ] : null,
        ]);
    }

    /**
     * 5. 支払シミュレーション（顧客詳細から開く。保存はしない）。
     * 新しい契約の支払予定を契約登録と同じ計算（CreditSchedule）で作り、
     * 月ごとに「今の支払額（そのお客様の今の契約の合計）＋追加分＝合計」を返す。
     */
    public function simulate(Request $request, Customer $customer)
    {
        $validated = $request->validate([
            'start_month' => 'required|date_format:Y-m',
            'count' => 'required|integer|min:1|max:120',
            // monthly＝月額で入れる／total＝元金と手数料から月額を割り出す
            'mode' => 'nullable|in:monthly,total',
            'monthly_amount' => 'nullable|required_unless:mode,total|integer|min:0',
            'first_amount' => 'nullable|integer|min:0',
            'principal' => 'nullable|required_if:mode,total|integer|min:0',
            'fee' => 'nullable|integer|min:0',
            'bonus_months' => 'nullable|array',
            'bonus_months.*' => 'integer|between:1,12',
            'bonus_amount' => 'nullable|integer|min:0',
        ]);
        $this->ensureBonusComplete($validated);

        $bonusMonths = CreditSchedule::normalizeBonusMonths($validated['bonus_months'] ?? []);
        $bonusAmount = isset($validated['bonus_amount']) ? (int) $validated['bonus_amount'] : null;
        $count = (int) $validated['count'];
        $mode = $validated['mode'] ?? 'monthly';

        if ($mode === 'total') {
            $total = (int) $validated['principal'] + (int) ($validated['fee'] ?? 0);
            $split = CreditSchedule::splitTotal($total, $validated['start_month'], $count, $bonusMonths, $bonusAmount);
            if ($split === null) {
                throw ValidationException::withMessages(['bonus_amount' => 'ボーナスの加算分だけで元金＋手数料を超えています。']);
            }
            $monthly = $split['monthly_amount'];
            $first = $split['first_amount'];
        } else {
            $monthly = (int) $validated['monthly_amount'];
            $first = isset($validated['first_amount']) ? (int) $validated['first_amount'] : null;
        }

        $schedule = CreditSchedule::build($validated['start_month'], $count, $monthly, $first, $bonusMonths, $bonusAmount);
        $from = $schedule[0]['due_month'];
        $to = end($schedule)['due_month'];

        // そのお客様の今の契約（解約・組換を除く）の月ごとの予定額
        $current = CreditPayment::query()
            ->whereHas('contract', fn ($q) => $q->where('customer_id', $customer->id)
                ->where('status', '!=', CreditContract::STATUS_CANCELLED))
            ->whereBetween('due_month', [$from, $to])
            ->get(['due_month', 'amount'])
            ->groupBy(fn ($p) => $p->due_month->format('Y-m'))
            ->map(fn ($g) => (int) $g->sum('amount'));

        $rows = array_map(function ($r) use ($current) {
            $ym = substr($r['due_month'], 0, 7);
            $now = (int) ($current[$ym] ?? 0);

            return [
                'month' => $ym,
                'current' => $now,
                'added' => $r['amount'],
                'total' => $now + $r['amount'],
                'is_bonus' => $r['is_bonus'],
            ];
        }, $schedule);

        return response()->json([
            'monthly_amount' => $monthly,
            'first_amount' => $first,
            'bonus_months' => $bonusMonths,
            'bonus_amount' => $bonusAmount,
            'rows' => $rows,
            'added_total' => array_sum(array_column($rows, 'added')),
            'max_total' => max(array_column($rows, 'total')),
            'end_month' => substr($to, 0, 7),
        ]);
    }

    /** 支払予定の作り方（契約登録・作り直しで共通） */
    private function scheduleRules(): array
    {
        return [
            'start_month' => 'required|date_format:Y-m',
            'count' => 'required|integer|min:1|max:120',
            'monthly_amount' => 'required|integer|min:0',
            'first_amount' => 'nullable|integer|min:0',
            'bonus_months' => 'nullable|array',
            'bonus_months.*' => 'integer|between:1,12',
            'bonus_amount' => 'nullable|integer|min:0',
        ];
    }

    /** ボーナス月と加算額は両方そろって意味がある。片方だけなら入力の漏れとして知らせる */
    private function ensureBonusComplete(array $v): void
    {
        $months = CreditSchedule::normalizeBonusMonths($v['bonus_months'] ?? []);
        $amount = (int) ($v['bonus_amount'] ?? 0);
        if ($months && $amount <= 0) {
            throw ValidationException::withMessages(['bonus_amount' => 'ボーナス時の加算額を入れてください。']);
        }
        if (! $months && $amount > 0) {
            throw ValidationException::withMessages(['bonus_months' => 'ボーナス月を選んでください。']);
        }
    }

    private function applySchedule(CreditContract $contract, array $v): void
    {
        $contract->regenerateSchedule(
            $v['start_month'].'-01',
            (int) $v['count'],
            (int) $v['monthly_amount'],
            isset($v['first_amount']) ? (int) $v['first_amount'] : null,
            CreditSchedule::normalizeBonusMonths($v['bonus_months'] ?? []),
            isset($v['bonus_amount']) ? (int) $v['bonus_amount'] : null,
        );
    }

    /** 仮登録（確認中）の契約は信販会社が未定のままでも保存できる */
    private function contractRules(Request $request): array
    {
        return [
            'credit_company_id' => ($request->boolean('is_provisional') ? 'nullable' : 'required').'|exists:credit_companies,id',
            'is_provisional' => 'nullable|boolean',
            'provisional_note' => 'nullable|string|max:2000',
            'contract_date' => 'nullable|date',
            'item_name' => 'nullable|string|max:255',
            'principal' => 'required|integer|min:0',
            'fee' => 'nullable|integer|min:0',
            'staff_user_id' => 'nullable|exists:users,id',
            'note' => 'nullable|string|max:2000',
        ];
    }

    private function contractAttributes(array $v): array
    {
        return [
            'credit_company_id' => $v['credit_company_id'] ?? null,
            'contract_date' => $v['contract_date'] ?? null,
            'item_name' => $v['item_name'] ?? null,
            'principal' => (int) $v['principal'],
            'fee' => isset($v['fee']) ? (int) $v['fee'] : null,
            'staff_user_id' => $v['staff_user_id'] ?? null,
            'note' => $v['note'] ?? null,
        ];
    }

    /**
     * 仮登録の付け外し。外したときは確認した人・日時を残し、付け直したら消す。
     * 古い画面などで is_provisional が送られてこなければ今の状態のまま。
     */
    private function provisionalAttributes(CreditContract $c, array $v, Request $request): array
    {
        if (! array_key_exists('is_provisional', $v) || $v['is_provisional'] === null) {
            return [];
        }
        $next = (bool) $v['is_provisional'];
        $attrs = ['is_provisional' => $next, 'provisional_note' => $v['provisional_note'] ?? $c->provisional_note];
        if ($c->is_provisional && ! $next) {
            $attrs['confirmed_at'] = now();
            $attrs['confirmed_by'] = $request->user()->id;
        } elseif (! $c->is_provisional && $next) {
            $attrs['confirmed_at'] = null;
            $attrs['confirmed_by'] = null;
        }

        return $attrs;
    }
}
