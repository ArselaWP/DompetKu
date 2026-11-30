<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    // Akun admin untuk pengembangan lokal. Ganti password sebelum dipakai sungguhan.
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@dompetku.test'],
            ['name' => 'Admin DompetKu', 'password' => 'password123']
        );

        $admin->forceFill(['is_admin' => true, 'is_active' => true])->save();
    }
}
