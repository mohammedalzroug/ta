<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchasePayment extends Model
{
    public const METHODS = ['cash' => 'نقداً', 'card' => 'بطاقة', 'transfer' => 'تحويل مصرفي', 'custody' => 'من عهدة'];

    protected $fillable = ['purchase_invoice_id', 'method', 'account_id', 'amount', 'reference'];

    protected $casts = ['amount' => 'decimal:3'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }
}
