import { createApiClient } from '@honeycake/shared';
import { toast } from '@honeycake/shared/ui';
import { useAuthStore } from '../stores/auth';

export const api = createApiClient({
  baseURL: import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api/v1',
  getToken: () => useAuthStore.getState().token,
  onAuthError: (error) => {
    // Token kedaluwarsa / dicabut (logout, akun dinonaktifkan): kembali ke login.
    if (error.status === 401 && useAuthStore.getState().token) {
      useAuthStore.getState().logout();
      toast.info('Sesi login berakhir. Silakan masuk kembali.');
    }
  },
});
