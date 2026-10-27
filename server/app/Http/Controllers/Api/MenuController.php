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
use OpenApi\Attributes as OA;

class MenuController extends Controller
{
    public function __construct(private readonly MenuService $menus) {}

    #[OA\Get(
        path: '/v1/menus',
        operationId: 'getMenuList',
        summary: 'Katalog daftar menu (publik)',
        description: 'Mendapatkan daftar menu dengan filter kategori, pencarian teks, ketersediaan, serta pagination cursor.',
        tags: ['Menus'],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', description: 'Kata kunci pencarian nama/deskripsi', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'categoryId', in: 'query', description: 'ID kategori menu', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'isAvailable', in: 'query', description: 'Filter status ketersediaan (true/false)', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'limit', in: 'query', description: 'Jumlah item per halaman (1-100, default 50)', required: false, schema: new OA\Schema(type: 'integer', default: 50)),
            new OA\Parameter(name: 'cursor', in: 'query', description: 'Cursor pagination', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Berhasil mengambil daftar menu',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'items', type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'nextCursor', type: 'string', nullable: true),
                                new OA\Property(property: 'hasMore', type: 'boolean'),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
        ]
    )]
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

    #[OA\Get(
        path: '/v1/menus/{id}',
        operationId: 'getMenuDetail',
        summary: 'Detail menu berdasarkan ID',
        description: 'Mendapatkan informasi detail satu menu tertentu.',
        tags: ['Menus'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', description: 'ID menu', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Data menu ditemukan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'object'),
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Menu tidak ditemukan'),
        ]
    )]
    public function show(string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::menu($this->menus->find($id)));
    }

    #[OA\Post(
        path: '/v1/menus',
        operationId: 'createMenu',
        summary: 'Tambah menu baru (Admin)',
        description: 'Menambahkan item menu baru ke dalam katalog. Memerlukan role Admin.',
        security: [['bearerAuth' => []]],
        tags: ['Menus'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'price', 'categoryId'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'Honey Roll Cake'),
                    new OA\Property(property: 'description', type: 'string', example: 'Kue roll madu lezat khas HoneyCake'),
                    new OA\Property(property: 'price', type: 'number', example: 35000),
                    new OA\Property(property: 'categoryId', type: 'string', example: 'cat_cake123'),
                    new OA\Property(property: 'imageUrl', type: 'string', nullable: true),
                    new OA\Property(property: 'isAvailable', type: 'boolean', default: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Menu berhasil dibuat'),
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 403, description: 'Forbidden (bukan admin)'),
            new OA\Response(response: 422, description: 'Validasi form gagal'),
        ]
    )]
    public function store(MenuRequest $request): JsonResponse
    {
        return ApiResponse::created(Presenter::menu($this->menus->create($request->validated())));
    }

    #[OA\Put(
        path: '/v1/menus/{id}',
        operationId: 'updateMenu',
        summary: 'Update menu (Admin)',
        description: 'Mengubah data menu yang sudah ada.',
        security: [['bearerAuth' => []]],
        tags: ['Menus'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', description: 'ID menu', required: true, schema: new OA\Schema(type: 'string')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'description', type: 'string'),
                    new OA\Property(property: 'price', type: 'number'),
                    new OA\Property(property: 'categoryId', type: 'string'),
                    new OA\Property(property: 'imageUrl', type: 'string'),
                    new OA\Property(property: 'isAvailable', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Menu berhasil diperbarui'),
            new OA\Response(response: 404, description: 'Menu tidak ditemukan'),
        ]
    )]
    public function update(MenuRequest $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::menu($this->menus->update($id, $request->validated())));
    }

    #[OA\Patch(
        path: '/v1/menus/{id}/availability',
        operationId: 'updateMenuAvailability',
        summary: 'Ubah ketersediaan stok menu (Kitchen)',
        description: 'Mengubah status apakah menu sedang tersedia (in-stock) atau habis (out-of-stock).',
        security: [['bearerAuth' => []]],
        tags: ['Menus'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', description: 'ID menu', required: true, schema: new OA\Schema(type: 'string')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['isAvailable'],
                properties: [
                    new OA\Property(property: 'isAvailable', type: 'boolean', example: false),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Status ketersediaan berhasil diubah'),
            new OA\Response(response: 404, description: 'Menu tidak ditemukan'),
        ]
    )]
    public function availability(AvailabilityRequest $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::menu($this->menus->setAvailability($id, $request->validated('isAvailable'))));
    }

    #[OA\Delete(
        path: '/v1/menus/{id}',
        operationId: 'deleteMenu',
        summary: 'Hapus menu (Admin)',
        description: 'Menghapus menu dari database katalog.',
        security: [['bearerAuth' => []]],
        tags: ['Menus'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', description: 'ID menu', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Menu berhasil dihapus'),
            new OA\Response(response: 404, description: 'Menu tidak ditemukan'),
        ]
    )]
    public function destroy(string $id): JsonResponse
    {
        $this->menus->delete($id);

        return ApiResponse::noContent();
    }
}
