<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Support\AuthContext;
use App\Support\Firestore\FirestoreClient;
use App\Support\Firestore\Query;
use App\Support\Firestore\Transaction;
use App\Support\Status;
use Carbon\CarbonImmutable;

class ShiftService
{
    private const SHIFTS = 'cashier_shifts';

    private const EXPENSES = 'shift_expenses';

    public function __construct(private readonly FirestoreClient $db) {}

    public function active(): ?array
    {
        $id = $this->db->get('register_state', 'main')['shiftId'] ?? null;

        return $id ? $this->db->get(self::SHIFTS, $id) : null;
    }

    public function recent(): array
    {
        return $this->db->runQuery(Query::from(self::SHIFTS)->orderBy('openedAt', 'desc')->limit(50));
    }

    public function details(string $id): array
    {
        $shift = $this->db->get(self::SHIFTS, $id) ?? throw ApiException::notFound('Shift tidak ditemukan.');
        $expenses = $this->db->runQuery(Query::from(self::EXPENSES)->where('shiftId', '==', $id));
        // Hanya pembayaran lunas; percobaan Midtrans yang belum/gagal tidak dihitung.
        $payments = array_values(array_filter(
            $this->db->runQuery(Query::from('payments')->where('shiftId', '==', $id)),
            fn ($p) => ($p['status'] ?? 'PAID') === 'PAID',
        ));
        usort($expenses, fn ($a, $b) => $b['createdAt'] <=> $a['createdAt']);
        usort($payments, fn ($a, $b) => $b['paidAt'] <=> $a['paidAt']);

        return ['shift' => $shift, 'expenses' => $expenses, 'payments' => $payments];
    }

    public function open(AuthContext $staff, string $period, int $openingCash, ?string $note): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($staff, $period, $openingCash, $note) {
            $register = $tx->get('register_state', 'main');
            if ($register['shiftId'] ?? null) {
                throw new ApiException(409, 'SHIFT_ALREADY_OPEN', 'Tutup shift yang sedang berjalan sebelum membuka shift baru.');
            }
            $previousId = $register['lastClosedShiftId'] ?? null;
            $previousCash = $previousId ? ($tx->get(self::SHIFTS, $previousId)['actualCash'] ?? null) : null;
            $handoverDifference = $previousCash === null ? null : $openingCash - $previousCash;
            if ($handoverDifference && blank($note)) {
                throw ApiException::validation('Jelaskan jika kas awal berbeda dari kas aktual shift sebelumnya.');
            }

            $shift = $tx->create(self::SHIFTS, [
                'period' => $period,
                'status' => 'OPEN',
                'openedAt' => CarbonImmutable::now(),
                'openedBy' => $staff->userId,
                'openedByName' => $staff->user['name'],
                'openingCash' => $openingCash,
                'previousShiftId' => $previousId,
                'previousActualCash' => $previousCash,
                'handoverDifference' => $handoverDifference,
                'openingNote' => $note,
                'sales' => array_fill_keys(Status::PAYMENT_METHODS, 0),
                'paymentCount' => 0,
                'cashExpenses' => 0,
                'nonCashExpenses' => 0,
                'expectedCash' => $openingCash,
                'actualCash' => null,
                'difference' => null,
                'closingNote' => null,
                'closedAt' => null,
                'closedBy' => null,
                'closedByName' => null,
            ]);
            $tx->set('register_state', 'main', ['shiftId' => $shift['id'], 'lastClosedShiftId' => $previousId]);

            return $shift;
        });
    }

    public function recordPayment(Transaction $tx, string $staffId, string $method, int $amount, ?string $shiftId): string
    {
        $shift = $this->requireActive($tx, $staffId, $shiftId);
        $this->addSale($tx, $shift, $method, $amount);

        return $shift['id'];
    }

    /** Memastikan staf memegang shift aktif sebelum memulai pembayaran yang belum lunas (Midtrans di kasir). */
    public function assertActive(Transaction $tx, string $staffId): void
    {
        $this->requireActive($tx, $staffId, null);
    }

    /**
     * Pembayaran yang dikonfirmasi gateway (Midtrans), bukan kasir. Notifikasi bisa
     * datang kapan saja, jadi shift tidak diwajibkan dan tidak dicek pemiliknya:
     * bila ada shift OPEN, penjualan non-tunai dicatat di sana (expectedCash tidak
     * berubah); bila tidak ada, pembayaran tetap sah tanpa shift (shiftId null).
     */
    public function recordGatewayPayment(Transaction $tx, string $method, int $amount): ?string
    {
        if ($method === 'CASH') {
            throw new \LogicException('Pembayaran tunai harus dikonfirmasi kasir.');
        }
        $id = $tx->get('register_state', 'main')['shiftId'] ?? null;
        $shift = $id ? $tx->get(self::SHIFTS, $id) : null;
        if (! $shift || $shift['status'] !== 'OPEN') {
            return null;
        }
        $this->addSale($tx, $shift, $method, $amount);

        return $shift['id'];
    }

    private function addSale(Transaction $tx, array $shift, string $method, int $amount): void
    {
        $sales = $shift['sales'];
        // Shift lama belum punya kunci PLATFORM.
        $sales[$method] = ($sales[$method] ?? 0) + $amount;
        $tx->update(self::SHIFTS, $shift['id'], [
            'sales' => $sales,
            'paymentCount' => $shift['paymentCount'] + 1,
            // Rekonsiliasi kas laci hanya dari pembayaran tunai; PLATFORM & non-tunai tidak masuk laci.
            'expectedCash' => $shift['expectedCash'] + ($method === 'CASH' ? $amount : 0),
        ]);
    }

    /** Membalik pencatatan pembayaran pada shift saat transaksi online di-void. */
    public function reversePayment(Transaction $tx, ?string $shiftId, string $method, int $amount): void
    {
        if (! $shiftId) {
            return;
        }
        $shift = $tx->get(self::SHIFTS, $shiftId);
        if (! $shift) {
            return;
        }
        $sales = $shift['sales'];
        $sales[$method] = max(0, ($sales[$method] ?? 0) - $amount);
        $tx->update(self::SHIFTS, $shiftId, [
            'sales' => $sales,
            'paymentCount' => max(0, ((int) ($shift['paymentCount'] ?? 0)) - 1),
            'expectedCash' => $shift['expectedCash'] - ($method === 'CASH' ? $amount : 0),
        ]);
    }

    public function addExpense(string $shiftId, AuthContext $staff, array $input): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($shiftId, $staff, $input) {
            $id = hash('sha256', $shiftId.':'.$input['requestId']);
            $expense = [
                'shiftId' => $shiftId,
                'description' => $input['description'],
                'amount' => (int) $input['amount'],
                'method' => $input['method'],
                'createdBy' => $staff->userId,
            ];

            $previous = $tx->get(self::EXPENSES, $id);
            if ($previous) {
                if (array_intersect_key($previous, $expense) != $expense) {
                    throw new ApiException(409, 'EXPENSE_CONFLICT', 'Referensi pengeluaran sudah digunakan.');
                }

                return $previous;
            }

            $shift = $this->requireActive($tx, $staff->userId, $shiftId);
            $cash = $expense['method'] === 'CASH';
            $field = $cash ? 'cashExpenses' : 'nonCashExpenses';
            $tx->update(self::SHIFTS, $shiftId, [
                $field => $shift[$field] + $expense['amount'],
                'expectedCash' => $shift['expectedCash'] - ($cash ? $expense['amount'] : 0),
            ]);

            return $tx->create(self::EXPENSES, $expense + ['createdAt' => CarbonImmutable::now()], $id);
        });
    }

    public function close(string $id, AuthContext $staff, int $actualCash, ?string $note): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($id, $staff, $actualCash, $note) {
            $shift = $this->requireActive($tx, $staff->userId, $id, $staff->role === 'admin');
            $difference = $actualCash - $shift['expectedCash'];
            if ($difference !== 0 && blank($note)) {
                throw ApiException::validation('Isi catatan penutupan jika kas aktual berbeda dari saldo yang diharapkan.');
            }

            $changes = [
                'status' => 'CLOSED',
                'actualCash' => $actualCash,
                'difference' => $difference,
                'closingNote' => $note,
                'closedAt' => CarbonImmutable::now(),
                'closedBy' => $staff->userId,
                'closedByName' => $staff->user['name'],
            ];
            $tx->update(self::SHIFTS, $id, $changes);
            $tx->set('register_state', 'main', ['shiftId' => null, 'lastClosedShiftId' => $id]);

            return array_replace($shift, $changes);
        });
    }

    private function requireActive(Transaction $tx, string $staffId, ?string $expectedId, bool $adminClosing = false): array
    {
        $id = $tx->get('register_state', 'main')['shiftId'] ?? null;
        if (! $id) {
            throw new ApiException(409, 'SHIFT_REQUIRED', 'Buka shift kasir terlebih dahulu.');
        }
        if ($expectedId !== null && $expectedId !== $id) {
            throw new ApiException(409, 'SHIFT_CHANGED', 'Shift aktif sudah berubah. Muat ulang halaman dan periksa kembali.');
        }

        $shift = $tx->get(self::SHIFTS, $id);
        if (! $shift || $shift['status'] !== 'OPEN') {
            throw new ApiException(409, 'SHIFT_REQUIRED', 'Shift kasir sudah berakhir.');
        }
        if ($shift['openedBy'] !== $staffId && ! $adminClosing) {
            throw ApiException::forbidden('Shift aktif dimiliki kasir lain. Selesaikan serah terima shift terlebih dahulu.');
        }

        return $shift;
    }
}
