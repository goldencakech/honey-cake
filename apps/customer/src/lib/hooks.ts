import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { POLL_INTERVAL, type Category, type CustomerSession, type Menu, type Order } from '@honeycake/shared';
import { api } from './api';
import { useSessionStore } from '../stores/session';

export function useCurrentSession() {
  const token = useSessionStore((s) => s.token);
  const setSession = useSessionStore((s) => s.setSession);

  return useQuery({
    queryKey: ['session', 'current'],
    enabled: !!token,
    refetchInterval: POLL_INTERVAL * 2,
    queryFn: async () => {
      const session = await api.get<CustomerSession>('/sessions/current');
      setSession(session);
      return session;
    },
  });
}

export function useCategories() {
  return useQuery({
    queryKey: ['categories'],
    queryFn: () => api.get<Category[]>('/categories'),
    staleTime: 5 * 60_000,
  });
}

export function useMenus(params: { q?: string; categoryId?: string; isAvailable?: boolean }) {
  return useQuery({
    queryKey: ['menus', params],
    queryFn: () => api.page<Menu>('/menus', { ...params, limit: 100 }),
    placeholderData: (prev) => prev,
  });
}

export function useMenu(id: string | undefined) {
  return useQuery({
    queryKey: ['menu', id],
    enabled: !!id,
    queryFn: () => api.get<Menu>(`/menus/${id}`),
  });
}

export interface MyOrders {
  session: { id: string; tableNumber: number; status: CustomerSession['status']; paymentMethod: CustomerSession['paymentMethod'] };
  orders: Order[];
  total: number;
}

/** Status pesanan diperbarui lewat polling 5 detik (cadangan real-time). */
export function useMyOrders() {
  const token = useSessionStore((s) => s.token);
  return useQuery({
    queryKey: ['orders', 'mine'],
    enabled: !!token,
    refetchInterval: POLL_INTERVAL,
    queryFn: () => api.get<MyOrders>('/orders/mine'),
  });
}

export function useDebounced<T>(value: T, delay = 300): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setDebounced(value), delay);
    return () => clearTimeout(id);
  }, [value, delay]);
  return debounced;
}
