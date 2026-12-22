<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\PathId;
use App\Repositories\CategoryRepository;
use App\Services\MenuService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryRepository $categories,
        private readonly MenuService $menus,
    ) {}

    #[OA\Get(
        path: '/v1/categories',
        operationId: 'getCategories',
        summary: 'Daftar kategori (publik)',
        tags: ['Categories'],
        responses: [
            new DataResponse('Category', 'Daftar kategori', list: true),
        ],
    )]
    public function index(): JsonResponse
    {
        return ApiResponse::ok($this->categories->all());
    }

    #[OA\Post(
        path: '/v1/categories',
        operationId: 'createCategory',
        summary: 'Tambah kategori',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Categories'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['name'],
            properties: [
                new OA\Property(property: 'name', type: 'string', minLength: 2, maxLength: 60, example: 'Dessert'),
                new OA\Property(property: 'sortOrder', type: 'integer', minimum: 0, maximum: 999, example: 1),
            ],
        )),
        responses: [
            new DataResponse('Category', 'Kategori dibuat', response: 201),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(422),
        ],
    )]
    public function store(CategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create([
            'name' => trim($request->validated('name')),
            'sortOrder' => $request->validated('sortOrder', count($this->categories->all()) + 1),
            'isDeleted' => false,
        ]);

        return ApiResponse::created($category);
    }

    #[OA\Put(
        path: '/v1/categories/{id}',
        operationId: 'updateCategory',
        summary: 'Ubah kategori',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Categories'],
        parameters: [
            new PathId('ID kategori'),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'name', type: 'string', minLength: 2, maxLength: 60, example: 'Dessert'),
                new OA\Property(property: 'sortOrder', type: 'integer', minimum: 0, maximum: 999, example: 1),
            ],
        )),
        responses: [
            new DataResponse('Category', 'Kategori diperbarui'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(422),
        ],
    )]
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

    #[OA\Delete(
        path: '/v1/categories/{id}',
        operationId: 'deleteCategory',
        summary: 'Hapus kategori',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Categories'],
        parameters: [
            new PathId('ID kategori'),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Kategori dihapus'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
        ],
    )]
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
