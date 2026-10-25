import { create } from 'zustand';
import { createJSONStorage, persist } from 'zustand/middleware';
import type { SelectedVariant } from '@honeycake/shared';

export interface CartItem {
  key: string;
  menuId: string;
  name: string;
  basePrice: number;
  variants: SelectedVariant[];
  quantity: number;
  notes: string;
  imageUrl: string | null;
}

export type NewCartItem = Omit<CartItem, 'key'>;

interface CartState {
  /** Keranjang per ID sesi meja, sehingga sesi baru tidak mewarisi keranjang lama. */
  bySession: Record<string, CartItem[]>;
  add: (sessionId: string, item: NewCartItem) => void;
  setQuantity: (sessionId: string, key: string, quantity: number) => void;
  remove: (sessionId: string, key: string) => void;
  clear: (sessionId: string) => void;
}

export function itemKey(item: Pick<CartItem, 'menuId' | 'variants' | 'notes'>): string {
  const variants = item.variants.map((v) => `${v.name}:${v.label}`).join('|');
  return `${item.menuId}#${variants}#${item.notes.trim().toLowerCase()}`;
}

export function unitPrice(item: Pick<CartItem, 'basePrice' | 'variants'>): number {
  return item.basePrice + item.variants.reduce((sum, v) => sum + v.extraPrice, 0);
}

export function cartTotal(items: CartItem[]): number {
  return items.reduce((sum, item) => sum + unitPrice(item) * item.quantity, 0);
}

export function cartCount(items: CartItem[]): number {
  return items.reduce((sum, item) => sum + item.quantity, 0);
}

const MAX_QTY = 50;

export const useCartStore = create<CartState>()(
  persist(
    (set, get) => ({
      bySession: {},
      add: (sessionId, item) => {
        const items = get().bySession[sessionId] ?? [];
        const key = itemKey(item);
        const existing = items.find((i) => i.key === key);
        const next = existing
          ? items.map((i) => (i.key === key ? { ...i, quantity: Math.min(MAX_QTY, i.quantity + item.quantity) } : i))
          : [...items, { ...item, key, notes: item.notes.trim() }];
        set({ bySession: { ...get().bySession, [sessionId]: next } });
      },
      setQuantity: (sessionId, key, quantity) => {
        const items = get().bySession[sessionId] ?? [];
        const next =
          quantity <= 0
            ? items.filter((i) => i.key !== key)
            : items.map((i) => (i.key === key ? { ...i, quantity: Math.min(MAX_QTY, quantity) } : i));
        set({ bySession: { ...get().bySession, [sessionId]: next } });
      },
      remove: (sessionId, key) => get().setQuantity(sessionId, key, 0),
      clear: (sessionId) => {
        const { [sessionId]: _removed, ...rest } = get().bySession;
        set({ bySession: rest });
      },
    }),
    {
      name: 'honeycake-cart',
      storage: createJSONStorage(() => localStorage),
    },
  ),
);

const EMPTY: CartItem[] = [];

export function useCart(sessionId: string | undefined): CartItem[] {
  return useCartStore((s) => (sessionId ? (s.bySession[sessionId] ?? EMPTY) : EMPTY));
}
