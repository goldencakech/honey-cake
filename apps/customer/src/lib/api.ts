import { createApiClient } from '@honeycake/shared';
import { useSessionStore } from '../stores/session';

export const API_URL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api/v1';

export const api = createApiClient({
  baseURL: API_URL,
  getToken: () => useSessionStore.getState().token,
  onAuthError: (error) => {
    // Token customer tidak sah / sesi ditutup: akses pesan dicabut.
    const { token, session, end } = useSessionStore.getState();
    if (!token) return;
    if (error.code === 'SESSION_EXPIRED') {
      // Sesi yang sudah meminta tagihan lalu berakhir = dibayar & ditutup kasir.
      end(session?.status === 'BILL_REQUESTED' ? 'closed' : 'expired');
    } else if (error.code === 'SESSION_FORCE_CLOSED') {
      end('expired');
    } else {
      end('invalid');
    }
  },
});
