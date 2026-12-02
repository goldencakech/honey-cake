export type Role = 'admin' | 'waiter' | 'cashier' | 'kitchen';
export type SessionStatus = 'ACTIVE' | 'BILL_REQUESTED' | 'CLOSED' | 'EXPIRED';
export type OrderStatus = 'PENDING' | 'PREPARING' | 'READY' | 'DELIVERED' | 'CANCELLED';
export type PaymentMethod = 'M_BANKING' | 'E_WALLET' | 'CASH';
export type OrderChannel = 'DINE_IN' | 'TAKEAWAY';

export interface ServiceLocation {
  tableNumber: number | null;
  channel?: OrderChannel;
  pickupCode?: string | null;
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
  createdAt: string;
  updatedAt?: string;
}

export interface TableSession extends ServiceLocation {
  id: string;
  tableId: string | null;
  status: SessionStatus;
  paymentMethod: PaymentMethod | null;
  requiresFirstOrderApproval: boolean;
  createdBy: string | null;
  expiresAt: string;
  billRequestedAt: string | null;
  createdAt: string;
  closedAt: string | null;
}

export interface SessionWithBill extends TableSession {
  orders: Order[];
  total: number;
  undeliveredCount: number;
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
  shiftId?: string;
  method: PaymentMethod;
  totalAmount: number;
  status: 'PAID';
  confirmedBy: string;
  paidAt: string;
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
  sales: Record<PaymentMethod, number>;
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
