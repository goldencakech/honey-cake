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

async function openDialog(button: string) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <UsersPage />
    </QueryClientProvider>,
  );
  await userEvent.click(await screen.findByRole('button', { name: button }));
}

const openReset = (name: string) => openDialog(`Reset password ${name}`);
const openEdit = (name: string) => openDialog(`Edit akun ${name}`);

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

describe('UsersPage edit akun', () => {
  beforeEach(() => {
    vi.mocked(api.page).mockResolvedValue({ items: [ADMIN, WAITER], nextCursor: null });
    vi.mocked(api.patch).mockReset();
    useAuthStore.getState().setAuth('jwt-token', ADMIN);
  });

  async function save(name: string, email: string) {
    for (const [label, value] of [['Nama', name], ['Email', email]] as const) {
      await userEvent.clear(screen.getByLabelText(label));
      await userEvent.type(screen.getByLabelText(label), value);
    }
    await userEvent.click(screen.getByRole('button', { name: 'Simpan' }));
  }

  it('mengirim nama dan email baru lalu menutup dialog', async () => {
    vi.mocked(api.patch).mockResolvedValue({ ...WAITER, name: 'Ayu Lestari', email: 'ayu@honeycake.com' });
    await openEdit('Ayu');
    expect(screen.getByLabelText('Nama')).toHaveValue('Ayu');
    expect(screen.getByLabelText('Email')).toHaveValue('waiter@honeycake.com');
    await save('Ayu Lestari', 'ayu@honeycake.com');

    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/users/u2', { name: 'Ayu Lestari', email: 'ayu@honeycake.com' }));
    await waitFor(() => expect(screen.queryByLabelText('Nama')).not.toBeInTheDocument());
    expect(useAuthStore.getState().user).toEqual(ADMIN);
  });

  it('menolak email yang tidak valid tanpa memanggil API', async () => {
    await openEdit('Ayu');
    await save('Ayu', 'bukan-email');

    expect(await screen.findByText('Format email tidak valid')).toBeInTheDocument();
    expect(api.patch).not.toHaveBeenCalled();
  });

  it('dialog tetap terbuka bila email sudah dipakai', async () => {
    vi.mocked(api.patch).mockRejectedValue(new Error('Email sudah terdaftar.'));
    await openEdit('Ayu');
    await save('Ayu', 'admin@honeycake.com');

    await waitFor(() => expect(api.patch).toHaveBeenCalled());
    expect(screen.getByLabelText('Email')).toHaveValue('admin@honeycake.com');
  });

  it('memperbarui data admin yang sedang masuk', async () => {
    const updated = { ...ADMIN, name: 'Robert' };
    vi.mocked(api.patch).mockResolvedValue(updated);
    await openEdit('Admin');
    await save('Robert', ADMIN.email);

    await waitFor(() => expect(useAuthStore.getState().user).toEqual(updated));
    expect(useAuthStore.getState().token).toBe('jwt-token');
  });
});
