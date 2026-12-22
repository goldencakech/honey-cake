import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router-dom';
import type { CashierShift, OnlinePaymentSummary, Order, SessionWithBill } from '@honeycake/shared';
import { CashierPage } from '../pages/CashierPage';
import { api } from '../lib/api';
import { useAuthStore } from '../stores/auth';

vi.mock('../lib/api', () => ({ api: { page: vi.fn(), post: vi.fn(), get: vi.fn(), patch: vi.fn() } }));

/** Halaman kasir memanggil api.page untuk tagihan (/sessions) dan pesanan siap diserahkan (/orders). */
function mockPages({ bills = [] as SessionWithBill[], ready = [] as Order[] }) {
  vi.mocked(api.page).mockImplementation(async (path: string) =>
    ({ items: [...(path === '/orders' ? ready : bills)], nextCursor: null }) as never,
  );
}

const SHIFT: CashierShift = {
  id: 'sh1',
  period: 'MORNING',
  status: 'OPEN',
  openedAt: new Date(2026, 11, 9, 9, 33).toISOString(),
  openedBy: 'kasir-1',
  openedByName: 'Budi Kasir',
  openingCash: 0,
  sales: { CASH: 0, E_WALLET: 0, M_BANKING: 0 },
  paymentCount: 0,
  cashExpenses: 0,
  nonCashExpenses: 0,
  expectedCash: 0,
  actualCash: null,
  difference: null,
  closingNote: null,
  closedAt: null,
  closedBy: null,
  closedByName: null,
};

function order(overrides: Partial<Order>): Order {
  return {
    id: 'o1',
    sessionId: 's1',
    tableNumber: null,
    channel: 'TAKEAWAY',
    pickupCode: 'AB12CD',
    orderItems: [{ menuId: 'm1', name: 'Honey Cake', unitPrice: 24000, quantity: 1, lineTotal: 24000, notes: null, selectedVariants: [] }],
    subtotal: 24000,
    orderStatus: 'READY',
    statusHistory: [],
    createdAt: new Date().toISOString(),
    ...overrides,
  };
}

function takeaway(orders: Order[], undeliveredCount: number): SessionWithBill {
  return {
    ...bill(null),
    tableId: null,
    tableNumber: null,
    channel: 'TAKEAWAY',
    source: 'CASHIER',
    pickupCode: 'AB12CD',
    paymentMethod: null,
    orders,
    undeliveredCount,
  };
}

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

const PENDING: OnlinePaymentSummary = {
  status: 'PENDING', totalAmount: 24000, providerOrderId: 'HC-abc123', redirectUrl: LINK, startedByStaff: true,
};

function cashierBill(): SessionWithBill {
  return { ...bill(null), tableId: null, tableNumber: null, channel: 'TAKEAWAY', source: 'CASHIER', pickupCode: 'AB12CD', paymentMethod: null };
}

function withShift() {
  vi.mocked(api.get).mockResolvedValue(SHIFT);
  useAuthStore.setState({ token: 't', user: { id: 'kasir-1', name: 'Budi Kasir', email: 'budi@example.test', role: 'cashier' } as never });
}

function openTab() {
  const tab = { opener: window, location: { href: '' }, close: vi.fn() };
  vi.spyOn(window, 'open').mockReturnValue(tab as never);
  return tab;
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
    vi.mocked(api.patch).mockReset();
    useAuthStore.setState({ token: null, user: null });
    // Shift kasir (fitur bungkus/online): tidak ada shift terbuka. Link Midtrans tidak butuh shift.
    vi.mocked(api.get).mockReset().mockResolvedValue(null);
  });

  it('menu pembayaran bungkus hanya berisi Pembayaran Online dan Cash', async () => {
    mockPages({ bills: [cashierBill()] });
    renderCashier();

    const options = await screen.findAllByRole('radio');
    expect(options.map((o) => o.textContent)).toEqual(['Pembayaran Online', 'Cash']);
    expect(screen.queryByText(/pastikan dana sudah masuk/)).not.toBeInTheDocument();
    expect(screen.queryByText(/M-Banking|E-Wallet/)).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Batalkan pesanan/ })).toBeEnabled();
    expect(screen.queryByRole('button', { name: /Buka kembali sesi/ })).not.toBeInTheDocument();
  });

  it('kasir tanpa shift tidak bisa memulai pembayaran', async () => {
    mockPages({ bills: [cashierBill()] });
    renderCashier();

    await userEvent.click(await screen.findByRole('radio', { name: 'Pembayaran Online' }));
    expect(screen.getByRole('button', { name: /Bayar via Midtrans/ })).toBeDisabled();
    await userEvent.click(screen.getByRole('radio', { name: 'Cash' }));
    expect(screen.getByRole('button', { name: /Konfirmasi & Tutup/ })).toBeDisabled();
  });

  it.each([
    ['bungkus', () => cashierBill()],
    ['makan di tempat (tunai)', () => ({ ...bill(null), paymentMethod: 'CASH' as const })],
  ])('Pembayaran Online %s membuka checkout, menunggu, lalu menandai lunas', async (_, makeBill) => {
    withShift();
    const tab = openTab();
    const bills = [makeBill()];
    let status = 'PENDING';
    mockPages({ bills });
    vi.mocked(api.post).mockImplementation(async (path: string) => {
      if (path === '/sessions/s1/payment') {
        bills[0] = { ...bills[0], paymentMethod: 'E_WALLET', onlinePayment: PENDING };
        return { status: 'PENDING', redirectUrl: LINK } as never;
      }
      if (status === 'PAID') bills.length = 0;
      return { status } as never;
    });
    renderCashier();

    await waitFor(async () => {
      await userEvent.click(await screen.findByRole('radio', { name: 'Pembayaran Online' }));
      expect(screen.getByRole('button', { name: /Bayar via Midtrans/ })).toBeEnabled();
    });
    await userEvent.click(screen.getByRole('button', { name: /Bayar via Midtrans/ }));
    expect(api.post).toHaveBeenCalledWith('/sessions/s1/payment', {});
    await waitFor(() => expect(tab.location.href).toBe(LINK));

    expect(await screen.findByText('Link pembayaran pelanggan')).toBeInTheDocument();
    expect(screen.queryByRole('radio')).not.toBeInTheDocument();
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/sessions/s1/payment/refresh', {}));

    status = 'PAID';
    await userEvent.click(screen.getByRole('button', { name: /Periksa status/ }));
    expect(await screen.findByText(/Lunas via Pembayaran Online/)).toBeInTheDocument();
    expect(await screen.findByText('Belum ada permintaan tagihan')).toBeInTheDocument();
    expect(vi.mocked(api.post).mock.calls.some(([path]) => path.endsWith('/close'))).toBe(false);
  });

  it('menampilkan link yang masih menunggu dan menahan pembatalan pesanan', async () => {
    mockPages({ bills: [{ ...cashierBill(), paymentMethod: 'E_WALLET', onlinePayment: PENDING }] });
    vi.mocked(api.post).mockResolvedValue({ status: 'PENDING' });
    renderCashier();

    expect(await screen.findByText(LINK)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Buka checkout Midtrans/ })).toHaveAttribute('href', LINK);
    expect(screen.getByText('HC-abc123')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Batalkan pesanan/ })).toBeDisabled();
    expect(screen.queryByRole('button', { name: /Konfirmasi & Tutup/ })).not.toBeInTheDocument();
  });

  it('percobaan yang kedaluwarsa kembali ke menu dan bisa diulang', async () => {
    withShift();
    const bills: SessionWithBill[] = [{ ...cashierBill(), paymentMethod: 'E_WALLET', onlinePayment: PENDING }];
    mockPages({ bills });
    vi.mocked(api.post).mockImplementation(async () => {
      bills[0] = cashierBill();
      return { status: 'FAILED' } as never;
    });
    renderCashier();

    await userEvent.click(await screen.findByRole('radio', { name: 'Pembayaran Online' }));
    await waitFor(() => expect(screen.getByRole('button', { name: /Bayar via Midtrans/ })).toBeEnabled());
    expect(screen.queryByText(/Lunas via/)).not.toBeInTheDocument();
  });

  it('kasir membatalkan pembayaran online lalu bisa menerima tunai', async () => {
    withShift();
    const bills: SessionWithBill[] = [{ ...cashierBill(), paymentMethod: 'E_WALLET', onlinePayment: PENDING }];
    mockPages({ bills });
    vi.mocked(api.post).mockImplementation(async (path: string) => {
      if (!path.endsWith('/cancel')) return { status: 'PENDING' } as never;
      bills[0] = cashierBill();
      return { status: 'FAILED' } as never;
    });
    renderCashier();

    await userEvent.click(await screen.findByRole('button', { name: /Batalkan pembayaran online/ }));
    await userEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Ya, batalkan' }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/sessions/s1/payment/cancel', {}));
    expect(await screen.findByRole('radio', { name: 'Cash' })).toBeChecked();
    expect(screen.getByRole('button', { name: /Konfirmasi & Tutup/ })).toBeEnabled();
  });

  it('pilihan online pelanggan: tunai terkunci, tanpa shift tetap bisa dibuatkan link, pop-up terblokir ditangani', async () => {
    mockPages({ bills: [bill(null)] });
    vi.spyOn(window, 'open').mockReturnValue(null);
    vi.mocked(api.post).mockResolvedValue({ status: 'PENDING', redirectUrl: LINK });
    renderCashier();

    expect(await screen.findByRole('radio', { name: 'Cash' })).toBeDisabled();
    expect(screen.getByRole('button', { name: /Buka kembali sesi/ })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Bayar via Midtrans/ }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/sessions/s1/payment', {}));
  });

  it('pembayaran yang dimulai pelanggan tidak bisa dibatalkan kasir', async () => {
    mockPages({ bills: [bill({ ...PENDING, startedByStaff: false })] });
    vi.mocked(api.post).mockResolvedValue({ status: 'PENDING' });
    renderCashier();

    expect(await screen.findByText(LINK)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Batalkan pembayaran online/ })).not.toBeInTheDocument();
  });
});

describe('CashierPage serah terima bungkus/online', () => {
  beforeEach(() => {
    vi.mocked(api.page).mockReset();
    vi.mocked(api.patch).mockReset().mockResolvedValue({});
    vi.mocked(api.get).mockReset().mockResolvedValue(null);
  });

  it('bungkus belum bayar ditahan, bungkus lunas kirim pickupCode, dan online konfirmasi sebelum serah terima', async () => {
    const unpaidPickup = order({ id: 'o1', sessionId: 's1', pickupCode: 'AB12CD' });
    const paidPickup = order({ id: 'o3', sessionId: 's8', pickupCode: 'XY99ZZ' });
    const online = order({ id: 'o2', sessionId: 's9', channel: 'ONLINE', platform: 'GOFOOD', externalOrderId: 'GF-77', pickupCode: null });
    mockPages({ bills: [takeaway([unpaidPickup], 1)], ready: [unpaidPickup, paidPickup, online] });
    renderCashier();

    expect(await screen.findByText(/Siap diserahkan · 3 pesanan/)).toBeInTheDocument();
    expect(screen.getByText('Belum bayar')).toBeInTheDocument();
    // Bungkus belum bayar dinonaktifkan; bungkus lunas aktif.
    const pickupButtons = screen.getAllByRole('button', { name: 'Sudah diambil' });
    expect(pickupButtons[0]).toBeDisabled();
    expect(pickupButtons[1]).toBeEnabled();

    await userEvent.click(screen.getByRole('button', { name: 'Diserahkan ke driver' }));
    let dialog = await screen.findByRole('dialog');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Diserahkan ke driver' }));
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/orders/o2/handover', {}));

    await userEvent.click(pickupButtons[1]);
    dialog = await screen.findByRole('dialog');
    expect(dialog).toHaveTextContent('XY99ZZ');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Sudah diambil' }));
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/orders/o3/handover', { pickupCode: 'XY99ZZ' }));
    expect(api.post).not.toHaveBeenCalled();
  });

  it('peringatan hilang bila semua pesanan sudah DELIVERED', async () => {
    mockPages({ bills: [takeaway([order({ orderStatus: 'DELIVERED' })], 0)] });
    renderCashier();

    expect(await screen.findByRole('button', { name: /Batalkan pesanan/ })).toBeInTheDocument();
    expect(screen.queryByText(/belum diserahkan/)).not.toBeInTheDocument();
    expect(screen.queryByText(/Siap diserahkan/)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Sudah diambil' })).not.toBeInTheDocument();
  });
});

describe('CashierPage dialog konfirmasi pembayaran', () => {
  beforeEach(() => {
    vi.mocked(api.page).mockReset();
    vi.mocked(api.post).mockReset().mockResolvedValue({});
    vi.mocked(api.get).mockReset().mockResolvedValue(SHIFT);
    useAuthStore.setState({ token: 't', user: { id: 'kasir-1', name: 'Budi Kasir', email: 'budi@example.test', role: 'cashier' } as never });
  });

  it('menyebut shift aktif, tanpa area body kosong, dan mengirim shift tersebut', async () => {
    mockPages({ bills: [takeaway([order({ orderStatus: 'DELIVERED' })], 0)] });
    renderCashier();

    await userEvent.click(await screen.findByRole('button', { name: /Konfirmasi & Tutup/ }));
    const dialog = await screen.findByRole('dialog');
    expect(dialog).toHaveTextContent(/Rp\s?24\.000 via Cash\. Pembayaran tunai masuk ke Shift Pagi · dibuka Budi Kasir 09[.:]33\./);
    expect(dialog).not.toHaveTextContent(/shift yang dipilih/);
    expect(dialog.querySelector('.overflow-y-auto')).toBeNull();
    await userEvent.click(within(dialog).getByRole('button', { name: /Konfirmasi & Tutup/ }));
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith('/sessions/s1/close', { paymentMethod: 'CASH', shiftId: 'sh1', expectedTotal: 24000 }),
    );
  });
});
