<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Branch;

class AccountService
{
    /** الحسابات التي تُنشأ تلقائياً لكل فرع: [مفتاح الحساب الأب => بادئة الاسم] */
    public const BRANCH_ACCOUNTS = [
        'cash_lyd' => 'صندوق',
        'inventory' => 'مخزون',
    ];

    public function create(array $data): Account
    {
        $parent = Account::findOrFail($data['parent_id']);
        if (! $parent->is_group) {
            throw new AccountingException("الحساب {$parent->fullName()} ليس تجميعياً، لا يمكن إضافة حساب تحته.");
        }
        $code = trim((string) ($data['code'] ?? '')) ?: $this->nextChildCode($parent);
        if (Account::where('code', $code)->exists()) {
            throw new AccountingException("رقم الحساب {$code} مستخدم.");
        }

        $account = Account::create([
            'code' => $code,
            'name' => $data['name'],
            'parent_id' => $parent->id,
            'type' => $parent->type,
            'level' => $parent->level + 1,
            'is_group' => (bool) ($data['is_group'] ?? false),
            'currency_code' => ($data['currency_code'] ?? null) ?: $parent->currency_code,
            'branch_id' => $data['branch_id'] ?? null,
            'system_key' => $data['system_key'] ?? null,
            'is_system' => (bool) ($data['is_system'] ?? false),
            'allow_manual' => (bool) ($data['allow_manual'] ?? true),
            'is_active' => true,
            'description' => $data['description'] ?? null,
        ]);
        AuditLog::record('account.create', "إضافة الحساب {$account->fullName()}", $account);

        return $account;
    }

    public function update(Account $account, array $data): Account
    {
        $used = $account->hasTransactions();
        $changes = ['name' => $data['name'], 'description' => $data['description'] ?? null];

        if (array_key_exists('is_active', $data)) {
            $changes['is_active'] = (bool) $data['is_active'];
        }
        if (array_key_exists('allow_manual', $data) && ! $account->is_system) {
            $changes['allow_manual'] = (bool) $data['allow_manual'];
        }
        if (array_key_exists('currency_code', $data) && ($data['currency_code'] ?: null) !== $account->currency_code) {
            if ($used || $account->is_system) {
                throw new AccountingException('لا يمكن تغيير عملة حساب أساسي أو حساب عليه حركات.');
            }
            $changes['currency_code'] = $data['currency_code'] ?: null;
        }
        if (array_key_exists('is_group', $data) && (bool) $data['is_group'] !== $account->is_group) {
            if ($account->is_system) {
                throw new AccountingException('لا يمكن تغيير نوع حساب أساسي في المنظومة.');
            }
            if ($account->is_group && $account->children()->exists()) {
                throw new AccountingException('لا يمكن تحويل حساب تجميعي له حسابات فرعية إلى حساب حركة.');
            }
            if (! $account->is_group && $used) {
                throw new AccountingException('لا يمكن تحويل حساب عليه حركات إلى حساب تجميعي.');
            }
            $changes['is_group'] = (bool) $data['is_group'];
        }

        $account->update($changes);
        AuditLog::record('account.update', "تعديل الحساب {$account->fullName()}", $account, $changes);

        return $account;
    }

    public function delete(Account $account): void
    {
        if ($account->is_system) {
            throw new AccountingException('حساب أساسي في المنظومة، لا يمكن حذفه. يمكنك إيقافه.');
        }
        if ($account->children()->exists()) {
            throw new AccountingException('للحساب حسابات فرعية، احذفها أولاً.');
        }
        if ($account->hasTransactions()) {
            throw new AccountingException('على الحساب حركات، لا يمكن حذفه. يمكنك إيقافه.');
        }
        AuditLog::record('account.delete', "حذف الحساب {$account->fullName()}", $account);
        $account->delete();
    }

    public function nextChildCode(Account $parent): string
    {
        $digits = $parent->level === 1 ? 1 : 2;
        $max = 0;
        foreach ($parent->children()->pluck('code') as $code) {
            if (str_starts_with($code, $parent->code)) {
                $max = max($max, (int) substr($code, strlen($parent->code)));
            }
        }
        $next = $max + 1;
        if (strlen((string) $next) > $digits) {
            $digits = strlen((string) $next);
        }

        return $parent->code.str_pad((string) $next, $digits, '0', STR_PAD_LEFT);
    }

    /** إنشاء صندوق ومخزون للفرع إن لم يكونا موجودين */
    public function ensureBranchAccounts(Branch $branch): void
    {
        foreach (self::BRANCH_ACCOUNTS as $parentKey => $prefix) {
            $key = "{$parentKey}.branch.{$branch->id}";
            $existing = Account::where('system_key', $key)->first();
            if ($existing) {
                $existing->update(['name' => "{$prefix} {$branch->name}"]);

                continue;
            }
            $this->create([
                'parent_id' => Account::bySystemKey($parentKey)->id,
                'name' => "{$prefix} {$branch->name}",
                'branch_id' => $branch->id,
                'system_key' => $key,
                'is_system' => true,
                // حركة المخزون تتم من فواتير الشراء والبيع والتسوية فقط
                'allow_manual' => $parentKey !== 'inventory',
            ]);
        }
        $safe = Account::where('system_key', "revenue_safe.branch.{$branch->id}")->first();
        $safe ? $safe->update(['name' => "خزينة الإيرادات {$branch->name}"]) : app(\App\Services\Finance\CashBoxService::class)->revenueSafe($branch->id);
    }
}
