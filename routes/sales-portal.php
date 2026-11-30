<?php

use App\Http\Controllers\SalesPortal\SalesAccessController;
use App\Http\Controllers\SalesPortal\SalesApplicationController;
use App\Http\Middleware\SalesPortalAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('sales')->name('sales.')->middleware(SalesPortalAccess::class)->group(function () {
    Route::get('/', [SalesAccessController::class, 'index'])->name('login');
    Route::middleware(SalesPortalAccess::class . ':guest')->group(function () {
        Route::get('/register', [SalesAccessController::class, 'registration'])->name('register');
        Route::get('/forgot-password', [SalesAccessController::class, 'forgot'])->name('forgot');
        Route::get('/reset-password/{token}', [SalesAccessController::class, 'resetForm'])->where('token', '[A-Za-z0-9]{64}')->name('reset.form');
        Route::middleware('throttle:5,1,sales-auth')->group(function () {
            Route::post('/login', [SalesAccessController::class, 'login'])->name('login.store');
            Route::post('/register', [SalesAccessController::class, 'register'])->name('register.store');
            Route::post('/forgot-password', [SalesAccessController::class, 'sendReset'])->name('forgot.store');
            Route::post('/reset-password/{token}', [SalesAccessController::class, 'reset'])->where('token', '[A-Za-z0-9]{64}')->name('reset.store');
            Route::post('/resend-verification', [SalesAccessController::class, 'resend'])->name('verify.resend');
        });
    });
    Route::get('/verify-email/{token}', [SalesAccessController::class, 'verifyForm'])->where('token', '[A-Za-z0-9]{64}')->name('verify.form');
    Route::post('/verify-email/{token}', [SalesAccessController::class, 'verify'])
        ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1,sales-verify')->name('verify.store');

    Route::middleware(SalesPortalAccess::class . ':account')->group(function () {
        Route::post('/logout', [SalesAccessController::class, 'logout'])->name('logout');
        Route::get('/dashboard', [SalesApplicationController::class, 'index'])->name('dashboard');
        Route::post('/requests', [SalesApplicationController::class, 'create'])->name('requests.create');
        Route::prefix('requests/{id}')->whereNumber('id')->name('requests.')->group(function () {
            Route::get('/', [SalesApplicationController::class, 'show'])->name('show');
            Route::post('/save', [SalesApplicationController::class, 'save'])->name('save');
            Route::post('/submit', [SalesApplicationController::class, 'submit'])->name('submit');
            Route::post('/reopen', [SalesApplicationController::class, 'reopen'])->name('reopen');
            Route::post('/attachments', [SalesApplicationController::class, 'upload'])->name('upload');
            Route::get('/attachments/{attachment}', [SalesApplicationController::class, 'download'])->whereNumber('attachment')->name('download');
            Route::post('/attachments/{attachment}/delete', [SalesApplicationController::class, 'deleteAttachment'])->whereNumber('attachment')->name('attachment.delete');
        });
    });
});
