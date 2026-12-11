<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\HrController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ResourceController;
use App\Http\Controllers\Api\SalesController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\StockController;
use App\Models\Plan;
use Illuminate\Support\Facades\Route;

/*
| واجهة برمجة "دفتر حسابات" — كل المسارات تبدأ بـ /api
| المصادقة: Bearer token من /api/auth/login أو /api/auth/register
*/

Route::get('plans', fn () => Plan::where('active', true)->orderBy('sort')->get());
Route::get('config', [AuthController::class, 'config']);

Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('google', [AuthController::class, 'google']);
    Route::post('social', [AuthController::class, 'social']);
    Route::post('reset', [AuthController::class, 'reset']);
});
// إرسال رمز الاستعادة: 3 طلبات كل 10 دقائق لكل جهاز
Route::post('auth/forgot', [AuthController::class, 'forgot'])->middleware('throttle:reset-code');

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/password', [AuthController::class, 'changePassword']);

    Route::get('dashboard', [ReportController::class, 'dashboard']);

    // ── موارد CRUD عامة (عملاء، موردين، أصناف، مستودعات، موظفين...) ──
    Route::get('r/{resource}', [ResourceController::class, 'index']);
    Route::post('r/{resource}', [ResourceController::class, 'store']);
    Route::get('r/{resource}/{id}', [ResourceController::class, 'show'])->whereNumber('id');
    Route::put('r/{resource}/{id}', [ResourceController::class, 'update'])->whereNumber('id');
    Route::delete('r/{resource}/{id}', [ResourceController::class, 'destroy'])->whereNumber('id');

    // ── المبيعات ──
    Route::middleware('perm:sales,pos')->group(function () {
        Route::get('invoices', [SalesController::class, 'index']);
        Route::post('invoices', [SalesController::class, 'store']);
        Route::get('invoices/{invoice}', [SalesController::class, 'show']);
        Route::put('invoices/{invoice}', [SalesController::class, 'update']);
        Route::delete('invoices/{invoice}', [SalesController::class, 'destroy']);
        Route::post('invoices/{invoice}/issue', [SalesController::class, 'issue']);
        Route::post('invoices/{invoice}/cancel', [SalesController::class, 'cancel']);
        Route::post('invoices/{invoice}/convert', [SalesController::class, 'convert']);
        Route::post('invoices/{invoice}/credit-note', [SalesController::class, 'creditNote']);
    });

    // ── المشتريات ──
    Route::middleware('perm:purchases')->group(function () {
        Route::get('purchases', [PurchaseController::class, 'index']);
        Route::post('purchases', [PurchaseController::class, 'store']);
        Route::get('purchases/{purchase}', [PurchaseController::class, 'show']);
        Route::put('purchases/{purchase}', [PurchaseController::class, 'update']);
        Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy']);
        Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive']);
        Route::post('purchases/{purchase}/convert', [PurchaseController::class, 'convert']);
        Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel']);
    });

    // ── المالية ──
    Route::middleware('perm:sales,purchases,accounting,pos')->group(function () {
        Route::get('payments', [FinanceController::class, 'payments']);
        Route::post('payments', [FinanceController::class, 'storePayment']);
        Route::delete('payments/{payment}', [FinanceController::class, 'deletePayment']);
    });
    Route::middleware('perm:accounting')->group(function () {
        Route::get('expenses', [FinanceController::class, 'expenses']);
        Route::post('expenses', [FinanceController::class, 'storeExpense']);
        Route::delete('expenses/{expense}', [FinanceController::class, 'deleteExpense']);
        Route::get('journals', [FinanceController::class, 'journals']);
        Route::post('journals', [FinanceController::class, 'storeJournal']);
        Route::get('journals/{entry}', [FinanceController::class, 'showJournal']);
        Route::delete('journals/{entry}', [FinanceController::class, 'deleteJournal']);
    });

    // ── المخزون ──
    Route::middleware('perm:inventory')->group(function () {
        Route::get('stock/levels', [StockController::class, 'levels']);
        Route::get('stock/movements', [StockController::class, 'movements']);
        Route::post('stock/adjust', [StockController::class, 'adjust']);
        Route::post('stock/transfer', [StockController::class, 'transfer']);
    });

    // ── الموارد البشرية ──
    Route::middleware('perm:hr')->prefix('hr')->group(function () {
        Route::get('summary', [HrController::class, 'summary']);
        Route::post('punch', [HrController::class, 'punch']);
        Route::get('advances', [HrController::class, 'advances']);
        Route::post('advances', [HrController::class, 'storeAdvance']);
        Route::delete('advances/{advance}', [HrController::class, 'deleteAdvance']);
        Route::get('payrolls', [HrController::class, 'payrolls']);
        Route::post('payrolls', [HrController::class, 'generatePayroll']);
        Route::get('payrolls/{run}', [HrController::class, 'showPayroll']);
        Route::post('payrolls/{run}/post', [HrController::class, 'postPayroll']);
        Route::delete('payrolls/{run}', [HrController::class, 'deletePayroll']);
        Route::put('payslips/{payslip}', [HrController::class, 'updatePayslip']);
    });

    // ── التقارير ──
    Route::get('reports/{report}', [ReportController::class, 'show'])->middleware('perm:reports,accounting');

    // ── الإعدادات ──
    Route::prefix('settings')->group(function () {
        Route::get('company', [SettingsController::class, 'company']);
        Route::put('company', [SettingsController::class, 'updateCompany']);
        Route::post('company/logo', [SettingsController::class, 'uploadLogo']);
        Route::get('users', [SettingsController::class, 'users']);
        Route::post('users', [SettingsController::class, 'storeUser']);
        Route::put('users/{id}', [SettingsController::class, 'updateUser']);
        Route::delete('users/{id}', [SettingsController::class, 'deleteUser']);
        Route::get('roles', [SettingsController::class, 'roles']);
        Route::get('subscription', [SettingsController::class, 'subscription']);
    });
});
