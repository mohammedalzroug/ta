<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سطر خدمة في فاتورة البيع: تركيب، صيانة بدون قطع، برمجة */
class SalesInvoiceService extends Model
{
    public $timestamps = false;

    /** [النوع => [الاسم, مفتاح حساب الإيراد, له نسبة فني؟]] */
    public const TYPES = [
        'installation' => ['تركيب', 'rev_installation', true],
        'maintenance' => ['صيانة', 'rev_maintenance', true],
        'software' => ['برمجة / سوفتوير', 'rev_software', false],
    ];

    protected $fillable = ['sales_invoice_id', 'service_type', 'description', 'amount', 'net_total', 'employee_id', 'share_rate', 'share_amount', 'share_paid'];

    protected $casts = ['amount' => 'decimal:3', 'net_total' => 'decimal:3', 'share_rate' => 'decimal:2', 'share_amount' => 'decimal:3', 'share_paid' => 'boolean'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->service_type][0] ?? $this->service_type;
    }
}
