import { create } from 'zustand';
import { createJSONStorage, persist } from 'zustand/middleware';
import type { CustomerSession } from '@honeycake/shared';

export type EndReason = 'closed' | 'expired' | 'invalid' | null;

interface SessionState {
  token: string | null;
  session: CustomerSession | null;
  endReason: EndReason;
  setAuth: (token: string, session: CustomerSession) => void;
  setSession: (session: CustomerSession) => void;
  end: (reason: Exclude<EndReason, null>) => void;
}

/**
 * JWT customer disimpan di sessionStorage: bertahan saat refresh,
 * hilang saat tab ditutup. Tidak memakai cookie (bebas CSRF).
 */
export const useSessionStore = create<SessionState>()(
  persist(
    (set) => ({
      token: null,
      session: null,
      endReason: null,
      setAuth: (token, session) => set({ token, session, endReason: null }),
      setSession: (session) => set({ session }),
      end: (reason) => set({ token: null, session: null, endReason: reason }),
    }),
    {
      name: 'honeycake-customer',
      storage: createJSONStorage(() => sessionStorage),
    },
  ),
);
