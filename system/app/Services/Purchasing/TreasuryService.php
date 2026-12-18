<?php

namespace App\Services\Purchasing;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\JournalLine;
use App\Models\User;
use Illuminate\Support\Collection;

/** الصناديق والمصارف وخزنة الدولار: الحسابات المسموح الدفع منها، وأرصدتها بالدولار والدينار */
class TreasuryService
{
    /** LYD: صناديق الفروع المسموحة للمستخدم + المصارف. USD: خزائن الدولار */
    public function moneyAccounts(User $user, string $currency = 'LYD'): Collection
    {
        $all = Account::query()->get(['id', 'parent_id']);
        $roots = $currency === 'USD' ? ['usd_safes'] : ['cash_lyd', 'banks'];
        $ids = [];
        foreach ($roots as $key) {
            $ids = array_merge($ids, Account::bySystemKey($key)->descendantIds($all));
        }
        $branchIds = $user->allowedBranchIds();
        // خزائن الكاشير الشخصية: صاحبها فقط، ومن يدير الورديات (المحاسب والمدير)
        $others = $user->can('shifts.manage') ? [] : User::whereNotNull('cash_account_id')->where('id', '!=', $user->id)->pluck('cash_account_id')
            ->merge(Account::where('system_key', 'like', 'cash_user_usd.%')->where('system_key', '!=', "cash_user_usd.{$user->id}")->pluck('id'))->all();

        return Account::query()->whereIn('id', $ids)->where('is_group', false)->where('is_active', true)
            ->when($branchIds, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $branchIds)))
            ->when($others, fn ($q) => $q->whereNotIn('id', $others))
            ->orderBy('code')->get();
    }

    /** معرّفات الحسابات المصرفية (البطاقة والتحويل يكونان منها فقط) */
    public function bankAccountIds(): array
    {
        return Account::bySystemKey('banks')->descendantIds(Account::query()->get(['id', 'parent_id']));
    }

    /**
     * يتحقق من طريقة الدفع وحسابها: النقد من صندوق، والبطاقة والتحويل من حساب مصرفي.
     */
    public function assertPayMethod(string $method, Account $account): void
    {
        $bank = in_array($account->id, $this->bankAccountIds(), true);
        if ($method === 'cash' && $bank) {
            throw new AccountingException("الدفع النقدي يكون من صندوق، وليس من المصرف «{$account->name}».");
        }
        if (in_array($method, ['card', 'transfer'], true) && ! $bank) {
            throw new AccountingException('الدفع بالبطاقة أو التحويل المصرفي يكون من حساب مصرفي — اختر المصرف.');
        }
    }

    public function assertMoneyAccount(int|string|null $id, User $user, string $currency): Account
    {
        $account = $this->moneyAccounts($user, $currency)->firstWhere('id', (int) $id);
        if (! $account) {
            throw new AccountingException($currency === 'USD'
                ? 'اختر خزنة دولار صحيحة.'
                : 'اختر الصندوق أو المصرف الذي يُدفع منه (ضمن صلاحياتك).');
        }

        return $account;
    }

    /**
     * رصيد الحساب بالوحدات الصغرى في اتجاه طبيعته: [fx => بالدولار, base => بالدينار]
     *
     * @return array{fx:int, base:int}
     */
    public function balance(Account $account, ?string $to = null): array
    {
        $row = JournalLine::query()->where('account_id', $account->id)
            ->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))
            ->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c, COALESCE(SUM(fx_debit),0) fd, COALESCE(SUM(fx_credit),0) fc')
            ->first();
        $sign = $account->isDebitNature() ? 1 : -1;
        $m = fn ($v) => \App\Support\Money::toMinor($v);

        return ['fx' => $sign * ($m($row->fd) - $m($row->fc)), 'base' => $sign * ($m($row->d) - $m($row->c))];
    }

    /** متوسط تكلفة الدولار في الحساب (دينار لكل دولار) */
    public function averageRate(Account $account): ?string
    {
        $b = $this->balance($account);

        return $b['fx'] > 0 ? number_format($b['base'] / $b['fx'], 4, '.', '') : null;
    }

    /** قيمة صرف مبلغ بالدولار من الخزنة بالدينار، بمتوسط تكلفة الدولار فيها */
    public function safeOutBase(Account $safe, int $fx): int
    {
        $b = $this->balance($safe);
        if ($fx > $b['fx']) {
            throw new AccountingException(sprintf('رصيد %s هو %s$ فقط، لا يكفي لصرف %s$.', $safe->name,
                number_format($b['fx'] / 1000, 2), number_format($fx / 1000, 2)));
        }

        return $fx === $b['fx'] ? $b['base'] : (int) round($b['base'] * $fx / $b['fx']);
    }

    public static function rateOf(int $base, int $fx): string
    {
        return $fx ? number_format($base / $fx, 4, '.', '') : '0';
    }
}
