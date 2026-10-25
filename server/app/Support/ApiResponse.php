<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    public static function ok(mixed $data = null, int $status = 200, ?array $meta = null): JsonResponse
    {
        $body = ['success' => true, 'data' => $data];
        if ($meta !== null) {
            $body['meta'] = $meta;
        }

        return response()->json($body, $status);
    }

    public static function created(mixed $data): JsonResponse
    {
        return self::ok($data, 201);
    }

    public static function noContent(): JsonResponse
    {
        return response()->json(null, 204);
    }

    /** @param array{items: list<mixed>, nextCursor: ?string} $page */
    public static function page(array $page, ?callable $map = null): JsonResponse
    {
        $items = $map ? array_map($map, $page['items']) : $page['items'];

        return self::ok($items, 200, ['nextCursor' => $page['nextCursor'], 'count' => count($items)]);
    }

    public static function error(int $status, string $code, string $message, array $details = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }

        return response()->json(['success' => false, 'error' => $error], $status);
    }
}
