<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Warehouse extends Model
{
    protected $fillable = ['code', 'name', 'branch_id', 'is_default', 'is_active'];

    protected $casts = ['is_default' => 'boolean', 'is_active' => 'boolean'];

    protected $attributes = ['is_active' => true, 'is_default' => false];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** المستودعات العاملة: النشطة، والافتراضي لكل فرع فقط إذا لم يُفعَّل تعدد المستودعات */
    public function scopeActive($q)
    {
        return $q->where('is_active', true)->when(! static::multiEnabled(), fn ($w) => $w->where('is_default', true));
    }

    /** إعداد «أكثر من مستودع في الفرع» — الافتراضي مستودع واحد لكل فرع */
    public static function multiEnabled(): bool
    {
        return (bool) Setting::get('multi_warehouse', '0');
    }

    /** المستودعات التي يحق للمستخدم العمل عليها */
    public function scopeAllowedFor($q, User $user)
    {
        $ids = $user->allowedBranchIds();

        return $q->when($ids, fn ($w) => $w->whereIn('branch_id', $ids));
    }

    /** مستودع افتراضي لكل فرع */
    public static function ensureDefaultFor(Branch $branch): self
    {
        return static::firstOrCreate(
            ['branch_id' => $branch->id, 'is_default' => true],
            ['code' => 'W'.$branch->code, 'name' => 'مستودع '.$branch->name]
        );
    }
}
