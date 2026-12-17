<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * تعريف طابعة: نوعها ومقاس الورق، والمستندات التي تُطبع عليها، والفرع.
 * المتصفح لا يختار الطابعة بنفسه؛ هذا التعريف يضبط مقاس الصفحة واسم الطابعة المقترح،
 * والاختيار الفعلي يكون من نافذة الطباعة (أو تُضبط كطابعة افتراضية في الجهاز).
 */
class Printer extends Model
{
    public const TYPES = [
        'receipt80' => 'إيصالات حرارية 80 مم',
        'receipt58' => 'إيصالات حرارية 58 مم',
        'a4' => 'طابعة عادية A4',
        'label' => 'طابعة ملصقات باركود',
    ];

    public const DOCUMENTS = [
        'receipt' => 'إيصال نقطة البيع',
        'invoice' => 'الفواتير والسندات A4',
        'labels' => 'ملصقات الباركود',
    ];

    protected $fillable = ['name', 'type', 'label_width', 'label_height', 'documents', 'branch_id', 'is_active', 'notes'];

    protected $casts = ['documents' => 'array', 'is_active' => 'boolean'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** الطابعة المعرفة لمستند في فرع (طابعة الفرع أولاً ثم العامة) */
    public static function for(string $document, ?int $branchId = null): ?self
    {
        return static::where('is_active', true)->get()
            ->filter(fn ($p) => in_array($document, $p->documents ?? [], true) && ($p->branch_id === null || $p->branch_id === $branchId))
            ->sortBy(fn ($p) => $p->branch_id === null ? 1 : 0)->first();
    }

    /** عرض الورق بالمليمتر للإيصال */
    public function paperWidth(): int
    {
        return $this->type === 'receipt58' ? 58 : 80;
    }
}
