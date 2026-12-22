export type PaymentReturn = 'paid' | 'pending' | 'failed';

const PAID = ['settlement', 'capture'];
const FAILED = ['deny', 'cancel', 'expire', 'failure'];

/**
 * Halaman tujuan saat tidak ada sesi. Pelanggan yang membayar lewat QR/link dari kasir kembali dari
 * Midtrans ke /bill?payment=return tanpa sesi meja, jadi hasilnya dibawa ke /closed.
 * Hanya untuk tampilan: parameter URL bisa diubah siapa pun, pelunasan tetap ditentukan server.
 */
export function closedPath({ pathname, search }: { pathname: string; search: string }): string {
  const params = new URLSearchParams(search);
  if (pathname !== '/bill' || params.get('payment') !== 'return') return '/closed';
  // Tombol kembali di halaman Midtrans yang dibatalkan tidak membawa status, hanya penanda dari alamat kita.
  const status = params.get('transaction_status') || (params.get('result') === 'failed' ? 'failure' : '');
  const result: PaymentReturn = PAID.includes(status) ? 'paid' : FAILED.includes(status) ? 'failed' : 'pending';
  return `/closed?payment=${result}`;
}

export function paymentReturn(search: string): PaymentReturn | null {
  const value = new URLSearchParams(search).get('payment');
  return value === 'paid' || value === 'pending' || value === 'failed' ? value : null;
}
