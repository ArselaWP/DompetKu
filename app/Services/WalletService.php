<?php

namespace App\Services;

use App\Exceptions\WalletException;
use App\Models\Transaction;
use App\Models\Wallet;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Query pertama di setiap transaksi database harus lockForUpdate(). Pada MySQL
 * REPEATABLE READ, SELECT biasa sebelum lock membuat snapshot lama sehingga
 * pengecekan idempotency dan limit harian bisa memakai data usang.
 */
class WalletService
{
    private const DEADLOCK_ATTEMPTS = 3;

    public function topUp(int $walletId, int $amount, ?string $key = null): Transaction
    {
        $storedKey = $this->storedKey($walletId, $key);

        return DB::transaction(function () use ($walletId, $amount, $storedKey) {
            $wallet = Wallet::whereKey($walletId)->lockForUpdate()->firstOrFail();

            if ($previous = $this->findPrevious($storedKey, 'topup', $amount, null)) {
                return $previous;
            }

            if ($wallet->is_frozen) {
                throw new WalletException('Wallet kamu sedang dibekukan admin', 423);
            }

            $before = $wallet->balance;
            $wallet->balance = $before + $amount;
            $wallet->save();

            return Transaction::create([
                'wallet_id' => $wallet->id,
                'type' => 'topup',
                'amount' => $amount,
                'balance_before' => $before,
                'balance_after' => $wallet->balance,
                'idempotency_key' => $storedKey,
                'description' => 'Top up saldo',
            ]);
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * $checkBalance dipanggil di dalam lock dengan wallet pengirim terbaru.
     * Pengecekan saldo sengaja diserahkan ke pemanggil (WalletController).
     */
    public function transfer(int $senderId, int $receiverId, int $amount, string $key, Closure $checkBalance): Transaction
    {
        if ($senderId === $receiverId) {
            throw new WalletException('Wallet tujuan tidak valid');
        }

        $storedKey = $this->storedKey($senderId, $key);

        return DB::transaction(function () use ($senderId, $receiverId, $amount, $storedKey, $checkBalance) {
            // Urutan lock selalu berdasarkan id untuk menghindari deadlock.
            $wallets = Wallet::whereIn('id', [$senderId, $receiverId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $sender = $wallets->firstWhere('id', $senderId);
            $receiver = $wallets->firstWhere('id', $receiverId);

            if (! $sender || ! $receiver) {
                throw new WalletException('Wallet tujuan tidak valid');
            }

            if ($previous = $this->findPrevious($storedKey, 'transfer', $amount, $receiverId)) {
                return $previous;
            }

            if ($sender->is_frozen) {
                throw new WalletException('Wallet kamu sedang dibekukan admin', 423);
            }

            if ($receiver->is_frozen) {
                throw new WalletException('Wallet tujuan sedang dibekukan');
            }

            $checkBalance($sender);

            $limit = config('dompetku.daily_transfer_limit');

            if ($this->transferredToday($senderId) + $amount > $limit) {
                throw new WalletException(
                    'Batas transfer harian Rp'.number_format($limit, 0, ',', '.').' terlampaui'
                );
            }

            $senderBefore = $sender->balance;
            $receiverBefore = $receiver->balance;

            $sender->balance = $senderBefore - $amount;
            $sender->save();

            $receiver->balance = $receiverBefore + $amount;
            $receiver->save();

            return Transaction::create([
                'wallet_id' => $sender->id,
                'related_wallet_id' => $receiver->id,
                'type' => 'transfer',
                'amount' => $amount,
                'balance_before' => $senderBefore,
                'balance_after' => $sender->balance,
                'related_balance_before' => $receiverBefore,
                'related_balance_after' => $receiver->balance,
                'idempotency_key' => $storedKey,
                'description' => 'Transfer saldo',
            ]);
        }, self::DEADLOCK_ATTEMPTS);
    }

    private function transferredToday(int $walletId): int
    {
        $startOfDay = now(config('dompetku.timezone'))
            ->startOfDay()
            ->setTimezone(config('app.timezone'));

        return (int) Transaction::where('wallet_id', $walletId)
            ->where('type', 'transfer')
            ->where('created_at', '>=', $startOfDay)
            ->sum('amount');
    }

    // Key berlaku per wallet; di-hash agar dua pengguna boleh memakai key yang sama.
    private function storedKey(int $walletId, ?string $key): string
    {
        return $key === null
            ? (string) Str::uuid()
            : hash('sha256', $walletId.':'.$key);
    }

    private function findPrevious(string $storedKey, string $type, int $amount, ?int $relatedId): ?Transaction
    {
        $previous = Transaction::where('idempotency_key', $storedKey)->first();

        if ($previous && (
            $previous->type !== $type
            || $previous->amount !== $amount
            || $previous->related_wallet_id !== $relatedId
        )) {
            throw new WalletException('Idempotency key sudah dipakai untuk transaksi berbeda', 409);
        }

        return $previous;
    }
}
