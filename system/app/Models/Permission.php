<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    public $timestamps = false;

    protected $fillable = ['key', 'name', 'group'];

    /** قائمة الصلاحيات المعرّفة في المنظومة: [المجموعة => [المفتاح => الاسم]] */
    public static function definitions(): array
    {
        return [
            'الإعدادات العامة' => [
                'settings.manage' => 'تعديل الإعدادات والسنوات المالية',
                'branches.manage' => 'إدارة الفروع',
                'branches.all' => 'رؤية بيانات كل الفروع',
                'users.manage' => 'إدارة المستخدمين',
                'roles.manage' => 'إدارة الأدوار والصلاحيات',
                'rates.manage' => 'إدخال أسعار الصرف',
                'audit.view' => 'عرض سجل العمليات',
            ],
            'المحاسبة' => [
                'accounts.view' => 'عرض دليل الحسابات',
                'accounts.manage' => 'إضافة وتعديل الحسابات',
                'journal.view' => 'عرض القيود',
                'journal.create' => 'إنشاء قيد يدوي',
                'journal.reverse' => 'عكس القيود',
            ],
            'التقارير' => [
                'reports.ledger' => 'دفتر الأستاذ',
                'reports.trial_balance' => 'ميزان المراجعة',
            ],
        ];
    }
}
