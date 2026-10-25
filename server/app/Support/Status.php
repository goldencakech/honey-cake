<?php

namespace App\Support;

/** Konstanta status dan aturan transisi (SDS 3.5.2 & 3.5.3). */
final class Status
{
    public const ROLES = ['admin', 'waiter', 'cashier', 'kitchen'];

    public const SESSION_ACTIVE = 'ACTIVE';

    public const SESSION_BILL_REQUESTED = 'BILL_REQUESTED';

    public const SESSION_CLOSED = 'CLOSED';

    public const SESSION_EXPIRED = 'EXPIRED';

    public const SESSION_STATUSES = ['ACTIVE', 'BILL_REQUESTED', 'CLOSED', 'EXPIRED'];

    public const PAYMENT_METHODS = ['M_BANKING', 'E_WALLET', 'CASH'];

    public const ORDER_PENDING = 'PENDING';

    public const ORDER_PREPARING = 'PREPARING';

    public const ORDER_READY = 'READY';

    public const ORDER_DELIVERED = 'DELIVERED';

    public const ORDER_CANCELLED = 'CANCELLED';

    public const ORDER_STATUSES = ['PENDING', 'PREPARING', 'READY', 'DELIVERED', 'CANCELLED'];

    public const ORDER_TRANSITIONS = [
        'PENDING' => ['PREPARING', 'CANCELLED'],
        'PREPARING' => ['READY', 'CANCELLED'],
        'READY' => ['DELIVERED'],
        'DELIVERED' => [],
        'CANCELLED' => [],
    ];

    public static function canTransitionOrder(string $from, string $to): bool
    {
        return in_array($to, self::ORDER_TRANSITIONS[$from] ?? [], true);
    }
}
