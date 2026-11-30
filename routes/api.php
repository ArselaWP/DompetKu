<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\WalletController;
use App\Http\Controllers\Api\AuthController;

// Authentication
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth:sanctum');

// Mendapatkan data user yang sedang login
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Wallet
Route::middleware('auth:sanctum')->group(function () {

    // Register Wallet
    Route::post('/wallets/register', [WalletController::class, 'register']);

    // Cek Saldo
    Route::get('/wallets/{id}', [WalletController::class, 'balance']);

    // Top Up
    Route::post('/wallets/topup', [WalletController::class, 'topUp']);

    // Transfer
    Route::post('/wallets/transfer', [WalletController::class, 'transfer']);

    // Riwayat Transaksi
    Route::get('/wallets/{id}/transactions', [WalletController::class, 'transactions']);

});
