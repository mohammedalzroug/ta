<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'branch_id', 'action', 'subject_type', 'subject_id', 'description', 'data', 'ip'];

    protected $casts = ['data' => 'array', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public static function record(string $action, string $description, ?Model $subject = null, array $data = []): self
    {
        $user = auth()->user();

        return static::create([
            'user_id' => $user?->id,
            'branch_id' => $user?->branch_id,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'data' => $data ?: null,
            'ip' => request()?->ip(),
        ]);
    }
}
