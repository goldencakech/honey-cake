<?php

namespace App\Repositories;

use App\Support\Firestore\FirestoreValue;
use App\Support\Firestore\Transaction;

class DailyStatsRepository extends FirestoreRepository
{
    protected const COLLECTION = 'daily_stats';

    /**
     * Menambah agregat harian secara atomik (dipanggil di dalam transaksi penutupan sesi).
     *
     * @param  array<string, int>  $itemCounts  menuId => jumlah terjual
     */
    public function record(Transaction $tx, string $date, int $sales, array $itemCounts): void
    {
        $increments = [
            'totalSales' => $sales,
            'paidSessions' => 1,
        ];

        foreach ($itemCounts as $menuId => $qty) {
            $increments[FirestoreValue::fieldPath('itemCounts', (string) $menuId)] = $qty;
        }

        $tx->increment(self::COLLECTION, $date, ['date' => $date], $increments);
    }

    /**
     * Membalik agregat harian saat pesanan online di-void oleh kasir/admin.
     *
     * @param  array<string, int>  $itemCounts  menuId => jumlah yang dibatalkan
     */
    public function reverse(Transaction $tx, string $date, int $sales, array $itemCounts): void
    {
        $decrements = [
            'totalSales' => -$sales,
            'paidSessions' => -1,
        ];

        foreach ($itemCounts as $menuId => $qty) {
            $decrements[FirestoreValue::fieldPath('itemCounts', (string) $menuId)] = -$qty;
        }

        $tx->increment(self::COLLECTION, $date, ['date' => $date], $decrements);
    }

    /** @return array<string, array> tanggal => dokumen */
    public function forDates(array $dates): array
    {
        return $this->findMany($dates);
    }
}
