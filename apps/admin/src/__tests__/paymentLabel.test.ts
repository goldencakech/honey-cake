import { expect, it } from 'vitest';
import { billMethodLabel, paymentLabel } from '@honeycake/shared';

it('catatan lama tetap berlabel asli, pembayaran Midtrans berlabel online', () => {
  expect(paymentLabel({ method: 'M_BANKING' })).toBe('M-Banking');
  expect(paymentLabel({ method: 'E_WALLET' })).toBe('E-Wallet / QRIS');
  expect(paymentLabel({ method: 'CASH' })).toBe('Bayar di Kasir');
  expect(paymentLabel({ method: 'E_WALLET', gateway: 'MIDTRANS' })).toBe('Pembayaran Online (Midtrans)');
  expect(billMethodLabel('M_BANKING')).toBe('Pembayaran Online');
  expect(billMethodLabel('CASH')).toBe('Cash');
});
