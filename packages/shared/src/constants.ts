import type { CashierPaymentOption, OnlinePlatform, OrderChannel, OrderStatus, PaymentMethod, Role, SessionStatus, ShiftPeriod } from './types';

export const ORDER_STATUS_LABEL: Record<OrderStatus, string> = {
  PENDING: 'Menunggu',
  PREPARING: 'Disiapkan',
  READY: 'Siap Diantar',
  DELIVERED: 'Diantar',
  CANCELLED: 'Dibatalkan',
};

export const ORDER_STATUS_TONE: Record<OrderStatus, Tone> = {
  PENDING: 'honey',
  PREPARING: 'wood',
  READY: 'olive',
  DELIVERED: 'neutral',
  CANCELLED: 'terracotta',
};

export const ORDER_FLOW: OrderStatus[] = ['PENDING', 'PREPARING', 'READY', 'DELIVERED'];

export const ORDER_NEXT: Partial<Record<OrderStatus, OrderStatus>> = {
  PENDING: 'PREPARING',
  PREPARING: 'READY',
  READY: 'DELIVERED',
};

export const SESSION_STATUS_LABEL: Record<SessionStatus, string> = {
  ACTIVE: 'Aktif',
  BILL_REQUESTED: 'Minta Tagihan',
  CLOSED: 'Selesai',
  EXPIRED: 'Kedaluwarsa',
};

export const SESSION_STATUS_TONE: Record<SessionStatus, Tone> = {
  ACTIVE: 'olive',
  BILL_REQUESTED: 'honey',
  CLOSED: 'neutral',
  EXPIRED: 'terracotta',
};

export const PAYMENT_METHOD_LABEL: Record<PaymentMethod, string> = {
  M_BANKING: 'M-Banking',
  E_WALLET: 'E-Wallet / QRIS',
  CASH: 'Bayar di Kasir',
  PLATFORM: 'Dibayar via Platform',
};

/** Dua pilihan bayar di kasir: ONLINE dilunasi Midtrans, CASH dikonfirmasi kasir. */
export const CASHIER_PAYMENT_OPTIONS: CashierPaymentOption[] = ['ONLINE', 'CASH'];

export const CASHIER_PAYMENT_OPTION_LABEL: Record<CashierPaymentOption, string> = {
  ONLINE: 'Pembayaran Online',
  CASH: 'Cash',
};

export const ONLINE_PLATFORMS: OnlinePlatform[] = ['GOFOOD', 'GRABFOOD', 'SHOPEEFOOD'];

export const PLATFORM_LABEL: Record<OnlinePlatform, string> = {
  GOFOOD: 'GoFood',
  GRABFOOD: 'GrabFood',
  SHOPEEFOOD: 'ShopeeFood',
};

export const CHANNEL_LABEL: Record<OrderChannel, string> = {
  DINE_IN: 'Makan di tempat',
  TAKEAWAY: 'Bungkus',
  ONLINE: 'Online',
};

export const SHIFT_PERIOD_LABEL: Record<ShiftPeriod, string> = { MORNING: 'Pagi', NIGHT: 'Malam' };

export const ROLE_LABEL: Record<Role, string> = {
  admin: 'Admin',
  waiter: 'Waiter',
  cashier: 'Kasir',
  kitchen: 'Dapur',
};

export type Tone = 'olive' | 'honey' | 'wood' | 'terracotta' | 'neutral';

export const POLL_INTERVAL = 5000;
