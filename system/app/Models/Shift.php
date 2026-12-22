<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $fillable = [
        'number', 'user_id', 'branch_id', 'cash_account_id', 'status', 'opened_at', 'closed_at', 'close_date', 'expected_cash', 'counted_cash',
        'difference', 'shortage_to', 'commission', 'summary', 'notes', 'journal_entry_id', 'closed_by',
        'opening_cash', 'declared_cash', 'submitted_at', 'transferred', 'float_left', 'revenue_account_id',
        'usd_account_id', 'opening_usd', 'declared_usd', 'expected_usd', 'counted_usd', 'difference_usd', 'transferred_usd', 'difference_usd_base',
    ];

    public const STATUSES = ['open' => ['مفتوحة', 'success'], 'submitted' => ['بانتظار إقفال المحاسب', 'warning'], 'closed' => ['مقفلة', 'secondary']];

    protected $casts = [
        'opened_at' => 'datetime', 'closed_at' => 'datetime', 'close_date' => 'date', 'expected_cash' => 'decimal:3', 'counted_cash' => 'decimal:3',
        'difference' => 'decimal:3', 'commission' => 'decimal:3', 'summary' => 'array',
        'opening_cash' => 'decimal:3', 'declared_cash' => 'decimal:3', 'submitted_at' => 'datetime', 'transferred' => 'decimal:3', 'float_left' => 'decimal:3',
        'opening_usd' => 'decimal:3', 'declared_usd' => 'decimal:3', 'expected_usd' => 'decimal:3', 'counted_usd' => 'decimal:3',
        'difference_usd' => 'decimal:3', 'transferred_usd' => 'decimal:3', 'difference_usd_base' => 'decimal:3',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    /** خزينة الدولار للكاشير (تُربط بالوردية عند أول بيع نقدي بالدولار) */
    public function usdAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'usd_account_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SalesInvoice::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(ShiftCommission::class);
    }

    public function revenueAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'revenue_account_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** مفتوحة أو مسلّمة ولم يقفلها المحاسب بعد */
    public function isPending(): bool
    {
        return in_array($this->status, ['open', 'submitted'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }

    /** يوم العمل يبدأ الساعة 5 فجراً: البيع بعد منتصف الليل يبقى في وردية المساء */
    public const DAY_STARTS_AT = 5;

    public static function businessDate(\DateTimeInterface $at): string
    {
        return \Illuminate\Support\Carbon::instance($at)->subHours(self::DAY_STARTS_AT)->toDateString();
    }

    /** وردية مفتوحة من يوم عمل سابق (نسي الموظف تسليمها) */
    public function isStale(): bool
    {
        return $this->isOpen() && $this->opened_at && self::businessDate($this->opened_at) < self::businessDate(now());
    }

    /** عدد أيام العمل منذ فتح الوردية */
    public function openDays(): int
    {
        return $this->opened_at ? (int) \Illuminate\Support\Carbon::parse(self::businessDate($this->opened_at))->diffInDays(\Illuminate\Support\Carbon::parse(self::businessDate(now()))) : 0;
    }

    public static function openFor(User $user): ?self
    {
        return static::where('user_id', $user->id)->where('status', 'open')->latest('id')->first();
    }
}
