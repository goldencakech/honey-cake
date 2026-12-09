import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router-dom';
import type { OnlinePaymentSummary, SessionWithBill } from '@honeycake/shared';
import { CashierPage } from '../pages/CashierPage';
import { api } from '../lib/api';

vi.mock('../lib/api', () => ({ api: { page: vi.fn(), post: vi.fn(), get: vi.fn() } }));

const LINK = 'https://app.sandbox.midtrans.com/snap/v4/redirection/test-token';

function bill(onlinePayment: OnlinePaymentSummary | null): SessionWithBill {
  return {
    id: 's1',
    tableId: 't2',
    tableNumber: 2,
    status: 'BILL_REQUESTED',
    paymentMethod: 'E_WALLET',
    requiresFirstOrderApproval: false,
    createdBy: 'u1',
    expiresAt: new Date(Date.now() + 3_600_000).toISOString(),
    billRequestedAt: new Date().toISOString(),
    createdAt: new Date().toISOString(),
    closedAt: null,
    onlinePaymentId: onlinePayment ? 'p1' : null,
    orders: [],
    total: 24000,
    undeliveredCount: 0,
    onlinePayment,
  };
}

function renderCashier() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <MemoryRouter>
      <QueryClientProvider client={client}>
        <CashierPage />
      </QueryClientProvider>
    </MemoryRouter>,
  );
}

describe('CashierPage pembayaran Midtrans', () => {
  beforeEach(() => {
    vi.mocked(api.page).mockReset();
    vi.mocked(api.post).mockReset();
    // Shift kasir (fitur bungkus/online): tidak ada shift terbuka. Link Midtrans tidak butuh shift.
    vi.mocked(api.get).mockReset().mockResolvedValue(null);
  });

  it('menampilkan link Midtrans yang masih menunggu pembayaran', async () => {
    vi.mocked(api.page).mockResolvedValue({
      items: [bill({ status: 'PENDING', totalAmount: 24000, providerOrderId: 'HC-abc123', redirectUrl: LINK })],
      nextCursor: null,
    });
    renderCashier();

    expect(await screen.findByText('Link pembayaran pelanggan')).toBeInTheDocument();
    expect(screen.getByText(LINK)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Buka checkout Midtrans/ })).toHaveAttribute('href', LINK);
    expect(screen.getByText('HC-abc123')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Buat link pembayaran/ })).not.toBeInTheDocument();
  });

  it('kasir bisa membuat link bila pelanggan belum membuka checkout', async () => {
    vi.mocked(api.page).mockResolvedValue({ items: [bill(null)], nextCursor: null });
    vi.mocked(api.post).mockResolvedValue({ status: 'PENDING', redirectUrl: LINK });
    renderCashier();

    await userEvent.click(await screen.findByRole('button', { name: /Buat link pembayaran/ }));

    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/sessions/s1/payment', {}));
    // Setelah link dibuat, daftar tagihan diambil ulang agar link tampil
    await waitFor(() => expect(api.page).toHaveBeenCalledTimes(2));
  });

  it('pesanan bungkus kasir dikonfirmasi manual dengan metode kasir, bukan Midtrans', async () => {
    vi.mocked(api.page).mockResolvedValue({
      items: [{ ...bill(null), tableId: null, tableNumber: null, channel: 'TAKEAWAY', source: 'CASHIER', pickupCode: 'AB12CD', paymentMethod: null }],
      nextCursor: null,
    });
    renderCashier();

    expect(await screen.findByRole('button', { name: /Batalkan pesanan/ })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /E-Wallet/ })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Buat link pembayaran/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Buka kembali sesi/ })).not.toBeInTheDocument();
  });
});
