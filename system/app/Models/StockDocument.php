<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockDocument extends Model
{
    public const TYPES = [
        'opening' => ['أرصدة افتتاحية للمخزون', 'OB'],
        'adjustment' => ['تسوية مخزون (جرد)', 'ADJ'],
        'transfer' => ['نقل بضاعة بين المستودعات', 'TR'],
        'damage' => ['إتلاف مخزون (بضاعة تالفة)', 'DMG'],
    ];

    protected $fillable = [
        'number', 'type', 'doc_date', 'warehouse_id', 'to_warehouse_id', 'branch_id', 'notes',
        'total_cost', 'surplus_cost', 'shortage_cost', 'journal_entry_id', 'created_by',
    ];

    protected $casts = ['doc_date' => 'date', 'total_cost' => 'decimal:3', 'surplus_cost' => 'decimal:3', 'shortage_cost' => 'decimal:3'];

    public function lines(): HasMany
    {
        return $this->hasMany(StockDocumentLine::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type][0] ?? $this->type;
    }
}
