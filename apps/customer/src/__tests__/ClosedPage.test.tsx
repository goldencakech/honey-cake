import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { channelLabel, serviceLabel } from '@honeycake/shared';
import { App } from '../App';
import { useSessionStore } from '../stores/session';

function open(path = '/closed') {
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter initialEntries={[path]}>
        <App />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('ClosedPage', () => {
  beforeEach(() => {
    useSessionStore.setState({ token: null, session: null, endReason: null, lastPickupCode: null });
  });

  it('tidak lagi menawarkan pesan bungkus publik dan mengarahkan ke kasir', () => {
    open();

    expect(screen.getByText('Untuk makan di tempat, pindai QR meja dari pelayan.')).toBeInTheDocument();
    expect(screen.getByText(/Pesan bungkus langsung di kasir/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /bungkus/i })).not.toBeInTheDocument();
  });

  it('tetap menampilkan kode ambil setelah pembayaran bungkus', () => {
    useSessionStore.setState({ endReason: 'closed', lastPickupCode: 'AB12CD' });
    open();

    expect(screen.getByText('Terima kasih!')).toBeInTheDocument();
    expect(screen.getByText('AB12CD')).toBeInTheDocument();
  });

  // Alamat kembali yang benar-benar dikirim Midtrans setelah membayar lewat QR/link kasir.
  const back = (status: string) => `/bill?order_id=HC-1&payment=return&status_code=200&transaction_status=${status}`;

  it.each([
    ['settlement', 'Terima kasih!'],
    ['capture', 'Terima kasih!'],
    ['pending', 'Pembayaran sedang diproses'],
    ['expire', 'Pembayaran belum berhasil'],
    ['deny', 'Pembayaran belum berhasil'],
  ])('menampilkan hasil bayar dari link kasir: %s', async (status, title) => {
    open(back(status));

    expect(await screen.findByText(title)).toBeInTheDocument();
    expect(screen.queryByText('Pesan di HoneyCake')).not.toBeInTheDocument();
    expect(screen.queryByText(/Ingin dibawa pulang/)).not.toBeInTheDocument();
  });

  it('tidak menganggap lunas bila Midtrans tidak menyebut statusnya', async () => {
    open('/bill?payment=return');

    expect(await screen.findByText('Pembayaran sedang diproses')).toBeInTheDocument();
    expect(screen.queryByText('Terima kasih!')).not.toBeInTheDocument();
  });

  it('menampilkan belum berhasil saat kembali dari link yang dibatalkan kasir', async () => {
    open('/bill?payment=return&result=failed&order_id=HC-1');

    expect(await screen.findByText('Pembayaran belum berhasil')).toBeInTheDocument();
  });

  it('membuka tagihan tanpa sesi tetap ke halaman awal', async () => {
    open('/bill');

    expect(await screen.findByText('Pesan di HoneyCake')).toBeInTheDocument();
  });
});

describe('label channel', () => {
  it('membedakan meja, bungkus, dan platform online', () => {
    expect(serviceLabel({ tableNumber: 5, channel: 'DINE_IN' })).toBe('Meja 5');
    expect(serviceLabel({ tableNumber: null, channel: 'TAKEAWAY', pickupCode: 'AB12CD', customerName: 'Rina' })).toBe('Bungkus · AB12CD · Rina');
    expect(serviceLabel({ tableNumber: null, channel: 'ONLINE', platform: 'SHOPEEFOOD', externalOrderId: 'SP-9' })).toBe('ShopeeFood · SP-9');
    expect(channelLabel({ tableNumber: null, channel: 'ONLINE', platform: 'GOFOOD' })).toBe('GoFood');
    expect(channelLabel({ tableNumber: null, channel: 'TAKEAWAY' })).toBe('Bungkus');
  });
});
