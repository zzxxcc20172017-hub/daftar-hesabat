<?php

namespace Tests\Feature;

use App\Support\ZatcaQr;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** اختبار دورة العمل كاملة: تسجيل شركة → شراء → بيع → قبض → مصروف → رواتب → تقارير، مع عزل الشركات. */
class ErpFlowTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email): string
    {
        $r = $this->postJson('/api/auth/register', [
            'company_name' => 'شركة '.$email, 'vat_number' => '300000000000003',
            'name' => 'مالك', 'email' => $email, 'password' => 'secret123',
        ])->assertCreated();

        return $r->json('token');
    }

    private function api(string $token)
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_full_business_cycle(): void
    {
        $this->seed(DatabaseSeeder::class);
        $t = $this->register('a@test.sa');

        // صنف مع رصيد افتتاحي
        $p = $this->api($t)->postJson('/api/r/products', ['name' => 'زيت', 'sale_price' => 50, 'cost_price' => 30, 'opening_qty' => 10])
            ->assertCreated()->json();
        $this->assertEquals(10, $p['stock']);
        $svc = $this->api($t)->postJson('/api/r/products', ['name' => 'خدمة صيانة', 'type' => 'service', 'sale_price' => 200])->json();

        $sup = $this->api($t)->postJson('/api/r/suppliers', ['name' => 'مورد'])->assertCreated()->json();
        $cus = $this->api($t)->postJson('/api/r/customers', ['name' => 'عميل', 'phone' => '0500'])->assertCreated()->json();

        // شراء 10 بسعر 40 → المتوسط (10×30 + 10×40)/20 = 35
        $pur = $this->api($t)->postJson('/api/purchases', [
            'supplier_id' => $sup['id'], 'receive' => true,
            'items' => [['product_id' => $p['id'], 'qty' => 10, 'unit_cost' => 40]],
        ])->assertCreated()->json();
        $this->assertEquals(460, $pur['total']);
        $this->assertEquals(35, $this->api($t)->getJson('/api/r/products/'.$p['id'])->json('cost_price'));

        // فاتورة: 4 زيت + خدمة = 400 + 15% = 460، دفع 100
        $inv = $this->api($t)->postJson('/api/invoices', [
            'customer_id' => $cus['id'], 'issue' => true, 'payment' => ['amount' => 100, 'method' => 'cash'],
            'items' => [['product_id' => $p['id'], 'qty' => 4], ['product_id' => $svc['id'], 'qty' => 1]],
        ])->assertCreated()->json();
        $this->assertEquals(460, $inv['total']);
        $this->assertEquals('partial', $inv['status']);
        $this->assertEquals(140, $inv['cost_total']);
        $qr = ZatcaQr::decode($inv['qr']);
        $this->assertEquals('460.00', $qr[4]);
        $this->assertEquals('60.00', $qr[5]);
        $this->assertNotEmpty($inv['print_url']);

        // سند قبض للباقي
        $this->api($t)->postJson('/api/payments', ['direction' => 'in', 'invoice_id' => $inv['id'], 'amount' => 360])->assertCreated();
        $this->assertEquals('paid', $this->api($t)->getJson('/api/invoices/'.$inv['id'])->json('status'));
        $this->assertEquals(0, $this->api($t)->getJson('/api/r/customers/'.$cus['id'])->json('balance'));

        // مصروف إيجار 1000 + ضريبة
        $rent = $this->api($t)->getJson('/api/r/accounts?q=الإيجار')->json('data.0.id');
        $this->api($t)->postJson('/api/expenses', ['account_id' => $rent, 'amount' => 1000])->assertCreated();

        // إشعار دائن لصنف واحد
        $cn = $this->api($t)->postJson("/api/invoices/{$inv['id']}/credit-note", ['items' => [['product_id' => $p['id'], 'qty' => 1, 'unit_price' => 50]]])
            ->assertSuccessful()->json();
        $this->assertEquals(57.5, $cn['total']);
        $this->assertEquals(17, $this->api($t)->getJson('/api/r/products/'.$p['id'])->json('stock'));

        // ميزان المراجعة متوازن والميزانية متوازنة
        $tb = $this->api($t)->getJson('/api/reports/trial-balance')->assertOk()->json();
        $this->assertEquals($tb['total_debit'], $tb['total_credit']);
        $this->assertEquals($tb['total_balance_debit'], $tb['total_balance_credit']);
        $this->assertTrue($this->api($t)->getJson('/api/reports/balance-sheet')->json('balanced'));

        $vat = $this->api($t)->getJson('/api/reports/vat')->json();
        $this->assertEquals(52.5, $vat['output_vat']);     // 60 − 7.5
        $this->assertEquals(210, $vat['input_vat']);       // 60 + 150

        // الموارد البشرية
        $emp = $this->api($t)->postJson('/api/r/employees', ['name' => 'موظف', 'basic_salary' => 3000, 'housing_allowance' => 750])->assertCreated()->json();
        $this->api($t)->postJson('/api/hr/advances', ['employee_id' => $emp['id'], 'amount' => 500, 'monthly_installment' => 250])->assertCreated();
        $run = $this->api($t)->postJson('/api/hr/payrolls', ['month' => now()->format('Y-m')])->assertSuccessful()->json();
        $this->assertEquals(3500, $run['total_net']);
        $this->api($t)->postJson("/api/hr/payrolls/{$run['id']}/post")->assertOk()->assertJsonPath('status', 'posted');
        $this->assertEquals(250, $this->api($t)->getJson('/api/hr/advances')->json('data.0.remaining'));

        // قيد يدوي غير متوازن يُرفض
        $cash = $this->api($t)->getJson('/api/r/accounts?system_key=cash')->json('data.0.id');
        $this->api($t)->postJson('/api/journals', ['date' => now()->toDateString(), 'description' => 'x',
            'lines' => [['account_id' => $cash, 'debit' => 10], ['account_id' => $rent, 'credit' => 5]]])->assertStatus(422);

        $this->assertTrue($this->api($t)->getJson('/api/reports/balance-sheet')->json('balanced'));
        $this->api($t)->getJson('/api/dashboard')->assertOk()->assertJsonStructure(['sales_today', 'chart']);
        $this->api($t)->getJson('/api/reports/sales?group_by=product')->assertOk();
        $this->api($t)->getJson('/api/reports/aging')->assertOk();
        $this->api($t)->getJson('/api/reports/customer-statement?id='.$cus['id'])->assertOk();

        // صفحة الطباعة
        $this->get($inv['print_url'])->assertOk()->assertSee($inv['number']);
    }

    public function test_companies_are_isolated(): void
    {
        $this->seed(DatabaseSeeder::class);
        $a = $this->register('a@test.sa');
        $b = $this->register('b@test.sa');

        $cus = $this->api($a)->postJson('/api/r/customers', ['name' => 'عميل أ'])->json();
        $inv = $this->api($a)->postJson('/api/invoices', ['items' => [['description' => 'x', 'qty' => 1, 'unit_price' => 10]]])->json();

        $this->app['auth']->forgetGuards();
        $this->api($b)->getJson('/api/r/customers/'.$cus['id'])->assertNotFound();
        $this->api($b)->getJson('/api/invoices/'.$inv['id'])->assertNotFound();
        $this->api($b)->postJson('/api/invoices', ['customer_id' => $cus['id'], 'items' => [['description' => 'x', 'qty' => 1, 'unit_price' => 1]]])
            ->assertStatus(422);
        $this->assertCount(1, $this->api($b)->getJson('/api/r/customers')->json('data')); // العميل النقدي فقط
    }

    public function test_expired_subscription_is_read_only(): void
    {
        $this->seed(DatabaseSeeder::class);
        $t = $this->register('c@test.sa');
        \App\Models\Company::query()->update(['trial_ends_at' => now()->subDay()]);
        $this->api($t)->getJson('/api/r/customers')->assertOk();
        $this->api($t)->postJson('/api/r/customers', ['name' => 'x'])->assertStatus(402);
    }

    public function test_role_permissions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $t = $this->register('d@test.sa');
        $this->api($t)->postJson('/api/settings/users', ['name' => 'كاشير', 'email' => 'cash@test.sa', 'password' => 'secret123', 'role' => 'cashier'])->assertCreated();
        $this->app['auth']->forgetGuards();
        $ct = $this->postJson('/api/auth/login', ['email' => 'cash@test.sa', 'password' => 'secret123'])->json('token');
        $this->app['auth']->forgetGuards();
        $this->api($ct)->getJson('/api/auth/me')->assertJsonPath('user.role', 'cashier');
        $this->api($ct)->getJson('/api/reports/trial-balance')->assertForbidden();
        $this->api($ct)->getJson('/api/hr/summary')->assertForbidden();
        $this->api($ct)->postJson('/api/invoices', ['is_pos' => true, 'issue' => true, 'items' => [['description' => 'x', 'qty' => 1, 'unit_price' => 10]]])->assertCreated();
    }

    public function test_admin_panel_and_landing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->register('e@test.sa');
        $this->get('/')->assertOk()->assertSee('الأساسية');
        $this->get('/admin')->assertRedirect('/admin/login');
        $admin = \App\Models\User::where('is_super_admin', true)->first();
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('شركة e@test.sa');
        $c = \App\Models\Company::first();
        $this->actingAs($admin)->post("/admin/companies/{$c->id}/renew", ['plan_id' => \App\Models\Plan::orderBy('id')->skip(1)->value('id'), 'months' => 12, 'amount' => 990])->assertRedirect();
        $this->assertEquals('active', $c->fresh()->status);
        $this->assertTrue($c->fresh()->subscription_ends_at->isFuture());
    }

    public function test_google_sign_in_and_password_reset(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['services.google.allowed_client_ids' => ['web-client.apps.googleusercontent.com']]);
        $aud = 'web-client.apps.googleusercontent.com';
        \Illuminate\Support\Facades\Http::fake(['oauth2.googleapis.com/*' => function () use (&$aud) {
            return \Illuminate\Support\Facades\Http::response([
                'aud' => $aud, 'iss' => 'https://accounts.google.com',
                'exp' => time() + 600, 'email' => 'Anwar@Gmail.com', 'email_verified' => 'true', 'sub' => 'g-123', 'name' => 'أنور',
            ]);
        }]);

        // مستخدم جديد بدون اسم منشأة ← يطلب الاسم
        $this->postJson('/api/auth/google', ['id_token' => 'x'])->assertStatus(422)->assertJsonPath('code', 'company_required');
        // مع اسم المنشأة ← ينشئ الحساب
        $this->postJson('/api/auth/google', ['id_token' => 'x', 'company_name' => 'ورشتي'])
            ->assertCreated()->assertJsonPath('user.email', 'anwar@gmail.com')->assertJsonPath('user.google_linked', true);
        // مرة ثانية ← دخول مباشر
        $this->postJson('/api/auth/google', ['id_token' => 'x'])->assertOk()->assertJsonStructure(['token']);

        // رمز جوجل لتطبيق آخر يُرفض
        $aud = 'someone-else';
        $this->postJson('/api/auth/google', ['id_token' => 'x'])->assertStatus(422)->assertJsonValidationErrors('google');

        // استعادة كلمة المرور بالبريد
        \Illuminate\Support\Facades\Mail::fake();
        $this->postJson('/api/auth/forgot', ['email' => 'ANWAR@gmail.com'])->assertOk();
        $code = null;
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ResetCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return $m->hasTo('anwar@gmail.com');
        });
        $this->postJson('/api/auth/forgot', ['email' => 'nobody@x.com'])->assertOk(); // لا يكشف وجود الحساب
        $this->postJson('/api/auth/reset', ['email' => 'anwar@gmail.com', 'code' => '000000', 'password' => 'newpass123'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/auth/reset', ['email' => 'anwar@gmail.com', 'code' => $code, 'password' => 'newpass123'])->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/auth/login', ['email' => 'anwar@gmail.com', 'password' => 'newpass123'])->assertOk();
        // الرمز يُستخدم مرة واحدة
        $this->postJson('/api/auth/reset', ['email' => 'anwar@gmail.com', 'code' => $code, 'password' => 'another123'])->assertStatus(422);

        // رسائل الأخطاء بالعربية
        $msg = $this->postJson('/api/auth/register', ['email' => 'anwar@gmail.com'])->json('errors.email.0');
        $this->assertStringContainsString('مسجّل مسبقاً', $msg);
        $this->assertStringContainsString('مطلوب', $this->postJson('/api/auth/register', [])->json('errors.company_name.0'));
        $this->getJson('/api/config')->assertOk()->assertJsonPath('google_enabled', true);
    }

    public function test_facebook_login_flow(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['services.facebook.app_id' => '123', 'services.facebook.app_secret' => 'sec', 'app.url' => 'https://erp.test']);
        \Illuminate\Support\Facades\Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => \Illuminate\Support\Facades\Http::response(['access_token' => 'fb-token']),
            'graph.facebook.com/*/me*' => \Illuminate\Support\Facades\Http::response(['id' => 'fb-1', 'name' => 'أنور', 'email' => 'Anwar@FB.com']),
        ]);
        $this->getJson('/api/config')->assertJsonPath('facebook_enabled', true);

        // 1) التطبيق يفتح /auth/facebook ← تحويل لفيسبوك مع state
        $loc = $this->get('/auth/facebook')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://www.facebook.com/', $loc);
        parse_str(parse_url($loc, PHP_URL_QUERY), $q);
        $this->assertEquals('https://erp.test/auth/facebook/callback', $q['redirect_uri']);

        // state مزوّر يُرفض
        $this->assertStringContainsString('error=', $this->get('/auth/facebook/callback?code=x&state=fake')->headers->get('Location'));

        // 2) فيسبوك يرجع للخادم ← الخادم يرجع للتطبيق برمز مؤقت
        $back = $this->get('/auth/facebook/callback?code=abc&state='.$q['state'])->headers->get('Location');
        $this->assertStringStartsWith('daftar://auth?ticket=', $back);
        parse_str(parse_url($back, PHP_URL_QUERY), $b);

        // 3) حساب جديد يطلب اسم المنشأة ثم يُنشأ
        $this->postJson('/api/auth/social', ['ticket' => $b['ticket']])->assertStatus(422)->assertJsonPath('code', 'company_required');
        $this->postJson('/api/auth/social', ['ticket' => $b['ticket'], 'company_name' => 'منشأتي'])
            ->assertCreated()->assertJsonPath('user.email', 'anwar@fb.com')->assertJsonPath('user.facebook_linked', true);
        // الرمز لا يُستخدم مرتين
        $this->postJson('/api/auth/social', ['ticket' => $b['ticket']])->assertStatus(422);

        // نفس البريد عبر جوجل ← نفس الحساب (ربط تلقائي)
        config(['services.google.allowed_client_ids' => ['w']]);
        \Illuminate\Support\Facades\Http::fake(['oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response([
            'aud' => 'w', 'iss' => 'accounts.google.com', 'exp' => time() + 60, 'email' => 'anwar@fb.com', 'email_verified' => true, 'sub' => 'g-9',
        ])]);
        $this->postJson('/api/auth/google', ['id_token' => 't'])->assertOk()
            ->assertJsonPath('user.google_linked', true)->assertJsonPath('user.facebook_linked', true);
        $this->assertEquals(1, \App\Models\Company::count());
    }
}
