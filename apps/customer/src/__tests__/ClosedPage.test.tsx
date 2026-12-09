import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { channelLabel, serviceLabel } from '@honeycake/shared';
import { ClosedPage } from '../pages/ClosedPage';
import { useSessionStore } from '../stores/session';

describe('ClosedPage', () => {
  beforeEach(() => {
    useSessionStore.setState({ token: null, session: null, endReason: null, lastPickupCode: null });
  });

  it('tidak lagi menawarkan pesan bungkus publik dan mengarahkan ke kasir', () => {
    render(<ClosedPage />);

    expect(screen.getByText('Untuk makan di tempat, pindai QR meja dari pelayan.')).toBeInTheDocument();
    expect(screen.getByText(/Pesan bungkus langsung di kasir/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /bungkus/i })).not.toBeInTheDocument();
  });

  it('tetap menampilkan kode ambil setelah pembayaran bungkus', () => {
    useSessionStore.setState({ endReason: 'closed', lastPickupCode: 'AB12CD' });
    render(<ClosedPage />);

    expect(screen.getByText('Terima kasih!')).toBeInTheDocument();
    expect(screen.getByText('AB12CD')).toBeInTheDocument();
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
