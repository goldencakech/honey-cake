import { CASHIER_PAYMENT_OPTION_LABEL, PAYMENT_METHOD_LABEL, PLATFORM_LABEL } from './constants';
import type { Payment, PaymentMethod, ServiceLocation } from './types';

const rupiah = new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0,
});

export function formatRupiah(value: number): string {
  // Intl memakai spasi tak-putus antara "Rp" dan angka sehingga harga tidak terpotong baris.
  return rupiah.format(value);
}

/** E_WALLET/M_BANKING pada tagihan berjalan selalu berarti dibayar lewat Midtrans. */
export function isOnlineMethod(method: PaymentMethod | null | undefined): boolean {
  return method === 'E_WALLET' || method === 'M_BANKING';
}

/** Label metode pada tagihan yang belum lunas: "Pembayaran Online" atau "Cash". */
export function billMethodLabel(method: PaymentMethod): string {
  if (method === 'PLATFORM') return PAYMENT_METHOD_LABEL.PLATFORM;
  return CASHIER_PAYMENT_OPTION_LABEL[isOnlineMethod(method) ? 'ONLINE' : 'CASH'];
}

/** Label pembayaran tercatat. Catatan lama M_BANKING/E_WALLET tanpa gateway (konfirmasi manual) memakai label aslinya. */
export function paymentLabel(payment: Pick<Payment, 'method' | 'gateway'>): string {
  return payment.gateway === 'MIDTRANS' ? 'Pembayaran Online (Midtrans)' : PAYMENT_METHOD_LABEL[payment.method];
}

/** Label singkat channel: "Meja 5", "Bungkus", "GoFood", "GrabFood", "ShopeeFood". */
export function channelLabel(location: ServiceLocation): string {
  if (location.channel === 'ONLINE') return location.platform ? PLATFORM_LABEL[location.platform] : 'Online';
  if (location.channel === 'TAKEAWAY') return 'Bungkus';
  return `Meja ${location.tableNumber}`;
}

/** Label lengkap: "Meja 5", "Bungkus · AB12CD · Rina", "GoFood · GF-001". */
export function serviceLabel(location: ServiceLocation): string {
  const name = location.customerName ? ` · ${location.customerName}` : '';
  if (location.channel === 'ONLINE') return `${channelLabel(location)} · ${location.externalOrderId ?? '-'}${name}`;
  if (location.channel === 'TAKEAWAY') return `Bungkus · ${location.pickupCode}${name}`;
  return `Meja ${location.tableNumber}`;
}

/** Pesanan diambil di konter (bungkus / driver online), bukan diantar ke meja. */
export function isPickup(location: ServiceLocation): boolean {
  return location.channel === 'TAKEAWAY' || location.channel === 'ONLINE';
}

/** Label aksi serah terima pesanan pickup yang sudah READY. */
export function handoverLabel(location: ServiceLocation): string {
  return location.channel === 'ONLINE' ? 'Diserahkan ke driver' : 'Sudah diambil';
}

export function formatTime(iso: string | null | undefined): string {
  if (!iso) return '-';
  return new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
}

export function formatDate(iso: string | null | undefined, withTime = false): string {
  if (!iso) return '-';
  return new Date(iso).toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
  });
}

/** "baru saja", "5 mnt lalu", "2 jam lalu" */
export function timeAgo(iso: string, now: number = Date.now()): string {
  const diff = Math.max(0, Math.round((now - new Date(iso).getTime()) / 1000));
  if (diff < 45) return 'baru saja';
  const minutes = Math.round(diff / 60);
  if (minutes < 60) return `${minutes} mnt lalu`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours} jam lalu`;
  return `${Math.floor(hours / 24)} hari lalu`;
}

/** Sisa waktu "1j 20m" sampai iso; "habis" bila lewat. */
export function timeLeft(iso: string, now: number = Date.now()): string {
  const diff = Math.round((new Date(iso).getTime() - now) / 60000);
  if (diff <= 0) return 'habis';
  const h = Math.floor(diff / 60);
  const m = diff % 60;
  return h > 0 ? `${h}j ${m}m` : `${m}m`;
}

/** Tanggal lokal YYYY-MM-DD */
export function isoDate(date: Date = new Date()): string {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}
