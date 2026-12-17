<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** شراء الدولار من الصراف: دفع الدينار (وسيط شراء العملة) ثم استلام الدولار في الخزنة */
class CurrencyExchange extends Model
{
    public const STATUSES = ['pending' => 'بانتظار استلام الدولار', 'received' => 'مستلم'];

    protected $fillable = ['number', 'exchange_date', 'exchanger', 'pay_account_id', 'safe_account_id', 'lyd_amount', 'usd_amount', 'rate', 'status', 'received_date', 'usd_received', 'branch_id', 'pay_entry_id', 'receive_entry_id', 'notes', 'created_by'];

    protected $casts = ['exchange_date' => 'date', 'received_date' => 'date', 'lyd_amount' => 'decimal:3', 'usd_amount' => 'decimal:3', 'usd_received' => 'decimal:3', 'rate' => 'decimal:4'];

    public function payAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'pay_account_id');
    }

    public function safeAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'safe_account_id');
    }

    public function payEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'pay_entry_id');
    }

    public function receiveEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'receive_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
