import { describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ReportsPage, type DailyReport } from '../pages/ReportsPage';
import { api } from '../lib/api';

vi.mock('../lib/api', () => ({ api: { get: vi.fn(), post: vi.fn() } }));

const zero = { count: 0, total: 0 };
const platform = { count: 0, gross: 0, commission: 0, net: 0, unreconciled: 0 };
const provider = { count: 0, gross: 0, deductions: 0, net: 0 };

const REPORT: DailyReport = {
  date: '2026-12-09',
  totalSales: 117000,
  paidSessions: 1,
  byMethod: { M_BANKING: zero, E_WALLET: zero, CASH: zero, PLATFORM: { count: 1, total: 117000 } },
  byChannel: { DINE_IN: zero, TAKEAWAY: zero, ONLINE: { count: 1, total: 117000 } },
  byPlatform: { GOFOOD: { ...platform, count: 1, gross: 117000, commission: 23400, net: 93600 }, GRABFOOD: platform, SHOPEEFOOD: platform },
  items: [{ menuId: 'm1', name: 'Honey Cake', quantity: 3, price: 39000 }],
  payments: [
    {
      id: 'p1',
      sessionId: 's1',
      tableNumber: null,
      channel: 'ONLINE',
      platform: 'GOFOOD',
      externalOrderId: 'GF-123456789',
      customerName: 'Pelanggan Dengan Nama Panjang',
      method: 'PLATFORM',
      totalAmount: 117000,
      commission: 23400,
      status: 'PAID',
      paidAt: new Date().toISOString(),
    },
  ],
  delivery: { byProvider: { GOFOOD: provider, GRABFOOD: provider, SHOPEEFOOD: provider }, sales: [] },
};

describe('ReportsPage tabel transaksi', () => {
  it('tabel transaksi bisa di-scroll horizontal dan kolom Jumlah/Komisi tidak dipotong', async () => {
    vi.mocked(api.get).mockResolvedValue(REPORT);
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <ReportsPage />
      </QueryClientProvider>,
    );

    const scroller = await screen.findByTestId('transactions-scroll');
    expect(scroller).toHaveClass('overflow-x-auto');
    // Kartu tidak boleh memaksa kolom grid melebar (penyebab terpotong di 1440px).
    expect(scroller.closest('.min-w-0')).not.toBeNull();
    expect(scroller.parentElement?.parentElement?.className).toMatch(/minmax\(0,/);

    const table = within(scroller).getByRole('table');
    expect(table.className).toMatch(/min-w-\[/);
    expect(within(table).getByRole('columnheader', { name: 'Jumlah' })).toBeInTheDocument();
    const amount = within(table).getByText(/Rp\s?117\.000/);
    expect(amount.closest('td')).toHaveClass('whitespace-nowrap');
    expect(within(table).getByText(/Komisi Rp\s?23\.400/)).toBeInTheDocument();
  });
});

describe('ReportsPage cetak', () => {
  const open = async (report: DailyReport) => {
    vi.mocked(api.get).mockResolvedValue(report);
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <ReportsPage />
      </QueryClientProvider>,
    );
    await screen.findByTestId('transactions-scroll');
  };

  it('mencetak tanggal laporan tanpa tombol dan kolom tanggal', async () => {
    await open(REPORT);

    expect(screen.getByText('Tanggal laporan: Rabu, 9 Desember 2026')).toHaveClass('hidden', 'print:block');
    expect(screen.getByRole('button', { name: 'Cetak' }).closest('.print\\:hidden')).not.toBeNull();
    expect(screen.getByLabelText('Tanggal laporan').closest('.print\\:hidden')).not.toBeNull();
  });

  it('bagian impor hanya tercetak bila ada transaksi di luar kasir', async () => {
    const heading = () => screen.getByText('Transaksi di luar kasir');
    await open(REPORT);
    expect(heading().closest('.print\\:hidden')).not.toBeNull();
    cleanup();

    const sale = { id: 'd1', provider: 'GOFOOD' as const, externalOrderId: 'GF-9', gross: 50000, deductions: 10000, net: 40000 };
    await open({ ...REPORT, delivery: { ...REPORT.delivery, sales: [sale] } });
    expect(heading().closest('.print\\:hidden')).toBeNull();
  });
});
