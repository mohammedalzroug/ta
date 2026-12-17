<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesPayment extends Model
{
    public $timestamps = false;

    protected $fillable = ['sales_invoice_id', 'method', 'account_id', 'amount', 'amount_base'];

    protected $casts = ['amount' => 'decimal:3', 'amount_base' => 'decimal:3'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function methodLabel(): string
    {
        return SalesInvoice::METHODS[$this->method] ?? $this->method;
    }
}
