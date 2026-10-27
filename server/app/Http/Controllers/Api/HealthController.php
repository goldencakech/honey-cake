<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\Firestore\FirestoreClient;
use App\Support\Firestore\Query;
use Illuminate\Http\JsonResponse;
use Throwable;

use OpenApi\Attributes as OA;

class HealthController extends Controller
{
    #[OA\Get(
        path: '/v1/health',
        operationId: 'getHealthStatus',
        summary: 'Cek status kesehatan API dan koneksi database',
        description: 'Mengembalikan status API, koneksi Firestore, emulator, dan timestamp server.',
        tags: ['Health'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Sistem beroperasi dengan baik',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'status', type: 'string', example: 'ok'),
                                new OA\Property(property: 'firestore', type: 'string', example: 'ok'),
                                new OA\Property(property: 'emulator', type: 'boolean', example: true),
                                new OA\Property(property: 'time', type: 'string', example: '2026-10-27T08:00:00.000000Z'),
                            ],
                            type: 'object'
                        ),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(
                response: 503,
                description: 'Database Firestore unreachable'
            ),
        ]
    )]
    public function __invoke(FirestoreClient $db): JsonResponse
    {
        try {
            $db->runQuery(Query::from('categories')->limit(1));
            $firestore = 'ok';
        } catch (Throwable) {
            $firestore = 'unreachable';
        }

        return ApiResponse::ok([
            'status' => 'ok',
            'firestore' => $firestore,
            'emulator' => $db->isEmulator(),
            'time' => now(),
        ], $firestore === 'ok' ? 200 : 503);
    }
}
