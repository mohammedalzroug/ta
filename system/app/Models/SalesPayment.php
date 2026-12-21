<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesPayment extends Model
{
    public $timestamps = false;

    protected $fillable = ['sales_invoice_id', 'method', 'account_id', 'reference', 'amount', 'amount_base', 'fx_amount', 'fx_rate', 'machine_branch_id'];

    protected $casts = ['amount' => 'decimal:3', 'amount_base' => 'decimal:3', 'fx_amount' => 'decimal:3', 'fx_rate' => 'decimal:4'];

    /** فرع ماكينة البطاقة إن كانت ماكينة فرع آخر */
    public function machineBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'machine_branch_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** عنوان المرجع: رقم التفويض للبطاقة، والمصرف للتحويل */
    public const REFERENCE_LABELS = ['card' => 'رقم التفويض', 'transfer' => 'المصرف المحوِّل'];

    /** الدولار المقبوض في فاتورة بالدينار: «160.00 $ × 7.32» */
    public function fxText(): ?string
    {
        return $this->method === 'usd' && $this->fx_amount !== null
            ? number_format((float) $this->fx_amount, 2).' $ × '.rtrim(rtrim((string) $this->fx_rate, '0'), '.') : null;
    }

    public function referenceText(): ?string
    {
        return $this->reference ? (self::REFERENCE_LABELS[$this->method] ?? 'مرجع').': '.$this->reference : null;
    }

    public function methodLabel(): string
    {
        return SalesInvoice::METHODS[$this->method] ?? $this->method;
    }
}
