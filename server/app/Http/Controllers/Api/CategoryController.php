<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Repositories\CategoryRepository;
use App\Services\MenuService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryRepository $categories,
        private readonly MenuService $menus,
    ) {}

    public function index(): JsonResponse
    {
        return ApiResponse::ok($this->categories->all());
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create([
            'name' => trim($request->validated('name')),
            'sortOrder' => $request->validated('sortOrder', count($this->categories->all()) + 1),
            'isDeleted' => false,
        ]);

        return ApiResponse::created($category);
    }

    public function update(CategoryRequest $request, string $id): JsonResponse
    {
        $category = $this->find($id);
        $data = $request->validated();
        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        $this->categories->update($id, $data);
        $this->menus->flush();

        return ApiResponse::ok(array_merge($category, $data));
    }

    public function destroy(string $id): JsonResponse
    {
        $this->find($id);
        $this->categories->update($id, ['isDeleted' => true]);
        $this->menus->flush();

        return ApiResponse::noContent();
    }

    private function find(string $id): array
    {
        $category = $this->categories->find($id);
        if (! $category || $category['isDeleted']) {
            throw ApiException::notFound('Kategori tidak ditemukan.');
        }

        return $category;
    }
}
