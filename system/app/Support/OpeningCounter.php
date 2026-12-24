<?php

namespace App\Support;

use App\Models\Account;

/**
 * الحساب المقابل لكل الأرصدة الافتتاحية (المخزون، الأصول، العملاء والموردون، القيد الافتتاحي):
 * رأس المال مباشرة (الافتراضي، دون تسوية لاحقة) أو حساب وسيط «الأرصدة الافتتاحية» يُقفل لاحقاً.
 */
class OpeningCounter
{
    public const OPTIONS = ['capital' => 'رأس المال مباشرة (موصى به)', 'opening_balances' => 'حساب «الأرصدة الافتتاحية» ثم يُقفل لرأس المال'];

    public static function key(): string
    {
        $k = (string) setting('opening_counter', 'capital');

        return isset(self::OPTIONS[$k]) && Account::bySystemKey($k) ? $k : 'opening_balances';
    }

    public static function account(): Account
    {
        return Account::bySystemKey(self::key());
    }
}
