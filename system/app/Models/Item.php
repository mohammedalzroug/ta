<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    protected $fillable = [
        'code', 'name', 'category_id', 'barcode', 'unit', 'sale_price', 'wholesale_price', 'min_qty',
        'is_spare_part', 'track_imei', 'image', 'last_cost', 'is_active', 'description', 'price_rate', 'cost_rate', 'web_visible', 'warranty_period', 'warranty_unit',
    ];

    protected $casts = [
        'sale_price' => 'decimal:3',
        'wholesale_price' => 'decimal:3',
        'last_cost' => 'decimal:3',
        'price_rate' => 'decimal:4', 'cost_rate' => 'decimal:4',
        'is_spare_part' => 'boolean',
        'track_imei' => 'boolean',
        'is_active' => 'boolean',
        'web_visible' => 'boolean',
        'warranty_period' => 'integer',
    ];

    public const WARRANTY_UNITS = ['day' => ['يوم', 'أيام'], 'month' => ['شهر', 'أشهر'], 'year' => ['سنة', 'سنوات']];

    public function hasWarranty(): bool
    {
        return (int) $this->warranty_period > 0;
    }

    /** «12 شهر»، «7 أيام» */
    public function warrantyLabel(): ?string
    {
        if (! $this->hasWarranty()) {
            return null;
        }
        $n = (int) $this->warranty_period;
        [$one, $many] = self::WARRANTY_UNITS[$this->warranty_unit] ?? self::WARRANTY_UNITS['month'];

        return $n.' '.($n >= 3 && $n <= 10 ? $many : $one);
    }

    /** آخر يوم في الضمان لصنف بيع في التاريخ المعطى */
    public function warrantyEnd(\DateTimeInterface|string $sold): \Illuminate\Support\Carbon
    {
        $d = \Illuminate\Support\Carbon::parse($sold)->startOfDay();
        $n = (int) $this->warranty_period;

        return match ($this->warranty_unit) {
            'day' => $d->addDays($n),
            'year' => $d->addYearsNoOverflow($n),
            default => $d->addMonthsNoOverflow($n),
        };
    }

    protected $attributes = ['web_visible' => true, 'is_active' => true, 'unit' => 'قطعة', 'min_qty' => 0];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ItemBarcode::class);
    }

    /** كل باركودات الصنف: الرئيسي ثم الإضافية */
    public function allBarcodes(): array
    {
        return array_values(array_filter(array_merge([$this->barcode], $this->barcodes->pluck('barcode')->all())));
    }

    /** الصنف صاحب الباركود (الرئيسي أو الإضافي) */
    public static function findByBarcode(string $code): ?self
    {
        return static::where('barcode', $code)->first()
            ?? static::whereKey(ItemBarcode::where('barcode', $code)->value('item_id'))->first();
    }

    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function imageUrl(): ?string
    {
        return $this->image ? asset('uploads/items/'.$this->image) : null;
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
            ->orWhere('code', $term)->orWhere('barcode', $term)
            ->orWhereIn('id', ItemBarcode::select('item_id')->where('barcode', $term)));
    }

    public static function nextCode(): string
    {
        $max = static::query()->where('code', 'like', 'P%')->pluck('code')
            ->map(fn ($c) => (int) substr($c, 1))->max() ?? 0;

        return 'P'.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    /** البحث بالكود أو الباركود الأساسي أو أحد الباركودات الإضافية */
    public static function findByCode(string $term): ?self
    {
        $term = trim($term);
        if ($term === '') {
            return null;
        }

        return static::where('code', $term)->orWhere('barcode', $term)
            ->orWhereIn('id', ItemBarcode::select('item_id')->where('barcode', $term))->first();
    }
}
