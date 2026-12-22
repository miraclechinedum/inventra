<?php

use App\Http\Controllers\SuperAdmin\AnalyticsController;
use App\Http\Controllers\SuperAdmin\AuthenticatedSessionController;
use App\Http\Controllers\SuperAdmin\BusinessController;
use App\Http\Controllers\SuperAdmin\BusinessStatusController;
use App\Http\Controllers\SuperAdmin\DashboardController;
use App\Http\Controllers\SuperAdmin\RecoveryCodeController;
use App\Http\Controllers\SuperAdmin\SecurityController;
use App\Http\Controllers\SuperAdmin\SettingsController;
use App\Http\Controllers\SuperAdmin\SubscriptionController;
use App\Http\Controllers\SuperAdmin\TwoFactorController;
use App\Http\Controllers\SuperAdmin\UserController;
use Illuminate\Support\Facades\Route;

/*
| The platform administration portal for DANCHO RESOURCE LTD.
|
| A separate identity (`super_admin` guard, `platform_admins` table) that a business account can
| never satisfy. Accounts are created only from the command line (super-admin:create-owner): there is
| no registration, password reset or impersonation route.
*/

Route::prefix('super-admin')->name('super-admin.')->group(function (): void {
    Route::middleware('super-admin.guest')->group(function (): void {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');

        Route::get('/two-factor/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('/two-factor/setup', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
        Route::get('/two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
        Route::post('/two-factor/challenge', [TwoFactorController::class, 'verify'])->name('two-factor.verify');
        Route::post('/two-factor/recovery', [TwoFactorController::class, 'recover'])->name('two-factor.recover');
    });

    Route::middleware('super-admin.auth')->group(function (): void {
        Route::redirect('/', '/super-admin/dashboard')->name('home');
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/businesses', [BusinessController::class, 'index'])->name('businesses.index');
        Route::get('/businesses/{business}', [BusinessController::class, 'show'])->whereNumber('business')->name('businesses.show');
        Route::patch('/businesses/{business}', [BusinessController::class, 'update'])->whereNumber('business')->name('businesses.update');
        Route::post('/businesses/{business}/suspend', [BusinessStatusController::class, 'suspend'])->whereNumber('business')->name('businesses.suspend');
        Route::post('/businesses/{business}/activate', [BusinessStatusController::class, 'activate'])->whereNumber('business')->name('businesses.activate');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/{account}', [UserController::class, 'show'])->whereNumber('account')->name('users.show');
        Route::get('/users/platform-administrators', [UserController::class, 'platform'])->name('users.platform');
        Route::get('/users/platform-administrators/{admin}', [UserController::class, 'platformShow'])->whereNumber('admin')->name('users.platform.show');

        Route::get('/subscriptions', SubscriptionController::class)->name('subscriptions.index');
        Route::get('/analytics', AnalyticsController::class)->name('analytics');
        Route::get('/settings', [SettingsController::class, 'show'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::get('/security', SecurityController::class)->name('security');
        Route::post('/security/recovery-codes', [RecoveryCodeController::class, 'store'])->name('security.recovery-codes');
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    });
});
