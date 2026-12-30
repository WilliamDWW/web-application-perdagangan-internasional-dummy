<?php

use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TradeController;
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'))->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Dashboard & AI Assistant (semua role terautentikasi)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/ai-assistant', [AiAssistantController::class, 'index'])->name('ai.index');
    Route::post('/ai-assistant/ask', [AiAssistantController::class, 'ask'])->name('ai.ask');

    // Data Perdagangan (Read untuk semua role; Viewer hanya melihat Approved)
    Route::get('/trades', [TradeController::class, 'index'])->name('trades.index');

    // Operator Only: Input manual, Upload CSV/XLSX, Ajukan Revisi
    Route::middleware('role:operator')->group(function () {
        Route::get('/trades/create', [TradeController::class, 'create'])->name('trades.create');
        Route::post('/trades', [TradeController::class, 'store'])->name('trades.store');
        Route::get('/trades/import', [TradeController::class, 'importForm'])->name('trades.import');
        Route::post('/trades/import/preview', [TradeController::class, 'previewImport'])->name('trades.import.preview');
        Route::post('/trades/import/commit', [TradeController::class, 'commitImport'])->name('trades.import.commit');
        Route::post('/trades/{trade}/revise', [TradeController::class, 'revise'])->name('trades.revise');
    });

    Route::get('/trades/{trade}', [TradeController::class, 'show'])->name('trades.show');

    // Verifikator Only: Antrean Verifikasi, Approve, Reject
    Route::middleware('role:verifikator')->group(function () {
        Route::get('/verifications', [VerificationController::class, 'index'])->name('verifications.index');
        Route::post('/verifications/{version}/approve', [VerificationController::class, 'approve'])->name('verifications.approve');
        Route::post('/verifications/{version}/reject', [VerificationController::class, 'reject'])->name('verifications.reject');
    });
});
