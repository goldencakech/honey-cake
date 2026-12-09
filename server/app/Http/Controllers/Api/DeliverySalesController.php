<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DeliverySalesService;
use App\Support\ApiResponse;
use App\Support\Status;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeliverySalesController extends Controller
{
    public function __construct(private readonly DeliverySalesService $sales) {}

    public function import(Request $request): JsonResponse
    {
        $input = $request->validate([
            'provider' => ['required', Rule::in(Status::PLATFORMS)],
            'csv' => 'required|string|max:50000',
        ]);

        return ApiResponse::ok($this->sales->import($input['provider'], $input['csv'], $this->auth($request)->userId));
    }
}
