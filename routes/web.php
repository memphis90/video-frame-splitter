<?php
// routes/web.php

use App\Http\Controllers\VideoController;
use Illuminate\Support\Facades\Route;

// Routes pubbliche (anche per guest)
Route::get('/', [VideoController::class, 'index'])->name('videos.index');

Route::prefix('videos')->name('videos.')->group(function () {
    Route::post('/', [VideoController::class, 'store'])->name('store');
    Route::get('/{video}/status', [VideoController::class, 'status'])->name('status');
    Route::get('/{video}/download', [VideoController::class, 'download'])->name('download');
    Route::delete('/{video}', [VideoController::class, 'destroy'])->name('destroy');
});

require __DIR__.'/auth.php';
