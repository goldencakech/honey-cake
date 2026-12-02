import { createApiClient } from '@honeycake/shared';
import { useSessionStore } from '../stores/session';

export const API_URL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api/v1';

export const api = createApiClient({
  baseURL: API_URL,
  getToken: () => useSessionStore.getState().token,
  onAuthError: (error) => {
    // Token customer tidak sah / sesi ditutup: akses pesan dicabut.
    const { token, end } = useSessionStore.getState();
    if (!token) return;
    if (error.code === 'SESSION_EXPIRED') {
      end(error.details.session?.includes('paid') ? 'closed' : 'expired');
    } else {
      end('invalid');
    }
  },
});
