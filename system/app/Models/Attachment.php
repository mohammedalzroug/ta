<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Attachment extends Model
{
    protected $fillable = ['attachable_type', 'attachable_id', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];

    /**
     * أنواع المستندات التي تقبل مرفقات: [الصنف، صلاحية العرض، صلاحيات الإرفاق (أي منها)]
     */
    public const TYPES = [
        'purchase' => [PurchaseInvoice::class, ['purchases.view'], ['purchases.local', 'purchases.import']],
        'voucher' => [Voucher::class, ['vouchers.view'], ['vouchers.payment', 'vouchers.receipt', 'vouchers.transfer']],
        'journal' => [JournalEntry::class, ['journal.view', 'custody.manage'], ['journal.create', 'custody.manage']],
    ];

    public const MAX_PER_DOCUMENT = 10;

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1).' ميجا' : max(1, (int) round($this->size / 1024)).' كيلوبايت';
    }

    public static function typeOf(Model $m): ?string
    {
        foreach (self::TYPES as $k => [$class]) {
            if ($m instanceof $class) {
                return $k;
            }
        }

        return null;
    }
}
