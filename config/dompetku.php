<?php

return [
    // Nominal minimum top-up dan transfer (rupiah).
    'min_amount' => 1000,

    // Total transfer keluar maksimum per akun per hari (rupiah).
    'daily_transfer_limit' => 2_000_000,

    // Pergantian hari batas transfer dihitung pukul 00.00 zona waktu ini.
    'timezone' => 'Asia/Jakarta',

    // PIN transaksi dikunci setelah salah sebanyak ini berturut-turut.
    'pin_max_attempts' => 5,

    // Lama PIN terkunci (menit).
    'pin_lock_minutes' => 15,
];
