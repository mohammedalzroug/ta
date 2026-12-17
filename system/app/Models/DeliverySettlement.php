<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliverySettlement extends Model
{
    protected $fillable = ['number', 'settle_date', 'delivery_company_id', 'account_id', 'gross', 'fee', 'net', 'notes', 'journal_entry_id', 'created_by'];

    protected $casts = ['settle_date' => 'date', 'gross' => 'decimal:3', 'fee' => 'decimal:3', 'net' => 'decimal:3'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(DeliveryCompany::class, 'delivery_company_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
