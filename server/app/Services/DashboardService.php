<?php

namespace App\Services;

use App\Repositories\DailyStatsRepository;
use App\Repositories\MenuRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\SessionRepository;
use App\Support\Status;
use Carbon\CarbonImmutable;

/** Ringkasan & grafik dashboard (FR-004), membaca agregat daily_stats. */
class DashboardService
{
    public function __construct(
        private readonly DailyStatsRepository $stats,
        private readonly OrderRepository $orders,
        private readonly SessionRepository $sessions,
        private readonly PaymentRepository $payments,
        private readonly MenuRepository $menus,
        private readonly DeliverySalesService $deliverySales,
    ) {}

    public function summary(): array
    {
        $today = CarbonImmutable::today();
        $stats = $this->stats->find($today->format('Y-m-d'));
        $todayOrders = $this->orders->between($today, $today->addDay());

        $statusCounts = array_fill_keys(Status::ORDER_STATUSES, 0);
        foreach ($todayOrders as $order) {
            $statusCounts[$order['orderStatus']]++;
        }

        return [
            'date' => $today->format('Y-m-d'),
            'salesToday' => (int) ($stats['totalSales'] ?? 0),
            'paidSessionsToday' => (int) ($stats['paidSessions'] ?? 0),
            'ordersToday' => count($todayOrders),
            'activeTables' => count(array_filter(
                $this->sessions->get($this->sessions->query()->where('status', 'in', [Status::SESSION_ACTIVE, Status::SESSION_BILL_REQUESTED])),
                fn ($session) => $session['tableId'] !== null,
            )),
            'pendingOrders' => $this->orders->count($this->orders->query()->where('orderStatus', '==', Status::ORDER_PENDING)),
            'billRequests' => $this->sessions->count(
                $this->sessions->query()->where('status', '==', Status::SESSION_BILL_REQUESTED)
            ),
            'orderStatus' => array_map(
                fn ($status, $count) => ['status' => $status, 'count' => $count],
                array_keys($statusCounts),
                array_values($statusCounts),
            ),
        ];
    }

    /** @return list<array{date: string, totalSales: int, paidSessions: int}> */
    public function sales(int $days): array
    {
        $dates = $this->dateRange($days);
        $docs = $this->stats->forDates($dates);

        return array_map(fn ($date) => [
            'date' => $date,
            'totalSales' => (int) ($docs[$date]['totalSales'] ?? 0),
            'paidSessions' => (int) ($docs[$date]['paidSessions'] ?? 0),
        ], $dates);
    }

    /** @return list<array{menuId: string, name: string, quantity: int}> */
    public function topMenus(int $days, int $limit = 5): array
    {
        $docs = $this->stats->forDates($this->dateRange($days));

        $counts = [];
        foreach ($docs as $doc) {
            foreach ($doc['itemCounts'] ?? [] as $menuId => $qty) {
                $counts[$menuId] = ($counts[$menuId] ?? 0) + (int) $qty;
            }
        }
        arsort($counts);
        $counts = array_slice($counts, 0, $limit, true);
        $menus = $this->menus->findMany(array_map('strval', array_keys($counts)));

        return array_map(fn ($menuId, $qty) => [
            'menuId' => (string) $menuId,
            'name' => $menus[$menuId]['name'] ?? 'Menu terhapus',
            'quantity' => $qty,
        ], array_keys($counts), array_values($counts));
    }

    /**
     * Laporan harian: agregat semua channel (meja, bungkus, online), daftar
     * pembayaran, rincian per metode, per channel, dan per platform online
     * (kotor, komisi, bersih). "delivery" berisi impor CSV yang tidak cocok
     * dengan pesanan kasir dan tidak dihitung ke totalSales.
     */
    public function daily(CarbonImmutable $date): array
    {
        $start = $date->startOfDay();
        $payments = $this->payments->paidBetween($start, $start->addDay());
        $stats = $this->stats->find($start->format('Y-m-d'));

        $byMethod = array_fill_keys(Status::PAYMENT_METHODS, ['count' => 0, 'total' => 0]);
        $byChannel = array_fill_keys(Status::CHANNELS, ['count' => 0, 'total' => 0]);
        $byPlatform = array_fill_keys(Status::PLATFORMS, ['count' => 0, 'gross' => 0, 'commission' => 0, 'net' => 0, 'unreconciled' => 0]);
        foreach ($payments as $p) {
            $amount = (int) $p['totalAmount'];
            $byMethod[$p['method']]['count']++;
            $byMethod[$p['method']]['total'] += $amount;

            $channel = $p['channel'] ?? Status::CHANNEL_DINE_IN;
            $byChannel[$channel]['count']++;
            $byChannel[$channel]['total'] += $amount;

            if ($channel === Status::CHANNEL_ONLINE && isset($byPlatform[$p['platform'] ?? ''])) {
                $platform = &$byPlatform[$p['platform']];
                $gross = isset($p['settlement']['gross']) ? max($amount, (int) $p['settlement']['gross']) : $amount;
                $commission = (int) ($p['commission'] ?? 0);
                $net = isset($p['netAmount']) ? max(0, (int) $p['netAmount']) : max(0, $gross - $commission);
                $platform['count']++;
                $platform['gross'] += $gross;
                $platform['commission'] += $commission;
                $platform['net'] += $net;
                // Komisi belum diketahui (belum diisi kasir / belum ada CSV).
                $platform['unreconciled'] += ($p['commission'] ?? null) === null ? 1 : 0;
                unset($platform);
            }
        }

        $itemCounts = $stats['itemCounts'] ?? [];
        arsort($itemCounts);
        $menus = $this->menus->findMany(array_map('strval', array_keys($itemCounts)));

        return [
            'date' => $start->format('Y-m-d'),
            'totalSales' => (int) ($stats['totalSales'] ?? 0),
            'paidSessions' => (int) ($stats['paidSessions'] ?? 0),
            'byMethod' => $byMethod,
            'byChannel' => $byChannel,
            'byPlatform' => $byPlatform,
            'items' => array_map(fn ($menuId, $qty) => [
                'menuId' => (string) $menuId,
                'name' => $menus[$menuId]['name'] ?? 'Menu terhapus',
                'quantity' => (int) $qty,
                'price' => (int) ($menus[$menuId]['price'] ?? 0),
            ], array_keys($itemCounts), array_values($itemCounts)),
            'payments' => $payments,
            'delivery' => $this->deliverySales->daily($start->format('Y-m-d')),
        ];
    }

    /** @return list<string> tanggal Y-m-d dari (hari ini - days + 1) sampai hari ini */
    private function dateRange(int $days): array
    {
        $days = max(1, min($days, 90));
        $today = CarbonImmutable::today();

        return array_map(fn ($i) => $today->subDays($days - 1 - $i)->format('Y-m-d'), range(0, $days - 1));
    }
}
