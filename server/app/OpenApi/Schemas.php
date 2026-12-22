<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/** Tag dan skema yang dipakai bersama oleh anotasi Swagger di controller. */
#[OA\Tag(name: 'Auth', description: 'Login dan akun staff yang sedang masuk')]
#[OA\Tag(name: 'Health', description: 'Status server')]
#[OA\Tag(name: 'Menus', description: 'Katalog menu')]
#[OA\Tag(name: 'Categories', description: 'Kategori menu')]
#[OA\Tag(name: 'Customer', description: 'Alur pelanggan: masuk lewat QR, memesan, dan membayar. Memakai customerAuth')]
#[OA\Tag(name: 'Tables', description: 'Meja dan pembuatan QR')]
#[OA\Tag(name: 'Sessions', description: 'Sesi meja untuk staff')]
#[OA\Tag(name: 'Orders', description: 'Pesanan untuk staff')]
#[OA\Tag(name: 'Cashier', description: 'Pesanan bungkus dan aplikasi online yang dibuat kasir')]
#[OA\Tag(name: 'Shifts', description: 'Shift dan kas laci')]
#[OA\Tag(name: 'Payments', description: 'Pembayaran Midtrans')]
#[OA\Tag(name: 'Dashboard', description: 'Ringkasan penjualan')]
#[OA\Tag(name: 'Reports', description: 'Laporan harian dan impor penjualan')]
#[OA\Tag(name: 'Users', description: 'Akun staff (admin)')]
#[OA\Schema(schema: 'Error', type: 'object', properties: [
    new OA\Property(property: 'success', type: 'boolean', example: false),
    new OA\Property(property: 'error', type: 'object', properties: [
        new OA\Property(property: 'code', type: 'string', example: 'VALIDATION_ERROR'),
        new OA\Property(property: 'message', type: 'string'),
        new OA\Property(property: 'details', type: 'object', nullable: true),
    ]),
])]
#[OA\Schema(schema: 'PageMeta', type: 'object', properties: [
    new OA\Property(property: 'nextCursor', type: 'string', nullable: true, description: 'Kirim sebagai ?cursor= untuk halaman berikutnya; null bila habis'),
    new OA\Property(property: 'count', type: 'integer', example: 20),
])]
#[OA\Schema(schema: 'User', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'name', type: 'string', example: 'Budi'),
    new OA\Property(property: 'email', type: 'string', format: 'email'),
    new OA\Property(property: 'role', type: 'string', enum: ['admin', 'waiter', 'cashier', 'kitchen'], nullable: true),
    new OA\Property(property: 'isActive', type: 'boolean'),
    new OA\Property(property: 'createdAt', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'updatedAt', type: 'string', format: 'date-time', nullable: true),
])]
#[OA\Schema(schema: 'Category', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'name', type: 'string', example: 'Dessert'),
    new OA\Property(property: 'sortOrder', type: 'integer', example: 1),
    new OA\Property(property: 'isDeleted', type: 'boolean'),
])]
#[OA\Schema(schema: 'VariantOption', type: 'object', properties: [
    new OA\Property(property: 'label', type: 'string', example: 'Large'),
    new OA\Property(property: 'extraPrice', type: 'integer', example: 5000),
])]
#[OA\Schema(schema: 'VariantGroup', type: 'object', properties: [
    new OA\Property(property: 'name', type: 'string', example: 'Ukuran'),
    new OA\Property(property: 'options', type: 'array', items: new OA\Items(ref: '#/components/schemas/VariantOption')),
])]
#[OA\Schema(schema: 'Menu', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'name', type: 'string', example: 'Honey Roll Cake'),
    new OA\Property(property: 'categoryId', type: 'string'),
    new OA\Property(property: 'price', type: 'integer', example: 35000),
    new OA\Property(property: 'description', type: 'string', nullable: true),
    new OA\Property(property: 'imageUrl', type: 'string', nullable: true),
    new OA\Property(property: 'isAvailable', type: 'boolean'),
    new OA\Property(property: 'variants', type: 'array', items: new OA\Items(ref: '#/components/schemas/VariantGroup')),
    new OA\Property(property: 'createdAt', type: 'string', format: 'date-time'),
    new OA\Property(property: 'updatedAt', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'SelectedVariant', type: 'object', properties: [
    new OA\Property(property: 'name', type: 'string', example: 'Ukuran'),
    new OA\Property(property: 'label', type: 'string', example: 'Large'),
    new OA\Property(property: 'extraPrice', type: 'integer', example: 5000),
])]
#[OA\Schema(schema: 'OrderItem', type: 'object', properties: [
    new OA\Property(property: 'menuId', type: 'string'),
    new OA\Property(property: 'name', type: 'string', example: 'Honey Roll Cake'),
    new OA\Property(property: 'unitPrice', type: 'integer', example: 35000),
    new OA\Property(property: 'selectedVariants', type: 'array', items: new OA\Items(ref: '#/components/schemas/SelectedVariant')),
    new OA\Property(property: 'quantity', type: 'integer', example: 2),
    new OA\Property(property: 'notes', type: 'string', nullable: true),
    new OA\Property(property: 'lineTotal', type: 'integer', example: 80000),
])]
#[OA\Schema(schema: 'StatusHistory', type: 'object', properties: [
    new OA\Property(property: 'status', type: 'string', enum: ['PENDING', 'PREPARING', 'READY', 'DELIVERED', 'CANCELLED']),
    new OA\Property(property: 'at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'by', type: 'string', nullable: true),
])]
#[OA\Schema(schema: 'Order', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'sessionId', type: 'string'),
    new OA\Property(property: 'tableNumber', type: 'integer', example: 5, nullable: true),
    new OA\Property(property: 'channel', type: 'string', enum: ['DINE_IN', 'TAKEAWAY', 'ONLINE']),
    new OA\Property(property: 'pickupCode', type: 'string', nullable: true),
    new OA\Property(property: 'customerName', type: 'string', nullable: true),
    new OA\Property(property: 'platform', type: 'string', enum: ['GOFOOD', 'GRABFOOD', 'SHOPEEFOOD'], nullable: true),
    new OA\Property(property: 'externalOrderId', type: 'string', nullable: true),
    new OA\Property(property: 'orderItems', type: 'array', items: new OA\Items(ref: '#/components/schemas/OrderItem')),
    new OA\Property(property: 'subtotal', type: 'integer', example: 80000),
    new OA\Property(property: 'orderStatus', type: 'string', enum: ['PENDING', 'PREPARING', 'READY', 'DELIVERED', 'CANCELLED']),
    new OA\Property(property: 'needsApproval', type: 'boolean'),
    new OA\Property(property: 'statusHistory', type: 'array', items: new OA\Items(ref: '#/components/schemas/StatusHistory')),
    new OA\Property(property: 'handedOverAt', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'createdAt', type: 'string', format: 'date-time'),
    new OA\Property(property: 'updatedAt', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'Session', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'tableId', type: 'string', nullable: true),
    new OA\Property(property: 'tableNumber', type: 'integer', example: 5, nullable: true),
    new OA\Property(property: 'channel', type: 'string', enum: ['DINE_IN', 'TAKEAWAY', 'ONLINE']),
    new OA\Property(property: 'source', type: 'string', nullable: true, description: 'CASHIER untuk pesanan yang dibuat kasir'),
    new OA\Property(property: 'pickupCode', type: 'string', nullable: true),
    new OA\Property(property: 'customerName', type: 'string', nullable: true),
    new OA\Property(property: 'status', type: 'string', enum: ['ACTIVE', 'BILL_REQUESTED', 'CLOSED', 'EXPIRED']),
    new OA\Property(property: 'paymentMethod', type: 'string', enum: ['M_BANKING', 'E_WALLET', 'CASH', 'PLATFORM'], nullable: true),
    new OA\Property(property: 'requiresFirstOrderApproval', type: 'boolean'),
    new OA\Property(property: 'createdBy', type: 'string', nullable: true),
    new OA\Property(property: 'onlinePaymentId', type: 'string', nullable: true),
    new OA\Property(property: 'expiresAt', type: 'string', format: 'date-time'),
    new OA\Property(property: 'billRequestedAt', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'createdAt', type: 'string', format: 'date-time'),
    new OA\Property(property: 'closedAt', type: 'string', format: 'date-time', nullable: true),
])]
#[OA\Schema(schema: 'OnlinePayment', type: 'object', properties: [
    new OA\Property(property: 'status', type: 'string', enum: ['CREATING', 'PENDING', 'FAILED', 'PAID']),
    new OA\Property(property: 'totalAmount', type: 'integer', example: 80000),
    new OA\Property(property: 'providerOrderId', type: 'string', nullable: true),
    new OA\Property(property: 'redirectUrl', type: 'string', nullable: true, description: 'Hanya terisi selama PENDING'),
    new OA\Property(property: 'startedByStaff', type: 'boolean', description: 'true bila dimulai kasir, sehingga kasir boleh membatalkannya'),
])]
#[OA\Schema(schema: 'SessionBill', allOf: [
    new OA\Schema(ref: '#/components/schemas/Session'),
    new OA\Schema(type: 'object', properties: [
        new OA\Property(property: 'orders', type: 'array', items: new OA\Items(ref: '#/components/schemas/Order')),
        new OA\Property(property: 'total', type: 'integer', example: 80000),
        new OA\Property(property: 'undeliveredCount', type: 'integer', example: 1),
        new OA\Property(property: 'onlinePayment', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/OnlinePayment')]),
    ]),
])]
#[OA\Schema(schema: 'SessionQr', type: 'object', properties: [
    new OA\Property(property: 'session', ref: '#/components/schemas/Session'),
    new OA\Property(property: 'token', type: 'string', description: 'Token QR, hanya ditampilkan sekali'),
    new OA\Property(property: 'qrUrl', type: 'string', example: 'https://order.rolland.my.id/t/TOKEN'),
])]
#[OA\Schema(schema: 'CustomerSession', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'tableNumber', type: 'integer', example: 5, nullable: true),
    new OA\Property(property: 'channel', type: 'string', enum: ['DINE_IN', 'TAKEAWAY', 'ONLINE']),
    new OA\Property(property: 'pickupCode', type: 'string', nullable: true),
    new OA\Property(property: 'status', type: 'string', enum: ['ACTIVE', 'BILL_REQUESTED', 'CLOSED', 'EXPIRED']),
    new OA\Property(property: 'paymentMethod', type: 'string', enum: ['M_BANKING', 'E_WALLET', 'CASH', 'PLATFORM'], nullable: true),
    new OA\Property(property: 'expiresAt', type: 'string', format: 'date-time'),
    new OA\Property(property: 'billRequestedAt', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'paymentInfo', type: 'object', nullable: true),
])]
#[OA\Schema(schema: 'CustomerAccess', type: 'object', properties: [
    new OA\Property(property: 'accessToken', type: 'string', description: 'Token pelanggan untuk customerAuth'),
    new OA\Property(property: 'tokenType', type: 'string', example: 'Bearer'),
    new OA\Property(property: 'expiresIn', type: 'integer', example: 14400, description: 'Detik'),
    new OA\Property(property: 'session', ref: '#/components/schemas/CustomerSession'),
])]
#[OA\Schema(schema: 'CustomerOrders', type: 'object', properties: [
    new OA\Property(property: 'session', type: 'object'),
    new OA\Property(property: 'orders', type: 'array', items: new OA\Items(ref: '#/components/schemas/Order')),
    new OA\Property(property: 'total', type: 'integer', example: 80000),
])]
#[OA\Schema(schema: 'PlacedOrder', type: 'object', properties: [
    new OA\Property(property: 'orderId', type: 'string'),
    new OA\Property(property: 'orderStatus', type: 'string', enum: ['PENDING', 'PREPARING', 'READY', 'DELIVERED', 'CANCELLED']),
    new OA\Property(property: 'subtotal', type: 'integer', example: 80000),
    new OA\Property(property: 'needsApproval', type: 'boolean'),
])]
#[OA\Schema(schema: 'PaymentAttempt', type: 'object', properties: [
    new OA\Property(property: 'status', type: 'string', example: 'PENDING'),
    new OA\Property(property: 'redirectUrl', type: 'string', nullable: true, description: 'Halaman pembayaran Midtrans'),
])]
#[OA\Schema(schema: 'PaymentStatus', type: 'object', properties: [
    new OA\Property(property: 'status', type: 'string', example: 'PAID'),
])]
#[OA\Schema(schema: 'Payment', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'sessionId', type: 'string'),
    new OA\Property(property: 'shiftId', type: 'string', nullable: true),
    new OA\Property(property: 'method', type: 'string', enum: ['M_BANKING', 'E_WALLET', 'CASH', 'PLATFORM']),
    new OA\Property(property: 'totalAmount', type: 'integer', example: 80000),
    new OA\Property(property: 'commission', type: 'integer', example: 8000, nullable: true),
    new OA\Property(property: 'netAmount', type: 'integer', example: 72000, nullable: true),
    new OA\Property(property: 'status', type: 'string', enum: ['CREATING', 'PENDING', 'FAILED', 'PAID']),
    new OA\Property(property: 'confirmedBy', type: 'string', nullable: true),
    new OA\Property(property: 'paidAt', type: 'string', format: 'date-time', nullable: true),
])]
#[OA\Schema(schema: 'SessionClosed', type: 'object', properties: [
    new OA\Property(property: 'session', ref: '#/components/schemas/Session'),
    new OA\Property(property: 'payment', ref: '#/components/schemas/Payment'),
])]
#[OA\Schema(schema: 'CashierOrderResult', type: 'object', properties: [
    new OA\Property(property: 'session', ref: '#/components/schemas/Session'),
    new OA\Property(property: 'order', ref: '#/components/schemas/Order'),
    new OA\Property(property: 'payment', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/Payment')]),
])]
#[OA\Schema(schema: 'Table', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'tableNumber', type: 'integer', example: 5),
    new OA\Property(property: 'capacity', type: 'integer', example: 4),
    new OA\Property(property: 'isActive', type: 'boolean'),
    new OA\Property(property: 'isDeleted', type: 'boolean'),
    new OA\Property(property: 'currentSessionId', type: 'string', nullable: true),
    new OA\Property(property: 'createdAt', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'TableWithSession', allOf: [
    new OA\Schema(ref: '#/components/schemas/Table'),
    new OA\Schema(type: 'object', properties: [
        new OA\Property(property: 'currentSession', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/Session')]),
    ]),
])]
#[OA\Schema(schema: 'Shift', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'period', type: 'string', enum: ['MORNING', 'NIGHT']),
    new OA\Property(property: 'status', type: 'string', enum: ['OPEN', 'CLOSED']),
    new OA\Property(property: 'openedAt', type: 'string', format: 'date-time'),
    new OA\Property(property: 'openedBy', type: 'string'),
    new OA\Property(property: 'openedByName', type: 'string', example: 'Budi'),
    new OA\Property(property: 'openingCash', type: 'integer', example: 200000),
    new OA\Property(property: 'previousShiftId', type: 'string', nullable: true),
    new OA\Property(property: 'previousActualCash', type: 'integer', nullable: true),
    new OA\Property(property: 'handoverDifference', type: 'integer', nullable: true),
    new OA\Property(property: 'openingNote', type: 'string', nullable: true),
    new OA\Property(property: 'sales', type: 'object', description: 'Total per metode pembayaran', additionalProperties: new OA\AdditionalProperties(type: 'integer')),
    new OA\Property(property: 'paymentCount', type: 'integer', example: 12),
    new OA\Property(property: 'cashExpenses', type: 'integer', example: 0),
    new OA\Property(property: 'nonCashExpenses', type: 'integer', example: 0),
    new OA\Property(property: 'expectedCash', type: 'integer', example: 200000),
    new OA\Property(property: 'actualCash', type: 'integer', nullable: true),
    new OA\Property(property: 'difference', type: 'integer', nullable: true),
    new OA\Property(property: 'closingNote', type: 'string', nullable: true),
    new OA\Property(property: 'closedAt', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'closedBy', type: 'string', nullable: true),
    new OA\Property(property: 'closedByName', type: 'string', nullable: true),
])]
#[OA\Schema(schema: 'ShiftExpense', type: 'object', properties: [
    new OA\Property(property: 'id', type: 'string'),
    new OA\Property(property: 'shiftId', type: 'string'),
    new OA\Property(property: 'description', type: 'string', example: 'Beli es batu'),
    new OA\Property(property: 'amount', type: 'integer', example: 25000),
    new OA\Property(property: 'method', type: 'string', enum: ['CASH', 'NON_CASH']),
    new OA\Property(property: 'createdBy', type: 'string'),
    new OA\Property(property: 'createdAt', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'ShiftDetail', type: 'object', properties: [
    new OA\Property(property: 'shift', ref: '#/components/schemas/Shift'),
    new OA\Property(property: 'expenses', type: 'array', items: new OA\Items(ref: '#/components/schemas/ShiftExpense')),
    new OA\Property(property: 'payments', type: 'array', items: new OA\Items(ref: '#/components/schemas/Payment')),
])]
#[OA\Schema(schema: 'StatusCount', type: 'object', properties: [
    new OA\Property(property: 'status', type: 'string', enum: ['PENDING', 'PREPARING', 'READY', 'DELIVERED', 'CANCELLED']),
    new OA\Property(property: 'count', type: 'integer', example: 3),
])]
#[OA\Schema(schema: 'DashboardSummary', type: 'object', properties: [
    new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-12-22'),
    new OA\Property(property: 'salesToday', type: 'integer', example: 1250000),
    new OA\Property(property: 'paidSessionsToday', type: 'integer', example: 18),
    new OA\Property(property: 'ordersToday', type: 'integer', example: 25),
    new OA\Property(property: 'activeTables', type: 'integer', example: 4),
    new OA\Property(property: 'pendingOrders', type: 'integer', example: 2),
    new OA\Property(property: 'billRequests', type: 'integer', example: 1),
    new OA\Property(property: 'orderStatus', type: 'array', items: new OA\Items(ref: '#/components/schemas/StatusCount')),
])]
#[OA\Schema(schema: 'DailySales', type: 'object', properties: [
    new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-12-22'),
    new OA\Property(property: 'totalSales', type: 'integer', example: 1250000),
    new OA\Property(property: 'paidSessions', type: 'integer', example: 18),
])]
#[OA\Schema(schema: 'TopMenu', type: 'object', properties: [
    new OA\Property(property: 'menuId', type: 'string'),
    new OA\Property(property: 'name', type: 'string', example: 'Honey Roll Cake'),
    new OA\Property(property: 'quantity', type: 'integer', example: 14),
])]
#[OA\Schema(schema: 'SoldItem', type: 'object', properties: [
    new OA\Property(property: 'menuId', type: 'string'),
    new OA\Property(property: 'name', type: 'string', example: 'Honey Roll Cake'),
    new OA\Property(property: 'quantity', type: 'integer', example: 14),
    new OA\Property(property: 'price', type: 'integer', example: 35000),
])]
#[OA\Schema(schema: 'DailyReport', type: 'object', properties: [
    new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-12-22'),
    new OA\Property(property: 'totalSales', type: 'integer', example: 1250000),
    new OA\Property(property: 'paidSessions', type: 'integer', example: 18),
    new OA\Property(property: 'byMethod', type: 'object', description: 'count dan total per metode pembayaran'),
    new OA\Property(property: 'byChannel', type: 'object', description: 'count dan total per DINE_IN, TAKEAWAY, ONLINE'),
    new OA\Property(property: 'byPlatform', type: 'object', description: 'count, gross, commission, net, unreconciled per platform'),
    new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/SoldItem')),
    new OA\Property(property: 'payments', type: 'array', items: new OA\Items(ref: '#/components/schemas/Payment')),
    new OA\Property(property: 'delivery', type: 'object', description: 'Penjualan hasil impor CSV: byProvider dan sales'),
])]
#[OA\Schema(schema: 'ImportResult', type: 'object', properties: [
    new OA\Property(property: 'added', type: 'integer', example: 10),
    new OA\Property(property: 'duplicates', type: 'integer', example: 0),
    new OA\Property(property: 'reconciled', type: 'integer', example: 3),
])]
#[OA\Schema(schema: 'OrderItemInput', type: 'object', required: ['menuId', 'quantity'], properties: [
    new OA\Property(property: 'menuId', type: 'string', maxLength: 64, description: 'ID dari GET /v1/menus'),
    new OA\Property(property: 'quantity', type: 'integer', minimum: 1, maximum: 50, example: 1),
    new OA\Property(property: 'notes', type: 'string', maxLength: 200, nullable: true),
    new OA\Property(property: 'variants', type: 'array', maxItems: 5, items: new OA\Items(ref: '#/components/schemas/VariantInput')),
])]
#[OA\Schema(schema: 'VariantInput', type: 'object', required: ['name', 'label'], properties: [
    new OA\Property(property: 'name', type: 'string', example: 'Ukuran'),
    new OA\Property(property: 'label', type: 'string', example: 'Large'),
])]
final class Schemas {}
