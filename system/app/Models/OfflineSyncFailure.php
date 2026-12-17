<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** فاتورة بيع حُفظت على الجهاز دون إنترنت وتعذر ترحيلها عند المزامنة (للمراجعة) */
class OfflineSyncFailure extends Model
{
    protected $fillable = ['client_uuid', 'user_id', 'payload', 'error', 'resolved_at'];

    protected $casts = ['payload' => 'array', 'resolved_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
