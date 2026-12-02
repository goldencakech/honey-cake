<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DeliverySalesService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeliverySalesController extends Controller
{
    public function __construct(private readonly DeliverySalesService $sales) {}

    public function import(Request $request): JsonResponse
    {
        $input = $request->validate([
            'provider' => 'required|in:GOFOOD,GRABFOOD',
            'csv' => 'required|string|max:50000',
        ]);

        return ApiResponse::ok($this->sales->import($input['provider'], $input['csv'], $this->auth($request)->userId));
    }
}
