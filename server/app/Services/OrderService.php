<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Repositories\MenuRepository;
use App\Repositories\OrderRepository;
use App\Repositories\SessionRepository;
use App\Support\AuthContext;
use App\Support\Firestore\FirestoreClient;
use App\Support\Firestore\Transaction;
use App\Support\Status;
use Carbon\CarbonImmutable;

class OrderService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly MenuRepository $menus,
        private readonly SessionRepository $sessions,
        private readonly FirestoreClient $db,
    ) {}

    /**
     * Membuat pesanan (FR-007/FR-008). Harga & nomor meja selalu diambil dari server.
     *
     * @param  list<array{menuId: string, quantity: int, notes?: ?string, variants?: list<array{name: string, label: string}>}>  $items
     */
    public function place(array $session, array $items): array
    {
        $this->assertOrderable($session);
        ['orderItems' => $orderItems, 'subtotal' => $subtotal] = $this->buildItems($items);

        return $this->db->transaction(function (Transaction $tx) use ($session, $orderItems, $subtotal) {
            $session = $this->sessions->findOrFail($session['id'], $tx);
            $this->assertOrderable($session);
            $channel = $session['channel'] ?? Status::CHANNEL_DINE_IN;
            $needsApproval = $channel === Status::CHANNEL_TAKEAWAY || (
                ($session['requiresFirstOrderApproval'] ?? false)
                && ! $this->orders->forSession($session['id'], $tx)
            );
            $now = CarbonImmutable::now();
            $tx->update('table_sessions', $session['id'], ['lastOrderAt' => $now]);

            return $this->createOrder($tx, $session, $orderItems, $subtotal, $needsApproval, null, $now);
        });
    }

    /**
     * Menulis dokumen pesanan di dalam transaksi. Label channel/platform
     * disalin dari sesi agar dapur & laporan tidak perlu membaca sesi.
     */
    public function createOrder(Transaction $tx, array $session, array $orderItems, int $subtotal, bool $needsApproval, ?string $staffId, CarbonImmutable $now): array
    {
        return $tx->create('orders', [
            'sessionId' => $session['id'],
            'channel' => $session['channel'] ?? Status::CHANNEL_DINE_IN,
            'pickupCode' => $session['pickupCode'] ?? null,
            'tableNumber' => $session['tableNumber'],
            'customerName' => $session['customerName'] ?? null,
            'platform' => $session['platform'] ?? null,
            'externalOrderId' => $session['externalOrderId'] ?? null,
            'orderItems' => $orderItems,
            'subtotal' => $subtotal,
            'orderStatus' => Status::ORDER_PENDING,
            'needsApproval' => $needsApproval,
            'statusHistory' => [['status' => Status::ORDER_PENDING, 'at' => $now, 'by' => $staffId]],
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
    }

    /**
     * Memvalidasi menu & varian lalu menghitung harga dari database.
     *
     * @return array{orderItems: list<array>, subtotal: int}
     */
    public function buildItems(array $items): array
    {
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

        return ['orderItems' => $orderItems, 'subtotal' => $subtotal];
    }

    private function assertOrderable(array $session): void
    {
        if ($session['status'] === Status::SESSION_BILL_REQUESTED) {
            throw new ApiException(403, 'SESSION_LOCKED', 'Sesi sudah meminta tagihan. Hubungi staf untuk menambah pesanan.');
        }
        if ($session['status'] !== Status::SESSION_ACTIVE || $session['expiresAt'] <= CarbonImmutable::now()) {
            throw ApiException::sessionExpired();
        }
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
                'channel' => $session['channel'] ?? 'DINE_IN',
                'pickupCode' => $session['pickupCode'] ?? null,
                'customerName' => $session['customerName'] ?? null,
                'status' => $session['status'],
                'paymentMethod' => $session['paymentMethod'] ?? null,
            ],
            'orders' => $orders,
            'total' => OrderRepository::billTotal($orders),
        ];
    }

    public function changeStatus(string $orderId, string $status, AuthContext $auth): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($orderId, $status, $auth) {
            $order = $this->orders->findOrFail($orderId, $tx, 'Pesanan tidak ditemukan.');
            if (! Status::canTransitionOrder($order['orderStatus'], $status)) {
                throw ApiException::invalidTransition($order['orderStatus'], $status);
            }

            if (($order['needsApproval'] ?? false) && $status !== Status::ORDER_CANCELLED) {
                throw new ApiException(409, 'INVALID_TRANSITION', 'Pesanan ini menunggu persetujuan staf.');
            }
            // Bungkus/online diserahkan lewat handover() (cek kode ambil), bukan "diantar ke meja".
            if ($status === Status::ORDER_DELIVERED && ! self::isDineIn($order)) {
                throw new ApiException(409, 'INVALID_TRANSITION', 'Pesanan bungkus/online diselesaikan lewat aksi serah terima.');
            }
            if ($status === Status::ORDER_CANCELLED) {
                $session = $this->sessions->findOrFail($order['sessionId'], $tx);
                if (TableSessionService::isPaid($session)) {
                    throw new ApiException(409, 'ORDER_ALREADY_PAID', 'Pesanan yang sudah dibayar tidak bisa dibatalkan.');
                }
                // Membatalkan pesanan saat Midtrans menunggu akan membuat jumlah tagihan berbeda dari yang dibayar.
                $onlinePayment = empty($session['onlinePaymentId']) ? null : $tx->get('payments', $session['onlinePaymentId']);
                if ($onlinePayment && in_array($onlinePayment['status'] ?? null, ['CREATING', 'PENDING'], true)) {
                    throw new ApiException(409, 'PAYMENT_PENDING', 'Pembayaran online masih menunggu hasil dari Midtrans.');
                }
            }

            $now = CarbonImmutable::now();
            $history = $order['statusHistory'] ?? [];
            $history[] = ['status' => $status, 'at' => $now, 'by' => $auth->userId];

            $changes = ['orderStatus' => $status, 'statusHistory' => $history, 'updatedAt' => $now];
            $tx->update('orders', $orderId, $changes);

            // Bila semua pesanan pada sesi bungkus kasir dibatalkan dari dapur, tutup sesi agar tidak nyangkut Rp 0 di kasir.
            if (
                $status === Status::ORDER_CANCELLED
                && isset($session)
                && TableSessionService::isCashierOrder($session)
                && $session['status'] === Status::SESSION_BILL_REQUESTED
            ) {
                $remaining = array_filter(
                    $this->orders->forSession($session['id'], $tx),
                    fn ($o) => $o['id'] !== $orderId && $o['orderStatus'] !== Status::ORDER_CANCELLED,
                );
                if ($remaining === []) {
                    $tx->update('table_sessions', $session['id'], [
                        'status' => Status::SESSION_CLOSED,
                        'closedAt' => $now,
                        'forceClosedBy' => $auth->userId,
                    ]);
                }
            }

            return array_merge($order, $changes);
        });
    }

    /**
     * Serah terima pesanan tanpa meja: bungkus diambil pelanggan, online diserahkan ke driver.
     * Hanya READY -> DELIVERED. Tidak membaca/mengubah sesi, pembayaran, shift, atau laporan,
     * sehingga boleh sebelum maupun sesudah lunas (sesi online sudah CLOSED sejak dibuat).
     * Bila kode ambil dikirim untuk pesanan bungkus, harus cocok.
     */
    public function handover(string $orderId, ?string $pickupCode, AuthContext $auth): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($orderId, $pickupCode, $auth) {
            $order = $this->orders->findOrFail($orderId, $tx, 'Pesanan tidak ditemukan.');
            if (self::isDineIn($order)) {
                throw new ApiException(409, 'INVALID_TRANSITION', 'Pesanan makan di tempat ditandai diantar oleh pelayan.');
            }
            if ($order['orderStatus'] !== Status::ORDER_READY) {
                throw ApiException::invalidTransition($order['orderStatus'], Status::ORDER_DELIVERED);
            }
            if ($order['channel'] === Status::CHANNEL_TAKEAWAY) {
                $session = $this->sessions->findOrFail($order['sessionId'], $tx, 'Sesi tidak ditemukan.');
                if (! TableSessionService::isPaid($session)) {
                    throw new ApiException(409, 'SESSION_NOT_PAID', 'Pesanan bungkus belum dibayar. Konfirmasi pembayaran di kasir sebelum serah terima.');
                }
            }

            $code = $pickupCode === null ? '' : strtoupper(trim($pickupCode));
            if ($code !== '' && $order['channel'] === Status::CHANNEL_TAKEAWAY && $code !== strtoupper((string) ($order['pickupCode'] ?? ''))) {
                throw new ApiException(422, 'PICKUP_CODE_MISMATCH', 'Kode ambil tidak cocok dengan pesanan ini.', [
                    'pickupCode' => ['Kode ambil tidak cocok.'],
                ]);
            }

            $now = CarbonImmutable::now();
            $history = $order['statusHistory'] ?? [];
            $history[] = ['status' => Status::ORDER_DELIVERED, 'at' => $now, 'by' => $auth->userId];

            $changes = ['orderStatus' => Status::ORDER_DELIVERED, 'statusHistory' => $history, 'handedOverAt' => $now, 'updatedAt' => $now];
            $tx->update('orders', $orderId, $changes);

            return array_merge($order, $changes);
        });
    }

    public static function isDineIn(array $order): bool
    {
        return ($order['channel'] ?? Status::CHANNEL_DINE_IN) === Status::CHANNEL_DINE_IN;
    }

    /** Persetujuan Waiter untuk pesanan pertama (mitigasi penyalahgunaan QR). */
    public function approve(string $orderId): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($orderId) {
            $order = $this->orders->findOrFail($orderId, $tx, 'Pesanan tidak ditemukan.');
            if (! ($order['needsApproval'] ?? false) || $order['orderStatus'] !== Status::ORDER_PENDING) {
                throw new ApiException(409, 'INVALID_TRANSITION', 'Pesanan ini tidak memerlukan persetujuan.');
            }

            $changes = ['needsApproval' => false, 'updatedAt' => CarbonImmutable::now()];
            $tx->update('orders', $orderId, $changes);

            return array_merge($order, $changes);
        });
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
