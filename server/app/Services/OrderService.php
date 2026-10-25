<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Repositories\MenuRepository;
use App\Repositories\OrderRepository;
use App\Repositories\SessionRepository;
use App\Support\AuthContext;
use App\Support\Status;
use Carbon\CarbonImmutable;

class OrderService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly MenuRepository $menus,
        private readonly SessionRepository $sessions,
    ) {}

    /**
     * Membuat pesanan (FR-007/FR-008). Harga & nomor meja selalu diambil dari server.
     *
     * @param  list<array{menuId: string, quantity: int, notes?: ?string, variants?: list<array{name: string, label: string}>}>  $items
     */
    public function place(array $session, array $items): array
    {
        if ($session['status'] === Status::SESSION_BILL_REQUESTED) {
            throw new ApiException(403, 'SESSION_LOCKED', 'Sesi sudah meminta tagihan. Hubungi staff untuk menambah pesanan.');
        }
        if ($session['status'] !== Status::SESSION_ACTIVE) {
            throw ApiException::sessionExpired();
        }

        $menus = $this->menus->findMany(array_column($items, 'menuId'));
        $orderItems = [];
        $subtotal = 0;

        foreach ($items as $index => $item) {
            $menu = $menus[$item['menuId']] ?? null;
            if (! $menu || ($menu['isDeleted'] ?? false)) {
                throw ApiException::validation('Menu tidak ditemukan.', ["items.{$index}.menuId" => ['Menu tidak ditemukan.']]);
            }
            if (! $menu['isAvailable']) {
                throw ApiException::validation("{$menu['name']} sedang habis.", ["items.{$index}.menuId" => ['Menu sedang habis.']]);
            }

            $selected = $this->resolveVariants($menu, $item['variants'] ?? [], $index);
            $unitPrice = (int) $menu['price'];
            $extra = array_sum(array_column($selected, 'extraPrice'));
            $quantity = (int) $item['quantity'];
            $lineTotal = ($unitPrice + $extra) * $quantity;
            $subtotal += $lineTotal;

            $notes = isset($item['notes']) ? trim(strip_tags((string) $item['notes'])) : '';

            $orderItems[] = [
                'menuId' => $menu['id'],
                'name' => $menu['name'],
                'unitPrice' => $unitPrice,
                'selectedVariants' => $selected,
                'quantity' => $quantity,
                'notes' => $notes === '' ? null : $notes,
                'lineTotal' => $lineTotal,
            ];
        }

        $needsApproval = (bool) ($session['requiresFirstOrderApproval'] ?? false)
            && $this->orders->countForSession($session['id']) === 0;
        $now = CarbonImmutable::now();

        return $this->orders->create([
            'sessionId' => $session['id'],
            'tableNumber' => $session['tableNumber'],
            'orderItems' => $orderItems,
            'subtotal' => $subtotal,
            'orderStatus' => Status::ORDER_PENDING,
            'needsApproval' => $needsApproval,
            'statusHistory' => [['status' => Status::ORDER_PENDING, 'at' => $now, 'by' => null]],
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
    }

    /** @return list<array{name: string, label: string, extraPrice: int}> */
    private function resolveVariants(array $menu, array $requested, int $index): array
    {
        $requestedByName = [];
        foreach ($requested as $variant) {
            $requestedByName[$variant['name']] = $variant['label'];
        }

        $groups = [];
        foreach ($menu['variants'] ?? [] as $group) {
            $groups[$group['name']] = $group;
        }

        foreach (array_keys($requestedByName) as $name) {
            if (! isset($groups[$name])) {
                throw ApiException::validation("Varian {$name} tidak tersedia.", ["items.{$index}.variants" => ["Varian {$name} tidak tersedia."]]);
            }
        }

        $selected = [];
        foreach ($groups as $name => $group) {
            $options = $group['options'] ?? [];
            if ($options === []) {
                continue;
            }

            $label = $requestedByName[$name] ?? $options[0]['label'];
            $option = collect($options)->firstWhere('label', $label);
            if (! $option) {
                throw ApiException::validation("Pilihan {$label} untuk {$name} tidak tersedia.", ["items.{$index}.variants" => ["Pilihan {$label} tidak tersedia."]]);
            }

            $selected[] = ['name' => $name, 'label' => $option['label'], 'extraPrice' => (int) ($option['extraPrice'] ?? 0)];
        }

        return $selected;
    }

    /** Riwayat pesanan sesi + total tagihan (FR-009). */
    public function mine(array $session): array
    {
        $orders = $this->orders->forSession($session['id']);

        return [
            'session' => [
                'id' => $session['id'],
                'tableNumber' => $session['tableNumber'],
                'status' => $session['status'],
                'paymentMethod' => $session['paymentMethod'] ?? null,
            ],
            'orders' => $orders,
            'total' => OrderRepository::billTotal($orders),
        ];
    }

    public function changeStatus(string $orderId, string $status, AuthContext $auth): array
    {
        $order = $this->orders->findOrFail($orderId, message: 'Pesanan tidak ditemukan.');

        if (! Status::canTransitionOrder($order['orderStatus'], $status)) {
            throw ApiException::invalidTransition($order['orderStatus'], $status);
        }

        if (($order['needsApproval'] ?? false) && $status !== Status::ORDER_CANCELLED) {
            throw new ApiException(409, 'INVALID_TRANSITION', 'Pesanan pertama meja ini menunggu persetujuan Waiter.');
        }

        $now = CarbonImmutable::now();
        $history = $order['statusHistory'] ?? [];
        $history[] = ['status' => $status, 'at' => $now, 'by' => $auth->userId];

        $changes = ['orderStatus' => $status, 'statusHistory' => $history, 'updatedAt' => $now];
        $this->orders->update($orderId, $changes);

        return array_merge($order, $changes);
    }

    /** Persetujuan Waiter untuk pesanan pertama (mitigasi penyalahgunaan QR). */
    public function approve(string $orderId): array
    {
        $order = $this->orders->findOrFail($orderId, message: 'Pesanan tidak ditemukan.');
        if (! ($order['needsApproval'] ?? false)) {
            throw new ApiException(409, 'INVALID_TRANSITION', 'Pesanan ini tidak memerlukan persetujuan.');
        }

        $changes = ['needsApproval' => false, 'updatedAt' => CarbonImmutable::now()];
        $this->orders->update($orderId, $changes);

        return array_merge($order, $changes);
    }

    /**
     * Daftar pesanan staff (FR-003/FR-012). Filter: status (bisa beberapa,
     * dipisah koma), tableNumber, sessionId, from, to.
     */
    public function list(array $filters, int $limit, ?string $cursor): array
    {
        $query = $this->orders->query();
        $ascending = false;

        if (! empty($filters['status'])) {
            $statuses = array_values(array_intersect(explode(',', $filters['status']), Status::ORDER_STATUSES));
            count($statuses) === 1
                ? $query->where('orderStatus', '==', $statuses[0])
                : $query->where('orderStatus', 'in', $statuses);
            // Antrean dapur dibaca dari yang terlama.
            $ascending = array_diff($statuses, ['PENDING', 'PREPARING', 'READY']) === [];
        }
        if (! empty($filters['sessionId'])) {
            $query->where('sessionId', '==', $filters['sessionId']);
        }
        if (! empty($filters['tableNumber'])) {
            $query->where('tableNumber', '==', (int) $filters['tableNumber']);
        }
        if (! empty($filters['from'])) {
            $query->where('createdAt', '>=', CarbonImmutable::parse($filters['from'])->startOfDay());
        }
        if (! empty($filters['to'])) {
            $query->where('createdAt', '<', CarbonImmutable::parse($filters['to'])->addDay()->startOfDay());
        }

        $query->orderBy('createdAt', $ascending ? 'asc' : 'desc');

        return $this->orders->paginate($query, $limit, $cursor);
    }
}
