<?php

use App\Http\Controllers\CareerController;
use Illuminate\Support\Facades\Route;

Route::prefix('career')->name('career.')->group(function () {
    Route::get('/', [CareerController::class, 'index'])->name('index');
    Route::get('/{job}', [CareerController::class, 'show'])->whereNumber('job')->name('show');
    Route::post('/{job}/apply', [CareerController::class, 'apply'])
        ->whereNumber('job')->middleware('throttle:8,10')->name('apply');
});
