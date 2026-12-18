<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'username', 'email', 'phone', 'password', 'role_id', 'branch_id', 'is_active', 'last_login_at', 'cash_account_id',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['is_active' => true];

    private ?array $permissionCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function employee(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Employee::class)->where('is_active', true);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isAdmin(): bool
    {
        return (bool) $this->role?->isAdmin();
    }

    public function hasPermission(string $key): bool
    {
        if (! $this->is_active || ! $this->role) {
            return false;
        }
        if ($this->isAdmin()) {
            return true;
        }
        $this->permissionCache ??= $this->role->permissions()->pluck('key')->all();

        return in_array($key, $this->permissionCache, true);
    }

    /** المستخدم بدون فرع محدد، أو بصلاحية رؤية كل الفروع */
    public function canAccessAllBranches(): bool
    {
        return $this->branch_id === null || $this->hasPermission('branches.all');
    }

    /** @return int[]|null null = كل الفروع */
    public function allowedBranchIds(): ?array
    {
        return $this->canAccessAllBranches() ? null : [$this->branch_id];
    }
}
