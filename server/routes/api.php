<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CashierOrderController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeliverySalesController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\TableController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
| HoneyCake REST API v1 (SDS 3.3). Semua respons berformat
| { success, data } atau { success: false, error: { code, message } }.
*/

Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class);

    // ---- Autentikasi staff -------------------------------------------------
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

        Route::middleware('jwt:staff')->group(function () {
            Route::get('me', [AuthController::class, 'me']);
            Route::post('logout', [AuthController::class, 'logout']);
        });
    });

    // ---- Publik: katalog ---------------------------------------------------
    Route::get('menus', [MenuController::class, 'index']);
    Route::get('menus/{id}', [MenuController::class, 'show']);
    Route::get('categories', [CategoryController::class, 'index']);
    Route::post('payments/midtrans/notification', [PaymentController::class, 'notification']);

    // ---- Pelanggan (QR -> JWT customer) ------------------------------------
    Route::post('sessions/enter', [SessionController::class, 'enter'])->middleware('throttle:enter');
    // Bungkus mandiri pelanggan: nonaktif kecuali PUBLIC_TAKEAWAY_ENABLED=true (lihat config honeycake.session).
    Route::post('sessions/takeaway', [SessionController::class, 'takeaway'])->middleware('throttle:takeaway');

    Route::middleware(['jwt:customer', 'throttle:customer'])->group(function () {
        Route::get('sessions/current', [SessionController::class, 'current']);
        Route::post('sessions/current/bill-request', [SessionController::class, 'requestBill']);
        Route::post('sessions/current/payment', [PaymentController::class, 'start']);
        Route::post('sessions/current/payment/refresh', [PaymentController::class, 'refresh']);
        Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:orders');
        Route::get('orders/mine', [OrderController::class, 'mine']);
    });

    // ---- Staff -------------------------------------------------------------
    Route::middleware('jwt:staff')->group(function () {
        // Meja & sesi
        Route::get('tables', [TableController::class, 'index'])->middleware('role:waiter,cashier');
        Route::post('tables/{tableId}/sessions', [TableController::class, 'createSession'])->middleware('role:waiter');

        Route::middleware('role:admin')->group(function () {
            Route::post('tables', [TableController::class, 'store']);
            Route::put('tables/{id}', [TableController::class, 'update']);
            Route::delete('tables/{id}', [TableController::class, 'destroy']);
        });

        Route::get('sessions', [SessionController::class, 'index'])->middleware('role:waiter,cashier,kitchen');
        Route::get('sessions/{id}', [SessionController::class, 'show'])->middleware('role:waiter,cashier');
        Route::post('sessions/{id}/extend', [SessionController::class, 'extend'])->middleware('role:waiter');
        Route::post('sessions/{id}/rotate-token', [SessionController::class, 'rotateToken'])->middleware('role:waiter');
        Route::post('sessions/{id}/reopen', [SessionController::class, 'reopen'])->middleware('role:cashier');
        Route::post('sessions/{id}/close', [SessionController::class, 'close'])->middleware('role:cashier');
        Route::post('sessions/{id}/payment', [PaymentController::class, 'startForSession'])->middleware('role:cashier');
        Route::post('sessions/{id}/payment/refresh', [PaymentController::class, 'refreshForSession'])->middleware('role:cashier');
        Route::post('sessions/{id}/payment/cancel', [PaymentController::class, 'cancelForSession'])->middleware('role:cashier');
        Route::post('sessions/{id}/force-close', [SessionController::class, 'forceClose'])->middleware('role:admin');

        // Menu & kategori
        Route::patch('menus/{id}/availability', [MenuController::class, 'availability'])->middleware('role:kitchen');
        Route::middleware('role:admin')->group(function () {
            Route::post('menus', [MenuController::class, 'store']);
            Route::put('menus/{id}', [MenuController::class, 'update']);
            Route::delete('menus/{id}', [MenuController::class, 'destroy']);
            Route::post('categories', [CategoryController::class, 'store']);
            Route::put('categories/{id}', [CategoryController::class, 'update']);
            Route::delete('categories/{id}', [CategoryController::class, 'destroy']);
        });

        // Pesanan
        Route::middleware('role:waiter,cashier,kitchen')->group(function () {
            Route::get('orders', [OrderController::class, 'index']);
            Route::patch('orders/{id}/status', [OrderController::class, 'updateStatus']);
            Route::patch('orders/{id}/cancel', [OrderController::class, 'cancel']);
            // Serah terima bungkus/online (READY -> DELIVERED): kasir, dapur, dan pelayan.
            Route::patch('orders/{id}/handover', [OrderController::class, 'handover']);
        });
        Route::patch('orders/{id}/approve', [OrderController::class, 'approve'])->middleware('role:waiter');

        // Akun staff
        Route::middleware('role:admin')->group(function () {
            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::get('users/{id}', [UserController::class, 'show']);
            Route::patch('users/{id}', [UserController::class, 'update']);
        });

        // Dashboard & laporan
        Route::middleware('role:cashier')->group(function () {
            // Pesanan tanpa meja: bungkus & aplikasi online (GoFood/GrabFood/ShopeeFood)
            Route::post('cashier/orders', [CashierOrderController::class, 'store']);
            Route::post('cashier/orders/{id}/cancel', [CashierOrderController::class, 'cancel']);
            Route::post('cashier/orders/{id}/void', [CashierOrderController::class, 'void']);
            Route::get('shifts',[ShiftController::class, 'index']);
            Route::get('shifts/current', [ShiftController::class, 'current']);
            Route::get('shifts/{id}', [ShiftController::class, 'show']);
            Route::post('shifts', [ShiftController::class, 'open']);
            Route::post('shifts/{id}/expenses', [ShiftController::class, 'expense']);
            Route::post('shifts/{id}/close', [ShiftController::class, 'close']);
            Route::get('dashboard/summary', [DashboardController::class, 'summary']);
            Route::get('dashboard/sales', [DashboardController::class, 'sales']);
            Route::get('dashboard/top-menus', [DashboardController::class, 'topMenus']);
        });
        Route::get('reports/daily', [DashboardController::class, 'daily'])->middleware('role:admin');
        Route::post('reports/delivery/import', [DeliverySalesController::class, 'import'])->middleware('role:admin');
    });
});
