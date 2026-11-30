<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * 1回分（1か月分）の支払予定。
 *  - 状態：支払済（is_paid）／一部入金（入金はあるが足りない）／未払い
 *  - 入金は credit_payment_receipts に1件ずつ残し、合計を paid_amount に入れておく
 *  - 繰越メモ：支払予定日（promised_on）とメモ。予定日までは遅れ（赤）にしない
 */
class CreditPayment extends Model
{
    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_PAID = 'paid';

    public const STATUS_LABELS = [
        self::STATUS_UNPAID => '未払い',
        self::STATUS_PARTIAL => '一部入金',
        self::STATUS_PAID => '支払済',
    ];

    protected $fillable = [
        'credit_contract_id', 'due_month', 'amount', 'is_paid', 'paid_amount', 'paid_checked_at', 'paid_checked_by', 'note',
        'promised_on', 'memo', 'memo_updated_at', 'memo_updated_by',
    ];

    protected $casts = [
        'due_month' => 'date:Y-m-d',
        'amount' => 'integer',
        'is_paid' => 'boolean',
        'paid_amount' => 'integer',
        'paid_checked_at' => 'datetime',
        'promised_on' => 'date:Y-m-d',
        'memo_updated_at' => 'datetime',
    ];

    public function contract()
    {
        return $this->belongsTo(CreditContract::class, 'credit_contract_id');
    }

    public function checker()
    {
        return $this->belongsTo(User::class, 'paid_checked_by');
    }

    public function receipts()
    {
        return $this->hasMany(CreditPaymentReceipt::class)->orderBy('received_on')->orderBy('id');
    }

    public function memoUpdater()
    {
        return $this->belongsTo(User::class, 'memo_updated_by');
    }

    /* ---------- 状態 ---------- */

    public function getStatusAttribute(): string
    {
        if ($this->is_paid) {
            return self::STATUS_PAID;
        }

        return (int) $this->paid_amount > 0 ? self::STATUS_PARTIAL : self::STATUS_UNPAID;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status];
    }

    /** まだ受け取っていない額（支払済なら 0） */
    public function getRemainingAttribute(): int
    {
        return $this->is_paid ? 0 : max(0, (int) $this->amount - (int) $this->paid_amount);
    }

    /** メモか支払予定日がある回（一覧で印を出す） */
    public function getHasMemoAttribute(): bool
    {
        return $this->promised_on !== null || trim((string) $this->memo) !== '';
    }

    /**
     * 遅れ（赤）か。
     *  - 支払予定日があれば：予定日を過ぎても払われていなければ遅れ（予定日までは遅れにしない）
     *  - なければ：その月が過ぎても払われていなければ遅れ
     */
    public function isLate(?Carbon $today = null): bool
    {
        if ($this->is_paid) {
            return false;
        }
        $today = ($today ?? now())->copy()->startOfDay();
        if ($this->promised_on) {
            return $this->promised_on->copy()->startOfDay()->lt($today);
        }

        return $this->due_month->copy()->startOfMonth()->lt($today->copy()->startOfMonth());
    }

    /** 遅れ（isLate と同じ条件）の回だけ */
    public function scopeLate(Builder $q, ?Carbon $today = null): Builder
    {
        $today = ($today ?? now())->copy()->startOfDay();

        return $q->where('is_paid', false)->where(function ($w) use ($today) {
            $w->where(fn ($p) => $p->whereNotNull('promised_on')->where('promised_on', '<', $today->toDateString()))
                ->orWhere(fn ($p) => $p->whereNull('promised_on')->where('due_month', '<', $today->copy()->startOfMonth()->toDateString()));
        });
    }

    /** 繰越メモ（支払予定日かメモ）のある回だけ */
    public function scopeWithMemo(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->whereNotNull('promised_on')->orWhere(fn ($m) => $m->whereNotNull('memo')->where('memo', '!=', '')));
    }

    /* ---------- 入金の記録 ---------- */

    /**
     * 入金を1件残す。入金の合計が予定額に届いたら支払済にする。
     */
    public function recordReceipt(string $receivedOn, int $amount, string $method, ?string $note, ?User $by): CreditPaymentReceipt
    {
        return DB::transaction(function () use ($receivedOn, $amount, $method, $note, $by) {
            $receipt = $this->receipts()->create([
                'received_on' => $receivedOn,
                'amount' => $amount,
                'method' => $method,
                'note' => $note,
                'created_by' => $by?->id,
            ]);
            $this->syncFromReceipts($by);

            return $receipt;
        });
    }

    /** 入金を取り消す（記録の誤りの直し） */
    public function removeReceipt(CreditPaymentReceipt $receipt, ?User $by): void
    {
        DB::transaction(function () use ($receipt, $by) {
            $receipt->delete();
            $this->syncFromReceipts($by);
        });
    }

    /**
     * 入金の合計を paid_amount に入れ直し、状態をそろえる。
     *  - 合計が予定額に届いた → 支払済（まだなら、確かめた人・日時も残す）
     *  - 入金の取り消しで届かなくなった（入金で支払済になっていた） → 未払い／一部入金に戻す
     *  - 入金なしで「支払済にする」を押した回は、入金の記録だけでは未払いに戻さない
     */
    public function syncFromReceipts(?User $by = null): void
    {
        $wasCovered = (int) $this->getOriginal('paid_amount') >= (int) $this->amount && (int) $this->getOriginal('paid_amount') > 0;
        $sum = (int) $this->receipts()->sum('amount');
        $covered = $sum >= (int) $this->amount && $sum > 0;

        $changes = ['paid_amount' => $sum];
        if ($covered && ! $this->is_paid) {
            $changes += ['is_paid' => true, 'paid_checked_at' => now(), 'paid_checked_by' => $by?->id];
        } elseif (! $covered && $wasCovered && $this->is_paid) {
            $changes += ['is_paid' => false, 'paid_checked_at' => null, 'paid_checked_by' => null];
        }
        $this->update($changes);
        $this->contract?->refreshStatus();
    }

    /* ---------- 繰越メモ ---------- */

    public function savePromise(?string $promisedOn, ?string $memo, ?User $by): void
    {
        $memo = $memo !== null ? trim($memo) : null;
        $this->update([
            'promised_on' => $promisedOn ?: null,
            'memo' => $memo === '' ? null : $memo,
            'memo_updated_at' => now(),
            'memo_updated_by' => $by?->id,
        ]);
    }

    /** 画面に渡す入金・繰越メモまわりの項目 */
    public function payState(?Carbon $today = null): array
    {
        return [
            'status' => $this->status,
            'status_label' => $this->status_label,
            'paid_amount' => (int) $this->paid_amount,
            'remaining' => $this->remaining,
            'promised_on' => $this->promised_on?->format('Y-m-d'),
            'memo' => $this->memo,
            'has_memo' => $this->has_memo,
            'is_late' => $this->isLate($today),
        ];
    }
}
