<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Requests\MenuRequest;
use App\Services\MenuService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function __construct(private readonly MenuService $menus) {}

    public function index(Request $request): JsonResponse
    {
        $q = $request->query('q');
        $categoryId = $request->query('categoryId');

        $page = $this->menus->list(
            is_string($q) ? mb_substr($q, 0, 60) : null,
            is_string($categoryId) && $categoryId !== '' ? $categoryId : null,
            $this->boolQuery($request, 'isAvailable'),
            $this->limit($request, 50),
            $this->cursor($request),
        );

        return ApiResponse::page($page, Presenter::menu(...));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::menu($this->menus->find($id)));
    }

    public function store(MenuRequest $request): JsonResponse
    {
        return ApiResponse::created(Presenter::menu($this->menus->create($request->validated())));
    }

    public function update(MenuRequest $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::menu($this->menus->update($id, $request->validated())));
    }

    public function availability(AvailabilityRequest $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::menu($this->menus->setAvailability($id, $request->validated('isAvailable'))));
    }

    public function destroy(string $id): JsonResponse
    {
        $this->menus->delete($id);

        return ApiResponse::noContent();
    }
}
