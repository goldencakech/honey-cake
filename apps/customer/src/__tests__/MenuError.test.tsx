import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ApiError, type Menu } from '@honeycake/shared';
import { MenuDetailPage } from '../pages/MenuDetailPage';
import { MenuPage } from '../pages/MenuPage';
import { api } from '../lib/api';

vi.mock('../lib/api', () => ({ api: { get: vi.fn(), page: vi.fn() } }));

const LATTE: Menu = {
  id: 'm1', name: 'Honey Latte', categoryId: 'c1', price: 32000, description: '', imageUrl: null, isAvailable: true, variants: [],
};
const OFFLINE = new ApiError(0, 'NETWORK_ERROR', 'Tidak dapat terhubung ke server.');

function open(path: string) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path="/menu" element={<MenuPage />} />
          <Route path="/menu/:id" element={<MenuDetailPage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('menu saat API bermasalah', () => {
  beforeEach(() => {
    vi.mocked(api.get).mockReset().mockResolvedValue([{ id: 'c1', name: 'Kopi', sortOrder: 1 }]);
    vi.mocked(api.page).mockReset();
  });

  it('menampilkan gagal memuat, lalu menu dan kategori muncul setelah coba lagi', async () => {
    vi.mocked(api.get).mockRejectedValueOnce(OFFLINE);
    vi.mocked(api.page).mockRejectedValueOnce(OFFLINE).mockResolvedValue({ items: [LATTE], nextCursor: null });
    open('/menu');

    expect(await screen.findByText('Gagal memuat menu')).toBeInTheDocument();
    expect(screen.getByRole('alert')).toHaveTextContent('Tidak dapat terhubung ke server.');
    expect(screen.queryByText('Menu tidak ditemukan')).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));
    expect(await screen.findByText('Honey Latte')).toBeInTheDocument();
    expect(await screen.findByRole('button', { name: 'Kopi' })).toBeInTheDocument();
    expect(screen.queryByText('Gagal memuat menu')).not.toBeInTheDocument();
  });

  it('tetap menulis tidak ditemukan bila hasilnya memang kosong', async () => {
    vi.mocked(api.page).mockResolvedValue({ items: [], nextCursor: null });
    open('/menu');

    expect(await screen.findByText('Menu tidak ditemukan')).toBeInTheDocument();
    expect(screen.queryByText('Gagal memuat menu')).not.toBeInTheDocument();
  });

  it('tetap menampilkan menu bila hanya kategori yang gagal', async () => {
    vi.mocked(api.get).mockRejectedValue(OFFLINE);
    vi.mocked(api.page).mockResolvedValue({ items: [LATTE], nextCursor: null });
    open('/menu');

    expect(await screen.findByText('Honey Latte')).toBeInTheDocument();
  });

  it('membedakan API mati dan menu yang tidak ada di halaman detail', async () => {
    vi.mocked(api.get).mockRejectedValueOnce(OFFLINE).mockRejectedValue(new ApiError(404, 'NOT_FOUND', 'Menu tidak ditemukan.'));
    open('/menu/m1');

    expect(await screen.findByText('Gagal memuat menu')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));
    expect(await screen.findByText('Menu tidak ditemukan')).toBeInTheDocument();
  });
});
