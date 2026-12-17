<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use App\Services\Accounting\AccountService;

/**
 * خزينة لكل كاشير/موظف مبيعات، وخزينة إيرادات لكل فرع.
 * - خزينة المستخدم: حساب تحت «الصندوق — دينار» مربوط بالمستخدم (users.cash_account_id).
 *   كل مبيعاته النقدية بالدينار تدخلها، وتُفرَّغ عند إقفال الوردية إلى خزينة الإيرادات.
 * - خزينة الإيرادات: تتجمع فيها إيرادات اليوم من كل الورديات.
 */
class CashBoxService
{
    public function __construct(private AccountService $accounts) {}

    /** خزينة المستخدم؛ تُنشأ تلقائياً باسمه إن لم تكن مربوطة */
    public function boxFor(User $user): Account
    {
        if ($user->cash_account_id && ($box = Account::find($user->cash_account_id)) && $box->is_active) {
            return $box;
        }

        return $this->createFor($user);
    }

    public function createFor(User $user): Account
    {
        $branchId = $user->branch_id ?: Branch::orderBy('id')->value('id');
        $box = Account::where('system_key', "cash_user.{$user->id}")->first();
        if (! $box) {
            $box = $this->accounts->create([
                'parent_id' => Account::bySystemKey('cash_lyd')->id,
                'name' => "خزينة {$user->name}",
                'branch_id' => $branchId,
                'system_key' => "cash_user.{$user->id}",
                'is_system' => true,
                'description' => 'خزينة الكاشير: تُفرَّغ عند إقفال الوردية إلى خزينة الإيرادات',
            ]);
        } elseif (! $box->is_active) {
            $box->update(['is_active' => true]);
        }
        $user->forceFill(['cash_account_id' => $box->id])->save();
        AuditLog::record('user.cash_box', "ربط {$user->name} بالخزينة {$box->name}", $user);

        return $box;
    }

    /** خزينة الدولار للمستخدم (تحت «خزنة الدولار»)؛ تُنشأ عند أول بيع نقدي بالدولار */
    public function usdBoxFor(User $user): Account
    {
        $box = Account::where('system_key', "cash_user_usd.{$user->id}")->first();
        if ($box) {
            if (! $box->is_active) {
                $box->update(['is_active' => true]);
            }

            return $box;
        }
        $box = $this->accounts->create([
            'parent_id' => Account::bySystemKey('usd_safes')->id,
            'name' => "خزينة دولار {$user->name}",
            'currency_code' => 'USD',
            'branch_id' => $user->branch_id ?: Branch::orderBy('id')->value('id'),
            'system_key' => "cash_user_usd.{$user->id}",
            'is_system' => true,
            'description' => 'دولار الكاشير: يُرحَّل عند إقفال الوردية إلى خزنة الدولار الرئيسية',
        ]);
        AuditLog::record('user.usd_box', "خزينة دولار للمستخدم {$user->name}", $user);

        return $box;
    }

    public static function isPersonalUsd(Account $a): bool
    {
        return str_starts_with((string) $a->system_key, 'cash_user_usd.');
    }

    /** ربط المستخدم بحساب موجود من دليل الحسابات */
    public function link(User $user, ?int $accountId): void
    {
        if (! $accountId) {
            $user->forceFill(['cash_account_id' => null])->save();

            return;
        }
        $box = Account::find($accountId);
        if (! $box || $box->is_group || ! self::isCashBox($box) || $box->currency_code === 'USD') {
            throw new AccountingException('اختر حساباً نقدياً بالدينار من «الصندوق — دينار» في دليل الحسابات.');
        }
        if (str_starts_with((string) $box->system_key, 'revenue_safe.')) {
            throw new AccountingException('خزينة الإيرادات لا تُربط بمستخدم.');
        }
        $other = User::where('cash_account_id', $box->id)->where('id', '!=', $user->id)->first();
        if ($other) {
            throw new AccountingException("الخزينة {$box->name} مربوطة بالمستخدم {$other->name}. لكل مستخدم خزينة مستقلة.");
        }
        $user->forceFill(['cash_account_id' => $box->id])->save();
    }

    /** خزينة إيرادات الفرع؛ تُنشأ إن لم تكن موجودة */
    public function revenueSafe(?int $branchId): Account
    {
        $branchId = $branchId ?: Branch::orderBy('id')->value('id');
        $key = "revenue_safe.branch.{$branchId}";
        if ($acc = Account::where('system_key', $key)->first()) {
            return $acc;
        }
        $branch = Branch::find($branchId);

        return $this->accounts->create([
            'parent_id' => Account::bySystemKey('cash_lyd')->id,
            'name' => 'خزينة الإيرادات '.($branch?->name ?? ''),
            'branch_id' => $branchId,
            'system_key' => $key,
            'is_system' => true,
            'description' => 'تتجمع فيها إيرادات الورديات بعد إقفالها',
        ]);
    }

    public static function isCashBox(?Account $account): bool
    {
        for ($a = $account, $i = 0; $a && $i < 10; $a = $a->parent_id ? Account::find($a->parent_id) : null, $i++) {
            if ($a->system_key === 'cash_lyd') {
                return true;
            }
        }

        return false;
    }

    public static function isPersonal(?Account $account): bool
    {
        return $account && str_starts_with((string) $account->system_key, 'cash_user.')
            || ($account && User::where('cash_account_id', $account->id)->exists());
    }
}
