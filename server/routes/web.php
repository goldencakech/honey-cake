<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'name' => 'HoneyCake API',
    'docs' => url('/api/v1/health'),
]));
