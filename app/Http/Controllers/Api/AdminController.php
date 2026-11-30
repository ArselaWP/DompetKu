<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    // Ringkasan untuk dashboard admin
    public function summary()
    {
        $today = now(config('dompetku.timezone'))->startOfDay()->setTimezone(config('app.timezone'));
        $todayTransactions = Transaction::where('created_at', '>=', $today);

        return response()->json([
            'message' => 'Ringkasan berhasil diambil',
            'data' => [
                'users' => User::count(),
                'active_users' => User::where('is_active', true)->count(),
                'wallets' => Wallet::count(),
                'frozen_wallets' => Wallet::where('is_frozen', true)->count(),
                'total_balance' => (int) Wallet::sum('balance'),
                'transactions_today' => (clone $todayTransactions)->count(),
                'volume_today' => (int) $todayTransactions->sum('amount'),
            ],
        ]);
    }

    // Daftar pengguna, bisa dicari berdasarkan nama atau email
    public function users(Request $request)
    {
        $search = $this->search($request);

        $users = User::with('wallet')
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("name like ? escape '!'", [$search])
                ->orWhereRaw("email like ? escape '!'", [$search])))
            ->orderBy('id')
            ->paginate(20);

        return $this->paginated('Daftar pengguna berhasil diambil', $users);
    }

    public function user(User $user)
    {
        return response()->json([
            'message' => 'Data pengguna berhasil diambil',
            'data' => $user->load('wallet'),
        ]);
    }

    // Ubah data, nonaktifkan, atau jadikan admin
    public function updateUser(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'is_active' => ['sometimes', 'boolean'],
            'is_admin' => ['sometimes', 'boolean'],
        ]);

        // Aturan boolean juga menerima "0"/"1", jadi diseragamkan dulu.
        foreach (['is_active', 'is_admin'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = $request->boolean($flag);
            }
        }

        $demotingSelf = $user->is($request->user())
            && (($data['is_active'] ?? true) === false || ($data['is_admin'] ?? true) === false);

        if ($demotingSelf) {
            throw ValidationException::withMessages([
                'user' => 'Admin tidak bisa menonaktifkan atau mencabut akses adminnya sendiri.',
            ]);
        }

        $user->forceFill($data)->save();

        // Pengguna yang dinonaktifkan langsung dikeluarkan dari semua perangkat.
        if ($user->wasChanged('is_active') && ! $user->is_active) {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => 'Data pengguna berhasil diperbarui',
            'data' => $user->load('wallet'),
        ]);
    }

    // Daftar wallet, bisa dicari berdasarkan nama atau email pemilik
    public function wallets(Request $request)
    {
        $search = $this->search($request);

        $wallets = Wallet::with('user')
            ->when($search, fn ($query) => $query->whereHas('user', fn ($query) => $query
                ->where(fn ($query) => $query
                    ->whereRaw("name like ? escape '!'", [$search])
                    ->orWhereRaw("email like ? escape '!'", [$search]))))
            ->orderBy('id')
            ->paginate(20);

        return $this->paginated('Daftar wallet berhasil diambil', $wallets);
    }

    // Detail wallet beserta 50 transaksi terakhir (masuk dan keluar)
    public function wallet(Wallet $wallet)
    {
        $transactions = Transaction::where('wallet_id', $wallet->id)
            ->orWhere('related_wallet_id', $wallet->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'message' => 'Data wallet berhasil diambil',
            'data' => [
                'wallet' => $wallet->load('user'),
                'recent_transactions' => $transactions,
            ],
        ]);
    }

    // Bekukan atau aktifkan kembali wallet
    public function updateWallet(Request $request, Wallet $wallet)
    {
        $data = $request->validate([
            'is_frozen' => ['required', 'boolean'],
        ]);

        $wallet->forceFill($data)->save();

        return response()->json([
            'message' => $wallet->is_frozen ? 'Wallet dibekukan' : 'Wallet diaktifkan kembali',
            'data' => $wallet->load('user'),
        ]);
    }

    private function search(Request $request): ?string
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        // % dan _ adalah wildcard LIKE, jadi di-escape dengan ! (berlaku di MySQL dan SQLite).
        return $search === null
            ? null
            : '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
    }

    private function paginated(string $message, LengthAwarePaginator $page): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
