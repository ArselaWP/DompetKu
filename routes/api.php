<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Authentication
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Forgot Password (dibatasi 6 permintaan per menit per IP)
Route::middleware('throttle:6,1')->group(function () {
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot']);
    Route::post('/reset-password', [PasswordResetController::class, 'reset']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', fn (Request $request) => $request->user());

    // Profile Management, Change Password, PIN Transaksi
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/password', [ProfileController::class, 'changePassword']);
    Route::put('/profile/pin', [ProfileController::class, 'setPin']);

    Route::post('/wallets/register', [WalletController::class, 'register']);
    Route::post('/wallets/topup', [WalletController::class, 'topUp']);
    Route::post('/wallets/transfer', [WalletController::class, 'transfer']);
    Route::get('/wallets/{id}', [WalletController::class, 'balance'])->where('id', '[0-9]{1,18}');

    // Riwayat dan Transaction Detail
    Route::get('/transactions', [WalletController::class, 'transactions']);
    Route::get('/transactions/{id}', [WalletController::class, 'transaction'])->where('id', '[0-9]{1,18}');

    // Admin Dashboard API
    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::get('/summary', [AdminController::class, 'summary']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::get('/users/{user}', [AdminController::class, 'user']);
        Route::patch('/users/{user}', [AdminController::class, 'updateUser']);
        Route::get('/wallets', [AdminController::class, 'wallets']);
        Route::get('/wallets/{wallet}', [AdminController::class, 'wallet']);
        Route::patch('/wallets/{wallet}', [AdminController::class, 'updateWallet']);
    });
});
