<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('dompetku');
});

Route::get('/health', function () {
    DB::connection()->getPdo();

    return response()->json([
        'status' => 'success',
        'application' => 'DompetKu',
        'database' => 'connected',
        'message' => 'Backend is running properly'
    ]);
});
