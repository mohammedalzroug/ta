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
            'المخزون' => [
                'inventory.view' => 'عرض الأصناف والأرصدة',
                'inventory.costs' => 'رؤية تكلفة الأصناف وقيمة المخزون',
                'items.manage' => 'إضافة وتعديل الأصناف والأقسام',
                'warehouses.manage' => 'إدارة المستودعات',
                'stock.opening' => 'إدخال أرصدة افتتاحية للمخزون',
                'stock.adjust' => 'تسوية المخزون (الجرد)',
                'stock.transfer' => 'نقل بضاعة بين المستودعات',
                'items.prices' => 'تحديث أسعار البيع بسعر الصرف',
                'reports.stock' => 'تقرير المخزون وكرت الصنف',
            ],
            'المشتريات والموردون' => [
                'suppliers.view' => 'عرض الموردين وكشوف حساباتهم',
                'suppliers.manage' => 'إضافة وتعديل الموردين',
                'purchases.view' => 'عرض فواتير المشتريات',
                'purchases.local' => 'فاتورة مشتريات محلية',
                'purchases.import' => 'فواتير الاستيراد وتكاليف الشحن والاستلام',
                'purchases.return' => 'مردودات المشتريات',
                'purchases.cancel' => 'إلغاء فاتورة استيراد في الطريق',
                'purchases.request' => 'نواقص المحل وطلبات الشراء',
                'supplier_payments.create' => 'سداد الموردين',
                'currency.exchange' => 'خزنة الدولار وشراء العملة',
                'reports.purchases' => 'تقرير المشتريات وأعمار ديون الموردين',
            ],
            'المبيعات والعملاء' => [
                'customers.view' => 'عرض العملاء وكشوف حساباتهم',
                'customers.manage' => 'إضافة وتعديل العملاء',
                'sales.view' => 'عرض كل فواتير المبيعات',
                'sales.review_shift' => 'مراجعة فواتيره في الوردية الحالية فقط (اليوم)',
                'sales.browse' => 'تصفح فواتير المبيعات في فرعه للمراجعة (قراءة فقط، دون التكلفة والأرباح)',
                'sales.pos' => 'البيع من نقطة البيع (التجزئة)',
                'sales.wholesale' => 'فاتورة جملة (دينار أو دولار)',
                'sales.price_edit' => 'تعديل سعر البيع والخصم في الفاتورة',
                'sales.usd' => 'البيع بالدولار (نقطة البيع والجملة)',
                'sales.credit_override' => 'تجاوز سقف دين العميل والدين المتأخر',
                'sales.return' => 'مرتجعات المبيعات',
                'warranties.view' => 'قائمة الضمانات والتحقق من ضمان الصنف',
                'customer_receipts.create' => 'قبض من العملاء',
                'reports.sales' => 'تقارير المبيعات والأرباح وأعمار ديون العملاء',
            ],
            'الموظفون والورديات والصيانة' => [
                'sales.services' => 'بيع الخدمات (تركيب، صيانة، برمجة) مع نصيب الفني',
                'shifts.close' => 'إقفال ورديته وجرد الصندوق',
                'shifts.manage' => 'كل الورديات، وتحميل العجز على المصروفات',
                'employees.view' => 'عرض الموظفين وأرصدتهم',
                'employees.manage' => 'إضافة وتعديل الموظفين وقواعد العمولة',
                'reports.staff' => 'تقرير الفنيين والعمولات والورديات',
                'maintenance.view' => 'عرض أجهزة الصيانة',
                'maintenance.receive' => 'استلام أجهزة الصيانة وتسليمها للزبون',
                'maintenance.work' => 'تحديث حالة الجهاز والتشخيص (الفني)',
            ],
            'التوصيل' => [
                'delivery.manage' => 'طلبات التوصيل وشركات التوصيل',
                'delivery.settle' => 'تحصيل مبالغ التوصيل وإرجاع الطلبيات',
            ],
            'المصروفات والخزينة' => [
                'vouchers.view' => 'عرض سندات الصرف والقبض والتحويل',
                'vouchers.payment' => 'سند صرف (مصروفات وغيرها)',
                'vouchers.receipt' => 'سند قبض عام',
                'vouchers.transfer' => 'تحويل بين الصناديق والمصارف',
                'custody.manage' => 'العُهد النقدية: فتح حساب عهدة وصرفها وتسويتها',
                'cards.settle' => 'تسوية مبيعات البطاقات وخصم العمولة',
                'bank.reconcile' => 'مطابقة كشف المصرف',
                'reports.expenses' => 'تقرير المصروفات',
            ],
            'المرتبات' => [
                'payroll.advances' => 'صرف سلف الموظفين',
                'payroll.manage' => 'إعداد وترحيل كشف المرتبات',
                'payroll.pay' => 'صرف المرتبات بسند دفع',
                'attendance.manage' => 'تسجيل الحضور والانصراف للموظفين (عند تفعيله)',
                'reports.payroll' => 'تقارير المرتبات الشهرية والسنوية',
            ],
            'الأصول الثابتة' => [
                'assets.manage' => 'تسجيل الأصول الثابتة وتصنيفاتها',
                'assets.depreciate' => 'احتساب وترحيل الإهلاك',
            ],
            'الإقفال والتقارير المالية' => [
                'fx.revalue' => 'إعادة تقييم أرصدة الدولار',
                'period.close' => 'إقفال الفترات والسنة المالية',
                'reports.financial' => 'قائمة الدخل والميزانية العمومية',
                'reports.analytics' => 'التحليلات والرسوم البيانية',
            ],
            'التقارير' => [
                'reports.ledger' => 'دفتر الأستاذ',
                'reports.trial_balance' => 'ميزان المراجعة',
            ],
        ];
    }
}
