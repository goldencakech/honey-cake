import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import type { Menu } from '@honeycake/shared';
import { NewOrderDialog, buildCashierOrder } from '../components/NewOrderDialog';
import { importMessage } from '../components/DeliveryReport';
import { api } from '../lib/api';

vi.mock('../lib/api', () => ({ api: { post: vi.fn(), page: vi.fn() } }));

const cake: Menu = {
  id: 'm1',
  name: 'Honey Cake',
  categoryId: 'c1',
  price: 30000,
  description: '',
  imageUrl: null,
  isAvailable: true,
  variants: [{ name: 'Ukuran', options: [{ label: 'Regular', extraPrice: 0 }, { label: 'Large', extraPrice: 10000 }] }],
};

function renderDialog(shiftId: string | null = 'shift-1') {
  const onCreated = vi.fn();
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <QueryClientProvider client={client}>
      <NewOrderDialog open onClose={() => {}} onCreated={onCreated} shiftId={shiftId} />
    </QueryClientProvider>,
  );
  return onCreated;
}

describe('NewOrderDialog', () => {
  beforeEach(() => {
    vi.mocked(api.post).mockReset();
    vi.mocked(api.page).mockResolvedValue({ items: [cake], nextCursor: null });
  });

  it('menyusun body bungkus tanpa field platform', () => {
    const line = { key: 'k', menu: cake, quantity: 2, variants: { Ukuran: 'Large' } };
    expect(buildCashierOrder('TAKEAWAY', [line], { customerName: ' Rina ', platform: 'GOFOOD', externalOrderId: 'x', commission: '' })).toEqual({
      type: 'TAKEAWAY',
      customerName: 'Rina',
      items: [{ menuId: 'm1', quantity: 2, variants: [{ name: 'Ukuran', label: 'Large' }] }],
    });
  });

  it('mengirim pesanan bungkus ke dapur', async () => {
    vi.mocked(api.post).mockResolvedValue({ session: { id: 's1', pickupCode: 'AB12CD' }, order: {}, payment: null });
    const onCreated = renderDialog();

    await userEvent.click(await screen.findByRole('button', { name: /Honey Cake/ }));
    await userEvent.click(screen.getByRole('button', { name: 'Tambah Honey Cake' }));
    expect(screen.getByLabelText('Jumlah Honey Cake')).toHaveTextContent('2');
    await userEvent.click(screen.getByRole('button', { name: 'Kirim ke dapur' }));

    await waitFor(() => expect(onCreated).toHaveBeenCalled());
    expect(api.post).toHaveBeenCalledWith('/cashier/orders', {
      type: 'TAKEAWAY',
      customerName: undefined,
      items: [{ menuId: 'm1', quantity: 2, variants: [{ name: 'Ukuran', label: 'Regular' }] }],
    });
  });

  it('mencatat pesanan online dengan platform, ID eksternal, dan shift', async () => {
    vi.mocked(api.post).mockResolvedValue({ session: { id: 's2' }, order: {}, payment: { id: 'p1' } });
    renderDialog();

    await userEvent.click(screen.getByRole('radio', { name: /Online/ }));
    await userEvent.selectOptions(screen.getByLabelText('Platform'), 'SHOPEEFOOD');
    await userEvent.type(screen.getByLabelText('ID pesanan aplikasi'), ' #sp/77 ');
    await userEvent.type(screen.getByLabelText('Komisi platform (Rp, opsional)'), '6000');
    await userEvent.click(await screen.findByRole('button', { name: /Honey Cake/ }));
    await userEvent.type(screen.getByLabelText('Catatan Honey Cake'), 'less ice');
    await userEvent.click(screen.getByRole('button', { name: 'Simpan & tandai lunas' }));

    await userEvent.click(await screen.findByRole('button', { name: 'Ya, simpan & tandai lunas' }));

    await waitFor(() => expect(api.post).toHaveBeenCalled());
    expect(api.post).toHaveBeenCalledWith('/cashier/orders', expect.objectContaining({
      type: 'ONLINE', platform: 'SHOPEEFOOD', externalOrderId: '#SP/77', commission: 6000, shiftId: 'shift-1',
      items: [expect.objectContaining({ menuId: 'm1', quantity: 1, notes: 'less ice' })],
    }));
  });

  it('menahan pesanan online bila kasir belum membuka shift', async () => {
    renderDialog(null);

    await userEvent.click(screen.getByRole('radio', { name: /Online/ }));
    expect(screen.getByRole('alert')).toHaveTextContent('Buka shift kasir Anda terlebih dahulu');
    expect(screen.getByRole('button', { name: 'Simpan & tandai lunas' })).toBeDisabled();
  });

  it('ringkasan impor CSV menyebut rekonsiliasi', () => {
    expect(importMessage({ added: 1, duplicates: 2, reconciled: 3 })).toBe(
      '3 pesanan kasir direkonsiliasi · 1 transaksi di luar kasir ditambahkan · 2 sudah tercatat.',
    );
  });
});
