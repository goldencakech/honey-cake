<?php

namespace App\Http\Controllers;

use App\Support\AuthContext;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function auth(Request $request): AuthContext
    {
        return $request->attributes->get('auth');
    }

    protected function limit(Request $request, int $default = 20): int
    {
        return max(1, min((int) $request->query('limit', $default), 100));
    }

    protected function cursor(Request $request): ?string
    {
        $cursor = $request->query('cursor');

        return is_string($cursor) && $cursor !== '' ? $cursor : null;
    }

    protected function boolQuery(Request $request, string $key): ?bool
    {
        if (! $request->has($key) || $request->query($key) === '') {
            return null;
        }

        return filter_var($request->query($key), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
