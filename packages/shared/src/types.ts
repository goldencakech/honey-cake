export type Role = 'admin' | 'waiter' | 'cashier' | 'kitchen';
export type SessionStatus = 'ACTIVE' | 'BILL_REQUESTED' | 'CLOSED' | 'EXPIRED';
export type OrderStatus = 'PENDING' | 'PREPARING' | 'READY' | 'DELIVERED' | 'CANCELLED';
/** PLATFORM: pesanan online yang uangnya diselesaikan oleh GoFood/GrabFood/ShopeeFood. */
export type PaymentMethod = 'M_BANKING' | 'E_WALLET' | 'CASH' | 'PLATFORM';
/** Metode yang dipilih pelanggan/kasir saat membayar di kafe. */
export type CashierPaymentMethod = Exclude<PaymentMethod, 'PLATFORM'>;
/** Pilihan di menu pembayaran kasir (bukan nilai yang disimpan di payments). */
export type CashierPaymentOption = 'ONLINE' | 'CASH';
export type OrderChannel = 'DINE_IN' | 'TAKEAWAY' | 'ONLINE';
export type OnlinePlatform = 'GOFOOD' | 'GRABFOOD' | 'SHOPEEFOOD';

export interface ServiceLocation {
  tableNumber: number | null;
  channel?: OrderChannel;
  pickupCode?: string | null;
  customerName?: string | null;
  platform?: OnlinePlatform | null;
  externalOrderId?: string | null;
}

export interface ApiEnvelope<T> {
  success: true;
  data: T;
  meta?: { nextCursor: string | null; count: number };
}

export interface Page<T> {
  items: T[];
  nextCursor: string | null;
}

export interface User {
  id: string;
  name: string;
  email: string;
  role: Role | null;
  isActive: boolean;
  createdAt?: string;
  updatedAt?: string;
}

export interface Category {
  id: string;
  name: string;
  sortOrder: number;
}

export interface VariantOption {
  label: string;
  extraPrice: number;
}

export interface VariantGroup {
  name: string;
  options: VariantOption[];
}

export interface Menu {
  id: string;
  name: string;
  categoryId: string;
  price: number;
  description: string;
  imageUrl: string | null;
  isAvailable: boolean;
  variants: VariantGroup[];
  createdAt?: string;
  updatedAt?: string;
}

export interface SelectedVariant {
  name: string;
  label: string;
  extraPrice: number;
}

export interface OrderItem {
  menuId: string;
  name: string;
  unitPrice: number;
  selectedVariants: SelectedVariant[];
  quantity: number;
  notes: string | null;
  lineTotal: number;
}

export interface StatusHistory {
  status: OrderStatus;
  at: string;
  by: string | null;
}

export interface Order extends ServiceLocation {
  id: string;
  sessionId: string;
  orderItems: OrderItem[];
  subtotal: number;
  orderStatus: OrderStatus;
  needsApproval?: boolean;
  statusHistory: StatusHistory[];
  /** Waktu bungkus diambil pelanggan / online diserahkan ke driver. */
  handedOverAt?: string | null;
  createdAt: string;
  updatedAt?: string;
}

/** Body PATCH /orders/{id}/handover. pickupCode opsional; bila dikirim untuk bungkus harus cocok. */
export interface HandoverRequest {
  pickupCode?: string | null;
}

export interface TableSession extends ServiceLocation {
  id: string;
  /** 'CASHIER' untuk pesanan bungkus/online yang dibuat kasir (tanpa QR). */
  source?: 'CASHIER' | null;
  tableId: string | null;
  status: SessionStatus;
  paymentMethod: PaymentMethod | null;
  requiresFirstOrderApproval: boolean;
  createdBy: string | null;
  expiresAt: string;
  billRequestedAt: string | null;
  createdAt: string;
  closedAt: string | null;
  onlinePaymentId?: string | null;
}

/** Pembayaran Midtrans yang sedang berjalan untuk satu sesi (layar staff). */
export interface OnlinePaymentSummary {
  status: 'CREATING' | 'PENDING' | 'FAILED' | 'PAID';
  totalAmount: number;
  providerOrderId: string | null;
  /** Hanya terisi selama status PENDING. */
  redirectUrl: string | null;
  /** true bila dimulai kasir (bukan pilihan pelanggan), sehingga kasir boleh membatalkannya. */
  startedByStaff?: boolean;
}

/** Jawaban POST /sessions/{id}/payment/refresh dan /cancel. NONE = tidak ada percobaan berjalan. */
export interface OnlinePaymentStatus {
  status: 'CREATING' | 'PENDING' | 'FAILED' | 'PAID' | 'NONE';
}

export interface SessionWithBill extends TableSession {
  orders: Order[];
  total: number;
  undeliveredCount: number;
  onlinePayment: OnlinePaymentSummary | null;
}

export interface CafeTable {
  id: string;
  tableNumber: number;
  capacity: number;
  isActive: boolean;
  currentSessionId: string | null;
  currentSession: TableSession | null;
}

export interface Payment extends ServiceLocation {
  id: string;
  sessionId: string;
  /** null bila lunas via Midtrans saat tidak ada shift kasir terbuka. */
  shiftId?: string | null;
  method: PaymentMethod;
  totalAmount: number;
  /** Komisi/potongan platform (pesanan online); null bila belum diketahui. */
  commission?: number | null;
  netAmount?: number | null;
  reconciledAt?: string | null;
  /** Hanya PAID yang dihitung di laporan; CREATING/PENDING/FAILED = percobaan Midtrans. */
  status: 'CREATING' | 'PENDING' | 'FAILED' | 'PAID';
  /** ID staf, atau 'MIDTRANS' bila dikonfirmasi gateway. */
  confirmedBy?: string | null;
  gateway?: 'MIDTRANS';
  providerOrderId?: string;
  providerTransactionId?: string | null;
  redirectUrl?: string;
  paidAt: string | null;
}

export interface CashierOrderInput {
  type: Exclude<OrderChannel, 'DINE_IN'>;
  customerName?: string;
  platform?: OnlinePlatform;
  externalOrderId?: string;
  commission?: number;
  shiftId?: string;
  items: { menuId: string; quantity: number; notes?: string; variants?: { name: string; label: string }[] }[];
}

export interface CashierOrderResult {
  session: TableSession;
  order: Order;
  payment: Payment | null;
}

export interface PaymentInfo {
  title: string;
  bank?: string;
  accountNumber?: string;
  accountHolder?: string;
  merchant?: string;
  nmid?: string;
  note?: string;
}

export interface CustomerSession extends ServiceLocation {
  id: string;
  status: SessionStatus;
  paymentMethod: PaymentMethod | null;
  expiresAt: string;
  billRequestedAt: string | null;
  paymentInfo: PaymentInfo | null;
}

export type ShiftPeriod = 'MORNING' | 'NIGHT';
export type ExpenseMethod = 'CASH' | 'NON_CASH';

export interface CashierShift {
  id: string;
  period: ShiftPeriod;
  status: 'OPEN' | 'CLOSED';
  openedAt: string;
  openedBy: string;
  openedByName: string;
  openingCash: number;
  previousActualCash?: number | null;
  handoverDifference?: number | null;
  openingNote?: string | null;
  /** PLATFORM opsional: shift lama dibuat sebelum ada pesanan online. */
  sales: Record<CashierPaymentMethod, number> & { PLATFORM?: number };
  paymentCount: number;
  cashExpenses: number;
  nonCashExpenses: number;
  expectedCash: number;
  actualCash: number | null;
  difference: number | null;
  closingNote: string | null;
  closedAt: string | null;
  closedBy: string | null;
  closedByName: string | null;
}

export interface ShiftExpense {
  id: string;
  description: string;
  amount: number;
  method: ExpenseMethod;
  createdAt: string;
}
