<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepreciationRun extends Model
{
    protected $fillable = ['number', 'run_date', 'total', 'lines', 'journal_entry_id', 'created_by'];

    protected $casts = ['run_date' => 'date', 'total' => 'decimal:3', 'lines' => 'array'];

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
