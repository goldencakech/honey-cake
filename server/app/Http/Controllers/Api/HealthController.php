<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\Firestore\FirestoreClient;
use App\Support\Firestore\Query;
use Illuminate\Http\JsonResponse;
use Throwable;

class HealthController extends Controller
{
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
