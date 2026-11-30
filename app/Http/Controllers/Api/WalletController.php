<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\PinVerifier;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $service,
        private readonly PinVerifier $pins,
    ) {}

    // Register Wallet
    public function register(Request $request)
    {
        $wallet = Wallet::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['balance' => 0]
        );

        return response()->json([
            'message' => 'Wallet berhasil dibuat',
            'data' => $wallet,
        ], 201);
    }

    // Cek Saldo Wallet
    public function balance(Request $request, int $id)
    {
        $wallet = $this->walletOf($request);

        if ($wallet->id !== $id) {
            throw new WalletException('Wallet tidak ditemukan', 404);
        }

        return response()->json([
            'message' => 'Saldo berhasil diambil',
            'data' => [
                'wallet_id' => $wallet->id,
                'balance' => $wallet->balance,
                'is_frozen' => $wallet->is_frozen,
            ],
        ]);
    }

    // Top Up Wallet
    public function topUp(Request $request)
    {
        $data = $this->validateTransaction($request, 'nullable');

        $transaction = $this->service->topUp(
            $this->walletOf($request)->id,
            (int) $data['amount'],
            $data['idempotency_key'] ?? null
        );

        return $this->transactionResponse('Top up berhasil', $transaction);
    }

    // Transfer antar-wallet
    public function transfer(Request $request)
    {
        $data = $this->validateTransaction($request, 'required', [
            'to_wallet_id' => ['required', 'integer', 'exists:wallets,id'],
            'pin' => ['required', 'digits:6'],
        ]);

        $this->pins->verify($request->user(), $data['pin']);

        $transaction = $this->service->transfer(
            $this->walletOf($request)->id,
            (int) $data['to_wallet_id'],
            (int) $data['amount'],
            $data['idempotency_key'],
            // Dijalankan di dalam lock wallet, jadi saldo yang dicek selalu terbaru.
            // Teks baris if di bawah dipakai job Jenkins DompetKu-QualityGate; jangan diubah.
            function (Wallet $sender) use ($request) {
                // Cek saldo pengirim
                if ($sender->balance < $request->amount) {
                    throw new WalletException('Saldo tidak mencukupi');
                }
            }
        );

        return $this->transactionResponse('Transfer berhasil', $transaction);
    }

    // Riwayat Transaksi (masuk dan keluar)
    public function transactions(Request $request)
    {
        $walletId = $this->walletOf($request)->id;

        $transactions = Transaction::where('wallet_id', $walletId)
            ->orWhere('related_wallet_id', $walletId)
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'message' => 'Riwayat transaksi berhasil diambil',
            'data' => $transactions->map(
                fn (Transaction $transaction) => $this->historyItem($transaction, $walletId)
            ),
        ]);
    }

    // Detail satu transaksi milik pengguna (sebagai pengirim atau penerima)
    public function transaction(Request $request, int $id)
    {
        $walletId = $this->walletOf($request)->id;

        $transaction = Transaction::with(['wallet.user', 'relatedWallet.user'])
            ->whereKey($id)
            ->where(fn ($query) => $query
                ->where('wallet_id', $walletId)
                ->orWhere('related_wallet_id', $walletId))
            ->first()
            ?? throw new WalletException('Transaksi tidak ditemukan', 404);

        $counterparty = $transaction->wallet_id === $walletId
            ? $transaction->relatedWallet
            : $transaction->wallet;

        return response()->json([
            'message' => 'Detail transaksi berhasil diambil',
            'data' => $this->historyItem($transaction, $walletId) + [
                'counterparty' => $counterparty ? [
                    'wallet_id' => $counterparty->id,
                    'name' => $counterparty->user->name,
                ] : null,
            ],
        ]);
    }

    private function walletOf(Request $request): Wallet
    {
        return $request->user()->wallet()->first()
            ?? throw new WalletException('Wallet tidak ditemukan', 404);
    }

    // Idempotency key diterima lewat header Idempotency-Key atau field idempotency_key.
    private function validateTransaction(Request $request, string $keyRule, array $rules = []): array
    {
        if ($request->hasHeader('Idempotency-Key')) {
            $request->merge(['idempotency_key' => $request->header('Idempotency-Key')]);
        }

        return $request->validate($rules + [
            'amount' => [
                'required',
                'integer',
                'min:'.config('dompetku.min_amount'),
            ],
            'idempotency_key' => [$keyRule, 'string', 'max:100'],
        ]);
    }

    private function transactionResponse(string $message, Transaction $transaction): JsonResponse
    {
        // Saldo penerima sengaja tidak dikirim ke pengirim.
        return response()->json([
            'message' => $message,
            'data' => [
                'transaction_id' => $transaction->id,
                'amount' => $transaction->amount,
                'balance_before' => $transaction->balance_before,
                'balance_after' => $transaction->balance_after,
            ],
        ]);
    }

    private function historyItem(Transaction $transaction, int $walletId): array
    {
        $outgoing = $transaction->type === 'transfer' && $transaction->wallet_id === $walletId;
        $received = $transaction->wallet_id !== $walletId;

        return [
            'id' => $transaction->id,
            'type' => $transaction->type,
            'direction' => $outgoing ? 'out' : 'in',
            'amount' => $transaction->amount,
            'balance_before' => $received ? $transaction->related_balance_before : $transaction->balance_before,
            'balance_after' => $received ? $transaction->related_balance_after : $transaction->balance_after,
            'description' => $transaction->description,
            'created_at' => $transaction->created_at,
        ];
    }
}
