<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 1回分の支払いに対する入金（一部入金も1件ずつ残す） */
class CreditPaymentReceipt extends Model
{
    public const METHOD_TRANSFER = 'transfer';
    public const METHOD_COUNTER = 'counter';

    public const METHOD_LABELS = [
        self::METHOD_TRANSFER => '振込',
        self::METHOD_COUNTER => '窓口',
    ];

    protected $fillable = ['credit_payment_id', 'received_on', 'amount', 'method', 'note', 'created_by'];

    protected $casts = [
        'received_on' => 'date:Y-m-d',
        'amount' => 'integer',
    ];

    public function payment()
    {
        return $this->belongsTo(CreditPayment::class, 'credit_payment_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHOD_LABELS[$this->method] ?? $this->method;
    }

    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'received_on' => $this->received_on?->format('Y-m-d'),
            'amount' => $this->amount,
            'method' => $this->method,
            'method_label' => $this->method_label,
            'note' => $this->note,
            'creator' => $this->creator?->name,
        ];
    }
}
