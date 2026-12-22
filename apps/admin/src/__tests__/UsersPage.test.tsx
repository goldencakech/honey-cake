import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import type { User } from '@honeycake/shared';
import { UsersPage } from '../pages/UsersPage';
import { useAuthStore } from '../stores/auth';
import { api } from '../lib/api';

vi.mock('../lib/api', () => ({ api: { page: vi.fn(), post: vi.fn(), patch: vi.fn() } }));

const ADMIN: User = { id: 'u1', name: 'Admin', email: 'admin@honeycake.com', role: 'admin', isActive: true };
const WAITER: User = { id: 'u2', name: 'Ayu', email: 'waiter@honeycake.com', role: 'waiter', isActive: true };

async function openReset(name: string) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <UsersPage />
    </QueryClientProvider>,
  );
  await userEvent.click(await screen.findByRole('button', { name: `Reset password ${name}` }));
}

async function fill(password: string, confirmation = password) {
  await userEvent.type(screen.getByLabelText('Password baru'), password);
  await userEvent.type(screen.getByLabelText('Ulangi password baru'), confirmation);
  await userEvent.click(screen.getByRole('button', { name: 'Simpan password' }));
}

describe('UsersPage reset password', () => {
  beforeEach(() => {
    vi.mocked(api.page).mockResolvedValue({ items: [ADMIN, WAITER], nextCursor: null });
    vi.mocked(api.post).mockReset().mockResolvedValue(WAITER);
    useAuthStore.getState().setAuth('jwt-token', ADMIN);
  });

  it('menolak konfirmasi yang berbeda tanpa memanggil API', async () => {
    await openReset('Ayu');
    await fill('Baru12345', 'Baru54321');

    expect(await screen.findByText('Password tidak sama')).toBeInTheDocument();
    expect(api.post).not.toHaveBeenCalled();
  });

  it('mengirim password baru staff dan admin tetap masuk', async () => {
    await openReset('Ayu');
    await fill('Baru12345');

    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/users/u2/reset-password', { password: 'Baru12345' }));
    await waitFor(() => expect(screen.queryByLabelText('Password baru')).not.toBeInTheDocument());
    expect(useAuthStore.getState().token).toBe('jwt-token');
  });

  it('mengeluarkan admin setelah mereset password sendiri', async () => {
    await openReset('Admin');
    await fill('Baru12345');

    await waitFor(() => expect(useAuthStore.getState().token).toBeNull());
  });
});
