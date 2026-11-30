<?php

use App\Http\Controllers\WebReport\LaporController;
use App\Http\Controllers\WebReport\ManagementController;
use App\Http\Controllers\WebReport\PublicController;
use App\Http\Middleware\CheckAuthToken;
use Illuminate\Support\Facades\Route;

/**
 * ============================================================================
 * WEB REPORT - berkas rute BARU, aditif (dimuat web.php). Modul sendiri, terpisah dari Compliance (Legal).
 * ============================================================================
 *  PUBLIK (tanpa login, sengaja; tombolnya ada di halaman login): throttle + captcha sekali pakai + honeypot
 *   /web-report                 formulir laporan · /web-report/status cek status dengan kode pelacak
 *   /lapor                      formulir LAPOR (saluran laporan yang sudah ada)
 *  ADMIN (Control Center → Web Report Management, slug dari config/web-report.php) V baca · C tambah LAPOR manual · E ubah status / catatan
 *   /admin/web-reports          inbox · /{id} detail · /{id}/evidence unduh bukti · /{id}/update simpan
 * Seperti modul lain: HANYA GET dan POST (aksi: /update). Rute statis ditaruh SEBELUM rute berparameter.
 */

// ---- PUBLIC (no login) - the only routes of the module outside CheckAuthToken ----
// Public reporting forms and tracking for the existing Web Report channel.
Route::get('/lapor', [LaporController::class, 'form'])->name('lapor.form')->block();
Route::post('/lapor', [LaporController::class, 'submit'])->name('lapor.submit')
    ->middleware('throttle:' . config('web-report.throttle_submit'))->block();
Route::get('/web-report', [PublicController::class, 'form'])->name('web-report.form');
Route::post('/web-report', [PublicController::class, 'submit'])->name('web-report.submit')->middleware('throttle:' . config('web-report.throttle_submit'));
Route::match(['get', 'post'], '/web-report/status', [PublicController::class, 'status'])->name('web-report.status')->middleware('throttle:' . config('web-report.throttle_status'));

// ---- Control Center ----
Route::middleware(CheckAuthToken::class)->group(function () {
    Route::prefix('admin/web-reports')->name('admin.web-reports.')->group(function () {
        $slug = config('web-report.slug');

        Route::middleware("menu:{$slug}")->group(function () use ($slug) {
            Route::get('/', [ManagementController::class, 'index'])->name('index');
            Route::post('/search-people', [ManagementController::class, 'searchPeople'])->name('search-people');
            Route::get('/print', [ManagementController::class, 'printReport'])->name('print');
            Route::middleware("menu.can:{$slug},create")->group(function () {
                Route::get('/create', [ManagementController::class, 'create'])->name('create');
                Route::post('/create', [ManagementController::class, 'store'])->name('store');
            });
            Route::whereNumber('id')->group(function () use ($slug) {
                Route::get('/{id}', [ManagementController::class, 'show'])->name('show');
                Route::get('/{id}/print', [ManagementController::class, 'printReport'])->name('print-single');
                Route::get('/{id}/evidence', [ManagementController::class, 'evidence'])->name('evidence');
                Route::post('/{id}/update', [ManagementController::class, 'update'])->name('update')->middleware("menu.can:{$slug},edit");
            });
        });
    });
});
