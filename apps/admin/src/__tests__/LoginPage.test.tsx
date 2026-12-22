import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { LoginPage, loginSchema } from '../pages/LoginPage';
import { useAuthStore } from '../stores/auth';
import { api } from '../lib/api';

vi.mock('../lib/api', () => ({ api: { post: vi.fn() } }));

function renderLogin() {
  return render(
    <MemoryRouter>
      <LoginPage />
    </MemoryRouter>,
  );
}

describe('LoginPage', () => {
  beforeEach(() => {
    useAuthStore.getState().logout();
    vi.mocked(api.post).mockReset();
  });

  it('schema menolak email tidak valid dan password kosong', () => {
    const result = loginSchema.safeParse({ email: 'bukan-email', password: '' });
    expect(result.success).toBe(false);
  });

  it('menampilkan pesan validasi inline tanpa memanggil API', async () => {
    renderLogin();
    await userEvent.click(screen.getByRole('button', { name: 'Masuk' }));

    expect(await screen.findByText('Email wajib diisi')).toBeInTheDocument();
    expect(screen.getByText('Password wajib diisi')).toBeInTheDocument();
    expect(api.post).not.toHaveBeenCalled();
  });

  it('tidak menyediakan pendaftaran akun', () => {
    renderLogin();
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
    expect(screen.queryByText(/daftar/i)).not.toBeInTheDocument();
  });

  it('menyimpan token dan user setelah login berhasil', async () => {
    vi.mocked(api.post).mockResolvedValue({
      accessToken: 'jwt-token',
      user: { id: 'u1', name: 'Budi', email: 'kasir@honeycake.com', role: 'cashier', isActive: true },
    });
    renderLogin();

    await userEvent.type(screen.getByLabelText('Email'), 'kasir@honeycake.com');
    await userEvent.type(screen.getByLabelText('Password'), 'Passw0rd!2026');
    await userEvent.click(screen.getByRole('button', { name: 'Masuk' }));

    await waitFor(() => expect(useAuthStore.getState().token).toBe('jwt-token'));
    expect(api.post).toHaveBeenCalledWith('/auth/login', { email: 'kasir@honeycake.com', password: 'Passw0rd!2026' });
    expect(useAuthStore.getState().user?.role).toBe('cashier');
  });
});
