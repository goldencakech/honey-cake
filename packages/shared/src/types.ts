export type Role = 'admin' | 'waiter' | 'cashier' | 'kitchen';
export type SessionStatus = 'ACTIVE' | 'BILL_REQUESTED' | 'CLOSED' | 'EXPIRED';
export type OrderStatus = 'PENDING' | 'PREPARING' | 'READY' | 'DELIVERED' | 'CANCELLED';
export type PaymentMethod = 'M_BANKING' | 'E_WALLET' | 'CASH';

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

export interface Order {
  id: string;
  sessionId: string;
  tableNumber: number;
  orderItems: OrderItem[];
  subtotal: number;
  orderStatus: OrderStatus;
  needsApproval?: boolean;
  statusHistory: StatusHistory[];
  createdAt: string;
  updatedAt?: string;
}

export interface TableSession {
  id: string;
  tableId: string;
  tableNumber: number;
  status: SessionStatus;
  paymentMethod: PaymentMethod | null;
  requiresFirstOrderApproval: boolean;
  createdBy: string;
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

export interface Payment {
  id: string;
  sessionId: string;
  tableNumber: number;
  method: PaymentMethod;
  totalAmount: number;
  status: 'CREATING' | 'PENDING' | 'FAILED' | 'PAID';
  confirmedBy?: string | null;
  gateway?: 'MIDTRANS';
  providerOrderId?: string;
  providerTransactionId?: string | null;
  redirectUrl?: string;
  paidAt: string | null;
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

export interface CustomerSession {
  id: string;
  tableNumber: number;
  status: SessionStatus;
  paymentMethod: PaymentMethod | null;
  expiresAt: string;
  billRequestedAt: string | null;
  paymentInfo: PaymentInfo | null;
}
