import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ApiError, type CustomerSession } from '@honeycake/shared';
import { BillPage } from '../pages/BillPage';
import { OrdersPage } from '../pages/OrdersPage';
import { useSessionStore } from '../stores/session';
import { api } from '../lib/api';

vi.mock('../lib/api', () => ({ api: { get: vi.fn(), post: vi.fn() } }));

const SESSION = {
  id: 's1', tableNumber: 5, channel: 'DINE_IN', status: 'ACTIVE', paymentMethod: null, pickupCode: null,
} as unknown as CustomerSession;
const OFFLINE = new ApiError(0, 'NETWORK_ERROR', 'Tidak dapat terhubung ke server.');
const EMPTY = { session: SESSION, orders: [], total: 0 };

function open(path: string) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path="/orders" element={<OrdersPage />} />
          <Route path="/bill" element={<BillPage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe.each([
  { path: '/orders', failed: 'Gagal memuat pesanan', empty: 'Belum ada pesanan' },
  { path: '/bill', failed: 'Gagal memuat tagihan', empty: 'Belum ada tagihan' },
])('$path saat API bermasalah', ({ path, failed, empty }) => {
  beforeEach(() => {
    vi.mocked(api.get).mockReset();
    useSessionStore.setState({ token: 'jwt-token', session: SESSION, endReason: null, lastPickupCode: null });
  });

  it('menampilkan gagal memuat, bukan kosong, lalu pulih setelah coba lagi', async () => {
    vi.mocked(api.get).mockRejectedValueOnce(OFFLINE).mockResolvedValue(EMPTY);
    open(path);

    expect(await screen.findByText(failed)).toBeInTheDocument();
    expect(screen.getByRole('alert')).toHaveTextContent('Tidak dapat terhubung ke server.');
    expect(screen.queryByText(empty)).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));
    expect(await screen.findByText(empty)).toBeInTheDocument();
    expect(screen.queryByText(failed)).not.toBeInTheDocument();
  });

  it('tidak berkedip ke layar memuat selama mencoba lagi', async () => {
    vi.mocked(api.get).mockRejectedValueOnce(OFFLINE).mockReturnValue(new Promise(() => {}));
    open(path);

    await userEvent.click(await screen.findByRole('button', { name: 'Coba lagi' }));
    expect(await screen.findByText('Sedang menghubungi server…')).toBeInTheDocument();
    expect(screen.getByText(failed)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Coba lagi/ })).toBeDisabled();
  });
});
