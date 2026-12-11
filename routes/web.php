<?php

use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\PrintController;
use App\Http\Controllers\Web\SocialController;
use App\Models\Plan;
use Illuminate\Support\Facades\Route;

// الصفحة التعريفية
Route::get('/', fn () => view('landing', ['plans' => Plan::where('active', true)->orderBy('sort')->get()]));

// طباعة الفاتورة برابط موقّع (يُرسل للعميل عبر واتساب)
Route::get('/p/invoice/{invoice}', [PrintController::class, 'invoice'])->name('print.invoice')->middleware('signed');

// الدخول بفيسبوك (يفتحه التطبيق ثم يرجع له عبر daftar://auth)
Route::get('/auth/facebook', [SocialController::class, 'facebook'])->middleware('throttle:20,1');
Route::get('/auth/facebook/callback', [SocialController::class, 'facebookCallback'])->middleware('throttle:20,1');

// لوحة مدير المنصة
Route::prefix('admin')->group(function () {
    Route::get('login', [AdminController::class, 'loginForm'])->name('admin.login');
    Route::post('login', [AdminController::class, 'login'])->middleware('throttle:6,1');
    Route::middleware(['auth', 'superadmin'])->group(function () {
        Route::get('/', [AdminController::class, 'home'])->name('admin.home');
        Route::post('logout', [AdminController::class, 'logout'])->name('admin.logout');
        Route::post('companies/{company}/renew', [AdminController::class, 'renew'])->name('admin.renew');
        Route::post('companies/{company}/toggle', [AdminController::class, 'toggle'])->name('admin.toggle');
        Route::post('plans', [AdminController::class, 'savePlan'])->name('admin.plan.new');
        Route::post('plans/{plan}', [AdminController::class, 'savePlan'])->name('admin.plan');
    });
});
