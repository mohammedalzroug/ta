<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    public const TYPES = [
        'asset' => 'الأصول',
        'liability' => 'الالتزامات',
        'equity' => 'حقوق الملكية',
        'revenue' => 'الإيرادات',
        'expense' => 'المصروفات',
    ];

    protected $fillable = [
        'code', 'name', 'parent_id', 'type', 'is_group', 'level', 'currency_code', 'branch_id',
        'system_key', 'is_system', 'allow_manual', 'is_active', 'description',
    ];

    protected $casts = [
        'is_group' => 'boolean',
        'is_system' => 'boolean',
        'allow_manual' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Account::class, 'parent_id')->orderBy('code');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public static function bySystemKey(string $key): self
    {
        return static::query()->where('system_key', $key)->firstOrFail();
    }

    /** الحسابات ذات الطبيعة المدينة: الأصول والمصروفات */
    public function isDebitNature(): bool
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }

    public function isForeign(): bool
    {
        return $this->currency_code !== null && $this->currency_code !== Currency::BASE;
    }

    public function currency(): string
    {
        return $this->currency_code ?: Currency::BASE;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function fullName(): string
    {
        return $this->code.' — '.$this->name;
    }

    public function hasTransactions(): bool
    {
        return $this->lines()->exists();
    }

    /** معرفات هذا الحساب وكل الحسابات تحته */
    public function descendantIds(?Collection $all = null): array
    {
        $all ??= static::query()->get(['id', 'parent_id']);
        $byParent = $all->groupBy('parent_id');
        $ids = [$this->id];
        $stack = [$this->id];
        while ($stack) {
            $id = array_pop($stack);
            foreach ($byParent->get($id, []) as $child) {
                $ids[] = $child->id;
                $stack[] = $child->id;
            }
        }

        return $ids;
    }

    /** الحسابات التي يمكن الترحيل عليها (غير التجميعية والنشطة) */
    public function scopePostable($q)
    {
        return $q->where('is_group', false)->where('is_active', true);
    }
}
