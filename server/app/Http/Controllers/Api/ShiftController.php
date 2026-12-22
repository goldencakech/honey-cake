<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\PathId;
use App\Services\ShiftService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class ShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shifts) {}

    #[OA\Get(
        path: '/v1/shifts',
        operationId: 'getShifts',
        summary: '50 shift terakhir',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Shifts'],
        responses: [
            new DataResponse('Shift', 'Daftar shift', list: true),
            new ErrorResponse(401),
            new ErrorResponse(403),
        ],
    )]
    public function index(): JsonResponse
    {
        return ApiResponse::ok($this->shifts->recent());
    }

    #[OA\Get(
        path: '/v1/shifts/current',
        operationId: 'getCurrentShift',
        summary: 'Shift yang sedang terbuka',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Shifts'],
        responses: [
            new DataResponse('Shift', 'Shift aktif; data null bila tidak ada'),
            new ErrorResponse(401),
            new ErrorResponse(403),
        ],
    )]
    public function current(): JsonResponse
    {
        return ApiResponse::ok($this->shifts->active());
    }

    #[OA\Get(
        path: '/v1/shifts/{id}',
        operationId: 'getShift',
        summary: 'Detail shift, pengeluaran, dan pembayaran',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Shifts'],
        parameters: [
            new PathId('ID shift'),
        ],
        responses: [
            new DataResponse('ShiftDetail', 'Detail shift'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
        ],
    )]
    public function show(string $id): JsonResponse
    {
        return ApiResponse::ok($this->shifts->details($id));
    }

    #[OA\Post(
        path: '/v1/shifts',
        operationId: 'openShift',
        summary: 'Buka shift',
        description: 'note wajib bila kas awal berbeda dari kas akhir shift sebelumnya. Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Shifts'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['period', 'openingCash'],
            properties: [
                new OA\Property(property: 'period', type: 'string', enum: ['MORNING', 'NIGHT']),
                new OA\Property(property: 'openingCash', type: 'integer', minimum: 0, maximum: 1000000000, example: 200000),
                new OA\Property(property: 'note', type: 'string', maxLength: 500, nullable: true),
            ],
        )),
        responses: [
            new DataResponse('Shift', 'Shift dibuka', response: 201),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(409, 'Masih ada shift yang terbuka'),
            new ErrorResponse(422),
        ],
    )]
    public function open(Request $request): JsonResponse
    {
        $input = $request->validate([
            'period' => 'required|in:MORNING,NIGHT',
            'openingCash' => 'required|integer|between:0,1000000000',
            'note' => 'nullable|string|max:500',
        ]);

        return ApiResponse::created($this->shifts->open($this->auth($request), $input['period'], (int) $input['openingCash'], $input['note'] ?? null));
    }

    #[OA\Post(
        path: '/v1/shifts/{id}/expenses',
        operationId: 'addShiftExpense',
        summary: 'Catat pengeluaran',
        description: 'requestId yang sama tidak dicatat dua kali. Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Shifts'],
        parameters: [
            new PathId('ID shift'),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['requestId', 'description', 'amount', 'method'],
            properties: [
                new OA\Property(property: 'requestId', type: 'string', format: 'uuid'),
                new OA\Property(property: 'description', type: 'string', maxLength: 240, example: 'Beli es batu'),
                new OA\Property(property: 'amount', type: 'integer', minimum: 1, maximum: 1000000000, example: 25000),
                new OA\Property(property: 'method', type: 'string', enum: ['CASH', 'NON_CASH']),
            ],
        )),
        responses: [
            new DataResponse('ShiftExpense', 'Pengeluaran dicatat', response: 201),
            new ErrorResponse(401),
            new ErrorResponse(403, 'Role tidak diizinkan atau shift milik kasir lain'),
            new ErrorResponse(409, 'Shift sudah berakhir atau requestId sudah dipakai'),
            new ErrorResponse(422),
        ],
    )]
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

    #[OA\Post(
        path: '/v1/shifts/{id}/close',
        operationId: 'closeShift',
        summary: 'Tutup shift',
        description: 'note wajib bila kas aktual berbeda dari expectedCash. Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Shifts'],
        parameters: [
            new PathId('ID shift'),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['actualCash'],
            properties: [
                new OA\Property(property: 'actualCash', type: 'integer', minimum: 0, maximum: 1000000000, example: 200000),
                new OA\Property(property: 'note', type: 'string', maxLength: 500, nullable: true),
            ],
        )),
        responses: [
            new DataResponse('Shift', 'Shift ditutup'),
            new ErrorResponse(401),
            new ErrorResponse(403, 'Role tidak diizinkan atau shift milik kasir lain'),
            new ErrorResponse(409, 'Shift sudah berakhir'),
            new ErrorResponse(422),
        ],
    )]
    public function close(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'actualCash' => 'required|integer|between:0,1000000000',
            'note' => 'nullable|string|max:500',
        ]);

        return ApiResponse::ok($this->shifts->close($id, $this->auth($request), (int) $input['actualCash'], $input['note'] ?? null));
    }
}
