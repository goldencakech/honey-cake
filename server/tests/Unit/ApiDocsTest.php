<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    /** Bila gagal: lengkapi anotasi OA di controller, lalu jalankan php artisan l5-swagger:generate. */
    public function test_swagger_matches_api_routes(): void
    {
        $docs = json_decode(file_get_contents(storage_path('api-docs/api-docs.json')), true);
        $documented = [];
        foreach ($docs['paths'] as $path => $operations) {
            foreach (array_intersect(array_keys($operations), ['get', 'post', 'put', 'patch', 'delete']) as $method) {
                $documented[] = strtoupper($method).' api'.$path;
            }
        }

        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/')) {
                $routes[] = $route->methods()[0].' '.$route->uri();
            }
        }

        sort($documented);
        sort($routes);
        $this->assertSame($routes, $documented);
    }
}
