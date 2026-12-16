<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class NumberSequence
{
    /** الرقم التالي في التسلسل — يُستدعى داخل معاملة قاعدة البيانات */
    public static function next(string $key): int
    {
        $row = DB::table('number_sequences')->where('key', $key)->lockForUpdate()->first();
        if (! $row) {
            DB::table('number_sequences')->insert(['key' => $key, 'last_value' => 1]);

            return 1;
        }
        $next = $row->last_value + 1;
        DB::table('number_sequences')->where('key', $key)->update(['last_value' => $next]);

        return $next;
    }
}
