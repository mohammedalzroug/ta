<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FxRevaluation extends Model
{
    protected $fillable = ['number', 'reval_date', 'rate', 'gain', 'loss', 'lines', 'journal_entry_id', 'created_by'];

    protected $casts = ['reval_date' => 'date', 'rate' => 'decimal:4', 'gain' => 'decimal:3', 'loss' => 'decimal:3', 'lines' => 'array'];

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
