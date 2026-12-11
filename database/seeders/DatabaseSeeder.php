<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['name' => 'الأساسية', 'name_en' => 'Basic', 'price_monthly' => 49, 'price_yearly' => 490, 'max_users' => 2, 'max_branches' => 1, 'sort' => 1,
                'features' => ['الفواتير الإلكترونية وعروض الأسعار', 'نقطة بيع', 'العملاء والموردين', 'المخزون', 'التقارير الأساسية']],
            ['name' => 'المتقدمة', 'name_en' => 'Pro', 'price_monthly' => 99, 'price_yearly' => 990, 'max_users' => 5, 'max_branches' => 3, 'sort' => 2,
                'features' => ['كل مزايا الأساسية', 'المحاسبة العامة والقيود', 'المشتريات والمستودعات المتعددة', 'مراكز التكلفة', 'التقارير المالية الكاملة']],
            ['name' => 'الشاملة', 'name_en' => 'Enterprise', 'price_monthly' => 199, 'price_yearly' => 1990, 'max_users' => 20, 'max_branches' => 10, 'sort' => 3,
                'features' => ['كل مزايا المتقدمة', 'الموارد البشرية والرواتب', 'الحضور والانصراف', 'المواعيد وعلاقات العملاء', 'دعم أولوية']],
        ];
        foreach ($plans as $p) {
            Plan::updateOrCreate(['name_en' => $p['name_en']], $p);
        }

        $admin = User::firstOrNew(['email' => env('SUPER_ADMIN_EMAIL', 'admin@example.com')]);
        $admin->fill(['name' => 'مدير المنصة', 'password' => env('SUPER_ADMIN_PASSWORD', 'change-me-now'), 'role' => 'admin']);
        $admin->is_super_admin = true;
        $admin->save();
    }
}
