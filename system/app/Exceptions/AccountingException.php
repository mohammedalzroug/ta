<?php

namespace App\Exceptions;

use RuntimeException;

/** خطأ في قاعدة محاسبية — رسالته عربية وتُعرض للمستخدم مباشرة */
class AccountingException extends RuntimeException
{
}
