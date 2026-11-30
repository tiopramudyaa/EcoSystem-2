<?php

use App\Http\Controllers\VendorPortal\VendorAccessController;
use App\Http\Controllers\VendorPortal\VendorApplicationController;
use App\Http\Middleware\VendorPortalAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('vendor')->name('vendor.')->middleware(VendorPortalAccess::class)->group(function () {
    Route::get('/', [VendorAccessController::class, 'index'])->name('login');
    Route::middleware(VendorPortalAccess::class . ':guest')->group(function () {
        Route::get('/register', [VendorAccessController::class, 'registration'])->name('register');
        Route::get('/forgot-password', [VendorAccessController::class, 'forgot'])->name('forgot');
        Route::get('/reset-password/{token}', [VendorAccessController::class, 'resetForm'])->where('token', '[A-Za-z0-9]{64}')->name('reset.form');
        Route::middleware('throttle:5,1,vendor-auth')->group(function () {
            Route::post('/login', [VendorAccessController::class, 'login'])->name('login.store');
            Route::post('/register', [VendorAccessController::class, 'register'])->name('register.store');
            Route::post('/forgot-password', [VendorAccessController::class, 'sendReset'])->name('forgot.store');
            Route::post('/reset-password/{token}', [VendorAccessController::class, 'reset'])->where('token', '[A-Za-z0-9]{64}')->name('reset.store');
            Route::post('/resend-verification', [VendorAccessController::class, 'resend'])->name('verify.resend');
        });
    });

    Route::get('/verify-email/{token}', [VendorAccessController::class, 'verifyForm'])->where('token', '[A-Za-z0-9]{64}')->name('verify.form');
    Route::post('/verify-email/{token}', [VendorAccessController::class, 'verify'])
        ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1,vendor-verify')->name('verify.store');

    Route::middleware(VendorPortalAccess::class . ':account')->group(function () {
        Route::post('/logout', [VendorAccessController::class, 'logout'])->name('logout');
        Route::get('/dashboard', [VendorApplicationController::class, 'show'])->name('dashboard');
        Route::post('/application', [VendorApplicationController::class, 'save'])->name('application.save');
        Route::post('/application/submit', [VendorApplicationController::class, 'submit'])->name('application.submit');
        Route::post('/application/documents', [VendorApplicationController::class, 'upload'])->name('documents.store');
        Route::get('/application/documents/{document}', [VendorApplicationController::class, 'download'])->whereNumber('document')->name('documents.download');
        Route::post('/application/documents/{document}/delete', [VendorApplicationController::class, 'delete'])->whereNumber('document')->name('documents.delete');
    });
});
