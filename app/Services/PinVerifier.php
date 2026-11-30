<?php

namespace App\Services;

use App\Exceptions\WalletException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class PinVerifier
{
    public function verify(User $user, string $pin): void
    {
        if ($user->pin === null) {
            throw new WalletException('Buat PIN transaksi dulu di halaman Profil', 403);
        }

        if ($user->pin_locked_until?->isFuture()) {
            $minutes = (int) ceil(now()->diffInSeconds($user->pin_locked_until) / 60);

            throw new WalletException("PIN terkunci. Coba lagi dalam {$minutes} menit", 423);
        }

        if (Hash::check($pin, $user->pin)) {
            if ($user->pin_failed_attempts > 0) {
                $user->forceFill(['pin_failed_attempts' => 0, 'pin_locked_until' => null])->save();
            }

            return;
        }

        // increment() atomik, jadi percobaan paralel tetap terhitung semua.
        $user->increment('pin_failed_attempts');
        $max = config('dompetku.pin_max_attempts');

        if ($user->pin_failed_attempts >= $max) {
            $minutes = config('dompetku.pin_lock_minutes');
            $user->forceFill([
                'pin_failed_attempts' => 0,
                'pin_locked_until' => now()->addMinutes($minutes),
            ])->save();

            throw new WalletException("PIN salah {$max} kali. PIN terkunci {$minutes} menit", 423);
        }

        $left = $max - $user->pin_failed_attempts;

        throw new WalletException("PIN salah. Sisa {$left} percobaan", 422);
    }
}
