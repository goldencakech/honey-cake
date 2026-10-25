<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Repositories\CategoryRepository;
use App\Repositories\MenuRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class MenuService
{
    private const VERSION_KEY = 'menus.cache_version';

    public function __construct(
        private readonly MenuRepository $menus,
        private readonly CategoryRepository $categories,
    ) {}

    /** Daftar menu dengan cache 60 detik (NFR performa). */
    public function list(?string $q, ?string $categoryId, ?bool $isAvailable, int $limit, ?string $cursor): array
    {
        $version = Cache::get(self::VERSION_KEY, 0);
        $key = 'menus.list.'.$version.'.'.md5(json_encode([$q, $categoryId, $isAvailable, $limit, $cursor]));

        return Cache::remember($key, config('honeycake.menu_cache_ttl'), fn () => $this->menus->paginate(
            $this->menus->search($q, $categoryId, $isAvailable),
            $limit,
            $cursor,
        ));
    }

    public function find(string $id): array
    {
        $menu = $this->menus->find($id);
        if (! $menu || ($menu['isDeleted'] ?? false)) {
            throw ApiException::notFound('Menu tidak ditemukan.');
        }

        return $menu;
    }

    public function create(array $data): array
    {
        $this->assertCategory($data['categoryId']);
        $now = CarbonImmutable::now();

        $menu = $this->menus->create($this->normalize($data) + [
            'isAvailable' => $data['isAvailable'] ?? true,
            'isDeleted' => false,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        $this->flush();

        return $menu;
    }

    public function update(string $id, array $data): array
    {
        $menu = $this->find($id);
        if (isset($data['categoryId'])) {
            $this->assertCategory($data['categoryId']);
        }

        $changes = $this->normalize(array_merge($menu, $data));
        $changes = array_intersect_key($changes, $data + ['nameLower' => 1, 'searchKeywords' => 1]);
        if (array_key_exists('isAvailable', $data)) {
            $changes['isAvailable'] = (bool) $data['isAvailable'];
        }
        $changes['updatedAt'] = CarbonImmutable::now();

        $this->menus->update($id, $changes);
        $this->flush();

        return array_merge($menu, $changes);
    }

    public function setAvailability(string $id, bool $available): array
    {
        return $this->update($id, ['isAvailable' => $available]);
    }

    public function delete(string $id): void
    {
        $this->find($id);
        $this->menus->update($id, ['isDeleted' => true, 'updatedAt' => CarbonImmutable::now()]);
        $this->flush();
    }

    public function flush(): void
    {
        Cache::forever(self::VERSION_KEY, Cache::get(self::VERSION_KEY, 0) + 1);
    }

    private function normalize(array $data): array
    {
        $name = trim($data['name']);

        return [
            'name' => $name,
            'nameLower' => mb_strtolower($name),
            'searchKeywords' => MenuRepository::keywords($name),
            'categoryId' => $data['categoryId'],
            'price' => (int) $data['price'],
            'description' => isset($data['description']) ? trim(strip_tags((string) $data['description'])) : '',
            'imageUrl' => $data['imageUrl'] ?? null,
            'variants' => array_values(array_map(fn ($g) => [
                'name' => trim($g['name']),
                'options' => array_values(array_map(fn ($o) => [
                    'label' => trim($o['label']),
                    'extraPrice' => (int) ($o['extraPrice'] ?? 0),
                ], $g['options'] ?? [])),
            ], $data['variants'] ?? [])),
        ];
    }

    private function assertCategory(string $categoryId): void
    {
        $category = $this->categories->find($categoryId);
        if (! $category || ($category['isDeleted'] ?? false)) {
            throw ApiException::validation('Kategori tidak ditemukan.', ['categoryId' => ['Kategori tidak ditemukan.']]);
        }
    }
}
