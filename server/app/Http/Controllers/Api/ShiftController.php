<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ShiftService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shifts) {}

    public function index(): JsonResponse
    {
        return ApiResponse::ok($this->shifts->recent());
    }

    public function current(): JsonResponse
    {
        return ApiResponse::ok($this->shifts->active());
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::ok($this->shifts->details($id));
    }

    public function open(Request $request): JsonResponse
    {
        $input = $request->validate([
            'period' => 'required|in:MORNING,NIGHT',
            'openingCash' => 'required|integer|between:0,1000000000',
            'note' => 'nullable|string|max:500',
        ]);

        return ApiResponse::created($this->shifts->open($this->auth($request), $input['period'], (int) $input['openingCash'], $input['note'] ?? null));
    }

    public function expense(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'requestId' => 'required|uuid',
            'description' => 'required|string|max:240',
            'amount' => 'required|integer|between:1,1000000000',
            'method' => 'required|in:CASH,NON_CASH',
        ]);

        return ApiResponse::created($this->shifts->addExpense($id, $this->auth($request), $input));
    }

    public function close(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'actualCash' => 'required|integer|between:0,1000000000',
            'note' => 'nullable|string|max:500',
        ]);

        return ApiResponse::ok($this->shifts->close($id, $this->auth($request), (int) $input['actualCash'], $input['note'] ?? null));
    }
}
