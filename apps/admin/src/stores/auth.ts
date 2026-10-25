import { create } from 'zustand';
import { createJSONStorage, persist } from 'zustand/middleware';
import type { Role, User } from '@honeycake/shared';

interface AuthState {
  token: string | null;
  user: User | null;
  setAuth: (token: string, user: User) => void;
  setUser: (user: User) => void;
  logout: () => void;
}

/** JWT staff di sessionStorage (bertahan saat refresh, hilang saat tab ditutup). */
export const useAuthStore = create<AuthState>()(
  persist(
    (set) => ({
      token: null,
      user: null,
      setAuth: (token, user) => set({ token, user }),
      setUser: (user) => set({ user }),
      logout: () => set({ token: null, user: null }),
    }),
    { name: 'honeycake-staff', storage: createJSONStorage(() => sessionStorage) },
  ),
);

export function hasRole(user: User | null, roles: Role[]): boolean {
  if (!user?.role) return false;
  return user.role === 'admin' || roles.includes(user.role);
}

export function homePath(role: Role | null | undefined): string {
  switch (role) {
    case 'waiter':
      return '/tables';
    case 'kitchen':
      return '/kitchen';
    case 'cashier':
      return '/cashier';
    default:
      return '/dashboard';
  }
}
