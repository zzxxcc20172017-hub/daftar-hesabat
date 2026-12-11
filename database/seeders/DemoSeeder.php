<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanySetup;
use App\Services\Purchasing;
use App\Services\Sales;
use App\Support\Tenant;
use Illuminate\Database\Seeder;

/** شركة تجريبية ببيانات جاهزة: php artisan db:seed --class=DemoSeeder  (الدخول: demo@daftar.test / password123) */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('email', 'demo@daftar.test')->exists()) {
            return;
        }
        $company = Company::create([
            'name' => 'مؤسسة النموذج التجارية', 'vat_number' => '300000000000003', 'cr_number' => '1010000000',
            'city' => 'الرياض', 'address' => 'حي العليا، شارع التحلية', 'phone' => '0110000000',
            'plan_id' => Plan::where('name_en', 'Enterprise')->value('id'),
            'trial_ends_at' => now()->addDays(30)->toDateString(), 'status' => 'trial',
        ]);
        app(CompanySetup::class)->run($company);
        $u = new User(['name' => 'مستخدم تجريبي', 'email' => 'demo@daftar.test', 'password' => 'password123', 'role' => 'owner']);
        $u->company_id = $company->id;
        $u->save();

        app(Tenant::class)->set($company);
        auth()->setUser($u);

        $cat = Category::create(['name' => 'قطع غيار']);
        $srv = Category::create(['name' => 'خدمات']);
        $products = [
            ['name' => 'زيت قير أوتوماتيك 1 لتر', 'sale_price' => 45, 'cost_price' => 28, 'category_id' => $cat->id, 'unit' => 'لتر', 'min_stock' => 20],
            ['name' => 'فلتر قير', 'sale_price' => 120, 'cost_price' => 70, 'category_id' => $cat->id, 'min_stock' => 5],
            ['name' => 'طقم كلتش', 'sale_price' => 650, 'cost_price' => 420, 'category_id' => $cat->id, 'unit' => 'طقم', 'min_stock' => 2],
            ['name' => 'صيانة قير شاملة', 'sale_price' => 900, 'type' => 'service', 'category_id' => $srv->id, 'unit' => 'خدمة'],
            ['name' => 'فحص كمبيوتر', 'sale_price' => 100, 'type' => 'service', 'category_id' => $srv->id, 'unit' => 'خدمة'],
        ];
        foreach ($products as $i => $p) {
            Product::create($p + ['sku' => 'P-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'tax_rate' => 15]);
        }
        $sup = Supplier::create(['name' => 'شركة التوريدات الحديثة', 'phone' => '0500000001', 'vat_number' => '300000000000013']);
        $cust = Customer::create(['name' => 'أحمد محمد', 'phone' => '0550000002']);
        Customer::create(['name' => 'شركة النقل السريع', 'phone' => '0550000003', 'vat_number' => '300000000000023', 'credit_limit' => 20000]);

        app(Purchasing::class)->save([
            'supplier_id' => $sup->id, 'receive' => true, 'payment' => ['amount' => 5000, 'method' => 'bank'],
            'items' => [
                ['product_id' => 1, 'qty' => 100, 'unit_cost' => 28],
                ['product_id' => 2, 'qty' => 20, 'unit_cost' => 70],
                ['product_id' => 3, 'qty' => 5, 'unit_cost' => 420],
            ],
        ]);
        app(Sales::class)->save([
            'customer_id' => $cust->id, 'issue' => true, 'payment' => ['amount' => 1500, 'method' => 'card'],
            'items' => [['product_id' => 4, 'qty' => 1], ['product_id' => 1, 'qty' => 8], ['product_id' => 2, 'qty' => 1]],
        ]);
        app(Sales::class)->save([
            'customer_id' => $cust->id, 'issue' => true, 'is_pos' => true, 'payment' => ['amount' => 9999, 'method' => 'cash'],
            'items' => [['product_id' => 5, 'qty' => 1]],
        ]);

        $d = Department::create(['name' => 'الورشة']);
        Employee::create(['code' => 'E-000001', 'name' => 'خالد عبدالله', 'job_title' => 'فني قير', 'department_id' => $d->id,
            'basic_salary' => 4000, 'housing_allowance' => 1000, 'transport_allowance' => 400, 'hire_date' => now()->subYear()->toDateString()]);
        Employee::create(['code' => 'E-000002', 'name' => 'سامي علي', 'job_title' => 'محاسب', 'department_id' => $d->id,
            'basic_salary' => 5000, 'housing_allowance' => 1250, 'transport_allowance' => 500, 'gosi_deduction' => 487.5]);

        // رأس مال افتتاحي في البنك
        app(\App\Services\Ledger::class)->post(now()->startOfMonth()->toDateString(), 'رأس المال الافتتاحي', 'manual', null, [
            ['account' => 'bank', 'debit' => 50000],
            ['account' => 'capital', 'credit' => 50000],
        ]);
    }
}
