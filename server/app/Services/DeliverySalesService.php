<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Support\Firestore\FirestoreClient;
use App\Support\Firestore\Query;
use App\Support\Firestore\Transaction;
use App\Support\Status;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

class DeliverySalesService
{
    /** Transaksi CSV yang tidak (atau belum) tercatat sebagai pesanan ONLINE di kasir. */
    public const COLLECTION = 'delivery_sales';

    private const COLUMNS = ['order_id', 'date', 'gross', 'deductions'];

    public function __construct(private readonly FirestoreClient $db) {}

    /**
     * ID dokumen deterministik per platform + ID pesanan eksternal. Dipakai
     * sebagai ID payments pesanan ONLINE dan ID delivery_sales sehingga
     * keduanya bisa dicocokkan tanpa query dan duplikat tertolak.
     */
    public static function key(string $platform, string $externalOrderId): string
    {
        return hash('sha256', $platform.':'.strtoupper(trim($externalOrderId)));
    }

    public function import(string $provider, string $csv, string $staffId): array
    {
        $rows = $this->parseCsv($csv);
        $records = [];
        $duplicates = 0;
        foreach ($rows as $row) {
            $sale = [
                'provider' => $provider,
                'externalOrderId' => strtoupper($row['order_id']),
                'date' => $row['date'],
                'gross' => (int) $row['gross'],
                'deductions' => (int) $row['deductions'],
            ];
            $sale['net'] = $sale['gross'] - $sale['deductions'];
            $id = self::key($provider, $sale['externalOrderId']);
            if (isset($records[$id])) {
                $this->assertSameSale($records[$id], $sale);
                $duplicates++;
            }
            $records[$id] = $sale;
        }

        return $this->db->transaction(function (Transaction $tx) use ($records, $staffId, $duplicates) {
            $ids = array_keys($records);
            $previous = $tx->getMany(self::COLLECTION, $ids);
            $payments = $tx->getMany('payments', $ids);
            $added = 0;
            $reconciled = 0;
            $now = CarbonImmutable::now();
            foreach ($records as $id => $sale) {
                // Pesanan sudah dicatat kasir sebagai ONLINE: perbarui komisinya saja,
                // jangan menambah penjualan baru (hindari hitung ganda).
                $payment = $payments[$id] ?? null;
                if ($payment && ($payment['channel'] ?? null) === Status::CHANNEL_ONLINE) {
                    $settlement = ['gross' => $sale['gross'], 'deductions' => $sale['deductions'], 'net' => $sale['net'], 'date' => $sale['date']];
                    if (($payment['settlement'] ?? null) == $settlement) {
                        $duplicates++;

                        continue;
                    }
                    $baseGross = max((int) $payment['totalAmount'], $sale['gross']);
                    $tx->update('payments', $id, [
                        'commission' => $sale['deductions'],
                        'netAmount' => max(0, $baseGross - $sale['deductions']),
                        'settlement' => $settlement,
                        'reconciledAt' => $now,
                        'reconciledBy' => $staffId,
                    ]);
                    $reconciled++;

                    continue;
                }
                if (isset($previous[$id])) {
                    $this->assertSameSale($previous[$id], $sale);
                    $duplicates++;

                    continue;
                }
                $tx->create(self::COLLECTION, $sale + ['importedBy' => $staffId, 'importedAt' => $now], $id);
                $added++;
            }

            return ['added' => $added, 'duplicates' => $duplicates, 'reconciled' => $reconciled];
        });
    }

    public function daily(string $date): array
    {
        $sales = $this->db->runQuery(Query::from(self::COLLECTION)->where('date', '==', $date));
        $totals = array_fill_keys(Status::PLATFORMS,['count' => 0, 'gross' => 0, 'deductions' => 0, 'net' => 0]);
        foreach ($sales as $sale) {
            $total = &$totals[$sale['provider']];
            $total['count']++;
            foreach (['gross', 'deductions', 'net'] as $field) {
                $total[$field] += $sale[$field];
            }
            unset($total);
        }

        return ['byProvider' => $totals, 'sales' => $sales];
    }

    private function parseCsv(string $csv): array
    {
        $file = fopen('php://temp', 'r+');
        fwrite($file, $csv);
        rewind($file);

        try {
            $header = fgetcsv($file, escape: '');
            if (is_array($header)) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
            }
            if ($header !== self::COLUMNS) {
                throw ApiException::validation('Header CSV harus berurutan: order_id,date,gross,deductions.');
            }

            $rows = [];
            $line = 1;
            while (($values = fgetcsv($file, escape: '')) !== false) {
                $line++;
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count(self::COLUMNS) || count($rows) >= 100) {
                    throw ApiException::validation("Baris {$line} salah format atau file berisi lebih dari 100 transaksi.");
                }
                $row = array_combine(self::COLUMNS, array_map('trim', $values));
                $validator = Validator::make($row, [
                    'order_id' => ['required', 'regex:/^[A-Za-z0-9_.:#\/-]{1,120}$/'],
                    'date' => 'required|date_format:Y-m-d',
                    'gross' => 'required|integer|between:1,1000000000',
                    'deductions' => 'required|integer|min:0|lte:gross',
                ]);
                if ($validator->fails()) {
                    throw ApiException::validation("Baris {$line}: periksa ID, tanggal, dan nominal rupiah tanpa pemisah ribuan.");
                }
                $rows[] = $row;
            }
            if ($rows === []) {
                throw ApiException::validation('CSV belum berisi transaksi.');
            }

            return $rows;
        } finally {
            fclose($file);
        }
    }

    private function assertSameSale(array $previous, array $sale): void
    {
        if (array_intersect_key($previous, $sale) != $sale) {
            throw new ApiException(409, 'DELIVERY_SALE_CONFLICT', "Pesanan {$sale['externalOrderId']} sudah tercatat dengan data berbeda.");
        }
    }
}
