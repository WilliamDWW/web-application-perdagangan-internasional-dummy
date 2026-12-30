<?php

use App\Http\Controllers\Api\TradeApiController;
use App\Http\Controllers\TradeController;
use Illuminate\Support\Facades\Route;

// Public / Published Trade Data REST API
Route::get('/trades', [TradeApiController::class, 'index'])->name('api.trades.index');

// Protected Mutation Endpoint (menggunakan session/auth + role:operator, sehingga Viewer mendapat 403)
Route::middleware(['web', 'auth', 'role:operator'])->group(function () {
    Route::post('/trades', [TradeController::class, 'store'])->name('api.trades.store');
});
