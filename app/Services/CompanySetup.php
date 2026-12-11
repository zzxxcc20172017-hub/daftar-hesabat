<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\CostCenter;
use App\Models\Customer;
use App\Models\Warehouse;
use App\Support\Tenant;

/** تجهيز شركة جديدة: دليل حسابات سعودي جاهز، مستودع رئيسي، مركز تكلفة، عميل نقدي. */
class CompanySetup
{
    /** [code, name, type, system_key, is_group, parent_code] */
    public const CHART = [
        ['1', 'الأصول', 'asset', null, true, null],
        ['11', 'الأصول المتداولة', 'asset', null, true, '1'],
        ['1101', 'الصندوق', 'asset', 'cash', false, '11'],
        ['1102', 'البنك', 'asset', 'bank', false, '11'],
        ['1103', 'العملاء (ذمم مدينة)', 'asset', 'ar', false, '11'],
        ['1104', 'المخزون', 'asset', 'inventory', false, '11'],
        ['1105', 'ضريبة القيمة المضافة - المدخلات', 'asset', 'vat_in', false, '11'],
        ['1106', 'سلف الموظفين', 'asset', 'advances', false, '11'],
        ['1107', 'مصروفات مدفوعة مقدماً', 'asset', null, false, '11'],
        ['1108', 'نقاط البيع - الشبكة (مدى)', 'asset', 'card', false, '11'],
        ['12', 'الأصول الثابتة', 'asset', null, true, '1'],
        ['1201', 'الأثاث والمعدات', 'asset', null, false, '12'],
        ['1202', 'السيارات', 'asset', null, false, '12'],
        ['1203', 'مجمع الإهلاك', 'asset', null, false, '12'],
        ['2', 'الخصوم', 'liability', null, true, null],
        ['21', 'الخصوم المتداولة', 'liability', null, true, '2'],
        ['2101', 'الموردين (ذمم دائنة)', 'liability', 'ap', false, '21'],
        ['2102', 'ضريبة القيمة المضافة - المخرجات', 'liability', 'vat_out', false, '21'],
        ['2103', 'رواتب مستحقة', 'liability', 'salaries_payable', false, '21'],
        ['2104', 'التأمينات الاجتماعية المستحقة', 'liability', 'gosi_payable', false, '21'],
        ['3', 'حقوق الملكية', 'equity', null, true, null],
        ['3101', 'رأس المال', 'equity', 'capital', false, '3'],
        ['3102', 'جاري المالك', 'equity', null, false, '3'],
        ['3103', 'الأرباح المحتجزة', 'equity', 'retained', false, '3'],
        ['3104', 'أرصدة افتتاحية', 'equity', 'opening', false, '3'],
        ['4', 'الإيرادات', 'revenue', null, true, null],
        ['4101', 'المبيعات', 'revenue', 'sales', false, '4'],
        ['4102', 'مردودات المبيعات', 'revenue', 'sales_returns', false, '4'],
        ['4201', 'إيرادات أخرى', 'revenue', 'other_income', false, '4'],
        ['5', 'المصروفات', 'expense', null, true, null],
        ['5101', 'تكلفة البضاعة المباعة', 'expense', 'cogs', false, '5'],
        ['5201', 'الرواتب والأجور', 'expense', 'salaries', false, '5'],
        ['5202', 'الإيجار', 'expense', null, false, '5'],
        ['5203', 'الكهرباء والماء', 'expense', null, false, '5'],
        ['5204', 'الاتصالات والإنترنت', 'expense', null, false, '5'],
        ['5205', 'الصيانة', 'expense', null, false, '5'],
        ['5206', 'النقل والمواصلات', 'expense', null, false, '5'],
        ['5207', 'رسوم بنكية', 'expense', null, false, '5'],
        ['5208', 'تسويات المخزون', 'expense', 'inventory_adjust', false, '5'],
        ['5209', 'مشتريات خدمات ومصروفات أخرى', 'expense', 'other_expense', false, '5'],
        ['5210', 'رسوم حكومية', 'expense', null, false, '5'],
    ];

    public function run(Company $company): void
    {
        $tenant = app(Tenant::class);
        $previous = $tenant->company();
        $tenant->set($company);

        $ids = [];
        foreach (self::CHART as [$code, $name, $type, $key, $group, $parent]) {
            $acc = Account::create([
                'code' => $code, 'name' => $name, 'type' => $type, 'system_key' => $key,
                'is_group' => $group, 'parent_id' => $parent ? $ids[$parent] : null,
            ]);
            $ids[$code] = $acc->id;
        }

        Warehouse::create(['name' => 'المستودع الرئيسي', 'is_default' => true]);
        CostCenter::create(['code' => '100', 'name' => 'الفرع الرئيسي']);
        Customer::create(['code' => 'C-000000', 'name' => 'عميل نقدي']);

        $tenant->set($previous);
    }
}
