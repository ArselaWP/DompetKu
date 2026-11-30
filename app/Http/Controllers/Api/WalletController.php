<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WalletController extends Controller
{
    // Register Wallet
    public function register()
    {
        $user = Auth::user();

        $wallet = Wallet::firstOrCreate(
            ['user_id' => $user->id],
            ['balance' => 0]
        );

        return response()->json([
            'message' => 'Wallet berhasil dibuat',
            'data' => $wallet
        ], 201);
    }

    // Cek Saldo Wallet
    public function balance($id)
    {
        $user = Auth::user();

        $wallet = Wallet::where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$wallet) {
            return response()->json([
                'message' => 'Wallet tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'message' => 'Saldo berhasil diambil',
            'data' => [
                'wallet_id' => $wallet->id,
                'balance' => $wallet->balance
            ]
        ], 200);
    }

    // Top Up Wallet
    public function topUp(Request $request)
    {
        $request->validate([
            'amount' => 'required|integer|min:1000',
        ]);

        $user = Auth::user();

        $result = DB::transaction(function () use ($user, $request) {
            $wallet = Wallet::where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (!$wallet) {
                return null;
            }

            $balanceBefore = $wallet->balance;

            $wallet->balance += $request->amount;
            $wallet->save();

            Transaction::create([
                'wallet_id' => $wallet->id,
                'type' => 'topup',
                'amount' => $request->amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $wallet->balance,
                'idempotency_key' => (string) Str::uuid(),
                'description' => 'Top up saldo',
            ]);

            return [
                'amount' => $request->amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $wallet->balance,
            ];
        });

        if ($result === null) {
            return response()->json([
                'message' => 'Wallet tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'message' => 'Top up berhasil',
            'data' => $result
        ], 200);
    }

    // Transfer antar-wallet dengan daily limit dan idempotency
    public function transfer(Request $request)
    {
        $request->validate([
            'to_wallet_id' => 'required|integer|exists:wallets,id',
            'amount' => 'required|integer|min:1',
        ]);

        $idempotencyKey = $request->header('Idempotency-Key');

        if (!$idempotencyKey || strlen($idempotencyKey) > 100) {
            return response()->json([
                'message' => 'Header Idempotency-Key wajib diisi (maksimal 100 karakter)'
            ], 422);
        }

        $user = Auth::user();
        $dailyLimit = 2000000;

        $result = DB::transaction(function () use (
            $user,
            $request,
            $dailyLimit,
            $idempotencyKey
        ) {
            $senderWalletId = Wallet::where('user_id', $user->id)
                ->value('id');

            if (!$senderWalletId) {
                return 'invalid';
            }

            $wallets = Wallet::whereIn('id', [
                $senderWalletId,
                $request->to_wallet_id
            ])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $sender = $wallets->firstWhere('id', $senderWalletId);
            $receiver = $wallets->firstWhere('id', $request->to_wallet_id);

            if (!$sender || !$receiver || $sender->id === $receiver->id) {
                return 'invalid';
            }

            // Cek Idempotency Key
            $existingTransaction = Transaction::where(
                'idempotency_key',
                $idempotencyKey
            )->first();

            if ($existingTransaction) {
                if (
                    $existingTransaction->wallet_id != $sender->id ||
                    $existingTransaction->related_wallet_id != $receiver->id ||
                    $existingTransaction->amount != $request->amount
                ) {
                    return 'key_conflict';
                }

                return 'duplicate';
            }

            // Cek total transfer keluar hari ini
            $todayTransfer = Transaction::where('wallet_id', $sender->id)
                ->where('type', 'transfer')
                ->whereBetween('created_at', [
                    now()->startOfDay(),
                    now()->endOfDay()
                ])
                ->sum('amount');

            if ($todayTransfer + $request->amount > $dailyLimit) {
                return 'limit';
            }

            // Cek saldo pengirim
            // [UJI GAGAL-PULIH] pengecekan saldo sengaja dinonaktifkan
            // if ($sender->balance < $request->amount) {
                // return 'insufficient';
            // }

            $senderBefore = $sender->balance;
            $receiverBefore = $receiver->balance;

            // Update saldo kedua wallet
            $sender->decrement('balance', $request->amount);
            $receiver->increment('balance', $request->amount);

            // Catatan transaksi pengirim
            Transaction::create([
                'wallet_id' => $sender->id,
                'related_wallet_id' => $receiver->id,
                'type' => 'transfer',
                'amount' => $request->amount,
                'balance_before' => $senderBefore,
                'balance_after' => $senderBefore - $request->amount,
                'related_balance_before' => $receiverBefore,
                'related_balance_after' => $receiverBefore + $request->amount,
                'idempotency_key' => $idempotencyKey,
                'description' => 'Transfer keluar',
            ]);

            // Catatan transaksi penerima
            Transaction::create([
                'wallet_id' => $receiver->id,
                'related_wallet_id' => $sender->id,
                'type' => 'transfer_in',
                'amount' => $request->amount,
                'balance_before' => $receiverBefore,
                'balance_after' => $receiverBefore + $request->amount,
                'related_balance_before' => $senderBefore,
                'related_balance_after' => $senderBefore - $request->amount,
                'idempotency_key' => null,
                'description' => 'Transfer masuk',
            ]);

            return 'success';
        });

        if ($result === 'invalid') {
            return response()->json([
                'message' => 'Wallet tujuan tidak valid'
            ], 422);
        }

        if ($result === 'insufficient') {
            return response()->json([
                'message' => 'Saldo tidak mencukupi'
            ], 422);
        }

        if ($result === 'limit') {
            return response()->json([
                'message' => 'Limit transfer harian Rp2.000.000 telah terlampaui'
            ], 422);
        }

        if ($result === 'key_conflict') {
            return response()->json([
                'message' => 'Idempotency-Key sudah digunakan untuk request berbeda'
            ], 409);
        }

        if ($result === 'duplicate') {
            return response()->json([
                'message' => 'Transfer sudah diproses sebelumnya'
            ], 200);
        }

        return response()->json([
            'message' => 'Transfer berhasil'
        ], 200);
    }

    // Riwayat Transaksi Wallet
    public function transactions($id)
    {
        $user = Auth::user();

        $wallet = Wallet::where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$wallet) {
            return response()->json([
                'message' => 'Wallet tidak ditemukan'
            ], 404);
        }

        $transactions = Transaction::where('wallet_id', $wallet->id)
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
            'message' => 'Riwayat transaksi berhasil diambil',
            'data' => [
                'wallet_id' => $wallet->id,
                'transactions' => $transactions
            ]
        ], 200);
    }
}
