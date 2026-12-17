<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** قاعدة عمولة البيع اليومية: على مبيعات أقسام محددة عند بلوغ هدف يومي */
class CommissionRule extends Model
{
    public const BASES = ['all' => 'على كل مبيعات القسم عند بلوغ الهدف', 'excess' => 'على ما زاد عن الهدف فقط'];

    protected $fillable = ['name', 'category_ids', 'daily_target', 'rate', 'basis', 'is_active'];

    protected $casts = ['category_ids' => 'array', 'daily_target' => 'decimal:3', 'rate' => 'decimal:2', 'is_active' => 'boolean'];

    protected $attributes = ['is_active' => true, 'basis' => 'all'];

    public function categoryNames(): string
    {
        return ItemCategory::whereIn('id', $this->category_ids ?? [])->pluck('name')->join('، ');
    }
}
