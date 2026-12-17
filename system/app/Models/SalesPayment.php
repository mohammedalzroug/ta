<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesPayment extends Model
{
    public $timestamps = false;

    protected $fillable = ['sales_invoice_id', 'method', 'account_id', 'reference', 'amount', 'amount_base'];

    protected $casts = ['amount' => 'decimal:3', 'amount_base' => 'decimal:3'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** عنوان المرجع: رقم التفويض للبطاقة، والمصرف للتحويل */
    public const REFERENCE_LABELS = ['card' => 'رقم التفويض', 'transfer' => 'المصرف المحوِّل'];

    public function referenceText(): ?string
    {
        return $this->reference ? (self::REFERENCE_LABELS[$this->method] ?? 'مرجع').': '.$this->reference : null;
    }

    public function methodLabel(): string
    {
        return SalesInvoice::METHODS[$this->method] ?? $this->method;
    }
}
