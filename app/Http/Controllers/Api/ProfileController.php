<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class ProfileController extends Controller
{
    // Lihat profil
    public function show(Request $request)
    {
        return response()->json([
            'message' => 'Profil berhasil diambil',
            'data' => $request->user()->load('wallet'),
        ]);
    }

    // Ubah nama dan email. Mengganti email wajib memasukkan password.
    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
        ]);

        if (strcasecmp($data['email'], $user->email) !== 0) {
            $this->checkPassword($request, $user);
        }

        $user->update($data);

        return response()->json([
            'message' => 'Profil berhasil diperbarui',
            'data' => $user->load('wallet'),
        ]);
    }

    // Ganti password. Sesi di perangkat lain otomatis keluar.
    public function changePassword(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        $this->checkPassword($request, $user);

        $user->update(['password' => $data['password']]);

        $current = $user->currentAccessToken();
        $user->tokens()
            ->when($current instanceof PersonalAccessToken, fn ($query) => $query->whereKeyNot($current->getKey()))
            ->delete();

        return response()->json(['message' => 'Password berhasil diubah']);
    }

    // Buat atau ganti PIN transaksi. Memakai password akun, sehingga juga
    // menjadi jalan keluar saat pengguna lupa PIN.
    public function setPin(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'pin' => ['required', 'digits:6', 'confirmed'],
        ]);

        $this->checkPassword($request, $user);

        $created = $user->pin === null;

        $user->forceFill([
            'pin' => $data['pin'],
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ])->save();

        return response()->json([
            'message' => $created ? 'PIN transaksi berhasil dibuat' : 'PIN transaksi berhasil diganti',
        ]);
    }

    private function checkPassword(Request $request, User $user): void
    {
        if (! Hash::check((string) $request->input('current_password'), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Password saat ini salah.',
            ]);
        }
    }
}
