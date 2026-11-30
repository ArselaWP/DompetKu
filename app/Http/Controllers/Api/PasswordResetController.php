<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    // Kirim link reset ke email. Jawaban selalu sama agar tidak membocorkan
    // email mana yang terdaftar.
    public function forgot(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        Password::sendResetLink($data);

        return response()->json([
            'message' => 'Jika email terdaftar, link untuk mengatur ulang password sudah dikirim.',
        ]);
    }

    // Simpan password baru memakai token dari email
    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password])
                ->setRememberToken(Str::random(60));
            $user->save();

            // Semua sesi lama keluar, termasuk milik orang yang mungkin mencuri akun.
            $user->tokens()->delete();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Link reset tidak valid atau sudah kedaluwarsa. Minta link baru.',
            ], 422);
        }

        return response()->json(['message' => 'Password berhasil diatur ulang. Silakan masuk.']);
    }
}
