<?php

namespace Database\Seeders;

use App\Models\Account;
use Illuminate\Database\Seeder;

/** دليل الحسابات المعتمد في وثيقة المتطلبات (البند 2) */
class ChartOfAccountsSeeder extends Seeder
{
    /**
     * [رقم, الاسم, مفتاح النظام, تجميعي؟, خيارات]  — الأبناء في 'children'
     */
    private function tree(): array
    {
        return [
            ['1', 'الأصول', 'assets', true, ['type' => 'asset'], [
                ['11', 'الأصول المتداولة', 'current_assets', true, [], [
                    ['1101', 'الصندوق — دينار', 'cash_lyd', true],
                    ['1102', 'خزنة الدولار', 'usd_safes', true, ['currency_code' => 'USD'], [
                        ['110201', 'خزنة الدولار الرئيسية', 'usd_safe', false, ['currency_code' => 'USD']],
                    ]],
                    ['1103', 'المصارف', 'banks', true, [], [
                        ['110301', 'المصرف — الحساب الجاري', null, false],
                    ]],
                    ['1104', 'وسيط البطاقات المصرفية', 'card_clearing', false],
                    ['1105', 'وسيط التحويلات والحوالات', 'transfer_clearing', false],
                    ['1106', 'وسيط شراء العملة', 'fx_purchase_clearing', false],
                    ['1107', 'العملاء', 'customers', true],
                    ['1108', 'المخزون', 'inventory', true],
                    ['1109', 'بضاعة في الطريق', 'goods_in_transit', false, ['allow_manual' => false]],
                    ['1110', 'سلف الموظفين', 'employee_advances', true],
                    ['1111', 'عجز نقدي على الموظفين', 'employee_shortages', true],
                    ['1112', 'شركة خدمات الدفع (صافي البطاقات)', 'card_processor', false],
                    ['1113', 'ذمم شركات التوصيل', 'delivery_companies', true],
                    ['1114', 'جاري الفروع (حساب وسيط)', 'inter_branch', false, ['allow_manual' => false]],
                    ['1115', 'العُهد النقدية', 'custodies', true],
                ]],
                ['12', 'الأصول الثابتة', 'fixed_assets', true, [], [
                    ['1201', 'الأثاث والديكور', 'fa_furniture', false],
                    ['1202', 'الأجهزة والمعدات', 'fa_equipment', false],
                    ['1209', 'مجمع الإهلاك', 'accumulated_depreciation', false],
                ]],
            ]],
            ['2', 'الالتزامات', 'liabilities', true, ['type' => 'liability'], [
                ['21', 'الالتزامات المتداولة', 'current_liabilities', true, [], [
                    ['2101', 'الموردون المحليون', 'local_suppliers', true],
                    ['2102', 'الموردون الخارجيون', 'foreign_suppliers', true, ['currency_code' => 'USD']],
                    ['2103', 'مستحقات الفنيين', 'technician_payable', true],
                    ['2105', 'رواتب مستحقة', 'salaries_payable', true],
                    ['2106', 'مصاريف شحن وجمارك مستحقة', 'shipping_payable', false],
                ]],
            ]],
            ['3', 'حقوق الملكية', 'equity', true, ['type' => 'equity'], [
                ['3101', 'رأس المال', 'capital', false],
                ['3102', 'جاري المالك', 'owner_current', false],
                ['3103', 'أرباح مرحلة', 'retained_earnings', false],
                ['3104', 'الأرباح والخسائر', 'current_year_pl', false],
                ['3105', 'الأرصدة الافتتاحية', 'opening_balances', false],
                ['3106', 'جاري الشركاء', 'partners_current', true],
                ['3107', 'احتياطي المحافظة على رأس المال (فروق الدولار على المخزون)', 'capital_reserve', false],
            ]],
            ['4', 'الإيرادات', 'revenues', true, ['type' => 'revenue'], [
                ['41', 'إيرادات المبيعات', 'sales_revenues', true, [], [
                    ['4101', 'مبيعات التجزئة', 'sales_retail', false],
                    ['4102', 'مبيعات الجملة', 'sales_wholesale', false],
                    ['4103', 'مردودات المبيعات', 'sales_returns', false],
                    ['4104', 'خصم مسموح به', 'sales_discount', false],
                ]],
                ['42', 'الإيرادات الأخرى', 'other_revenues', true, [], [
                    ['4201', 'إيراد تركيب صيانة', 'rev_installation', false],
                    ['4202', 'إيراد صيانة بدون قطع غيار', 'rev_maintenance', false],
                    ['4203', 'إيراد سوفت وير', 'rev_software', false],
                    ['4204', 'فائض مخزون', 'rev_inventory_surplus', false],
                    ['4205', 'زيادة صندوق', 'rev_cash_over', false],
                    ['4206', 'جزاءات الموظفين', 'rev_penalties', false],
                    ['4207', 'فروقات إعادة تقييم المخزون (سعر الصرف)', 'inv_revaluation', false],
                ]],
                ['4300', 'فروقات أسعار الصرف', 'fx_differences', false],
            ]],
            ['5', 'المصروفات', 'expenses', true, ['type' => 'expense'], [
                ['51', 'تكلفة المبيعات', 'cost_of_sales', true, [], [
                    ['5101', 'تكلفة البضاعة المباعة', 'cogs', false, ['allow_manual' => false]],
                ]],
                ['52', 'المصروفات التشغيلية', 'operating_expenses', true, [], [
                    ['5201', 'الرواتب', 'exp_salaries', false],
                    ['5202', 'نسب الفنيين', 'exp_technicians', false],
                    ['5203', 'عمولات المبيعات', 'exp_commissions', false],
                    ['5204', 'الإيجار', 'exp_rent', false],
                    ['5205', 'الكهرباء والمياه', 'exp_utilities', false],
                    ['5206', 'الاتصالات والإنترنت', 'exp_telecom', false],
                    ['5207', 'عجز المخزون', 'exp_inventory_shortage', false],
                    ['5208', 'عجز الصندوق', 'exp_cash_short', false],
                    ['5209', 'عمولات البطاقات المصرفية', 'exp_card_fees', false],
                    ['5210', 'مصاريف متنوعة', 'exp_misc', false],
                    ['5211', 'مصروف الإهلاك', 'exp_depreciation', false],
                    ['5212', 'مكافآت الموظفين', 'exp_bonuses', false],
                    ['5213', 'فروقات مردودات المشتريات', 'purchase_return_diff', false],
                    ['5214', 'عمولات شركات التوصيل', 'exp_delivery', false],
                    ['5215', 'تالف المخزون', 'exp_inventory_damage', false],
                    ['5216', 'انخفاض قيمة المخزون بنزول الدولار', 'exp_inventory_fx_loss', false],
                ]],
            ]],
        ];
    }

    public function run(): void
    {
        foreach ($this->tree() as $node) {
            $this->createNode($node, null, null, null);
        }
    }

    private function createNode(array $node, ?Account $parent, ?string $type, ?string $currency): void
    {
        [$code, $name, $key, $isGroup] = $node;
        $opts = $node[4] ?? [];
        $children = $node[5] ?? [];
        $type = $opts['type'] ?? $type;
        $currency = $opts['currency_code'] ?? $currency;

        $account = Account::updateOrCreate(['code' => $code], [
            'name' => $name,
            'parent_id' => $parent?->id,
            'type' => $type,
            'is_group' => $isGroup,
            'level' => $parent ? $parent->level + 1 : 1,
            'currency_code' => $currency,
            'system_key' => $key,
            'is_system' => $key !== null,
            'allow_manual' => $opts['allow_manual'] ?? true,
            'is_active' => true,
        ]);

        foreach ($children as $child) {
            $this->createNode($child, $account, $type, $currency);
        }
    }
}
