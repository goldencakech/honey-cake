import { useLocation } from 'react-router-dom';
import { CircleX, Clock, Coffee, QrCode, Store, TimerOff } from 'lucide-react';
import { LogoMark } from '@honeycake/shared/ui';
import { paymentReturn } from '../lib/paymentReturn';
import { useSessionStore } from '../stores/session';

const copy = {
  closed: {
    icon: Coffee,
    title: 'Terima kasih!',
    body: 'Pembayaran sudah dikonfirmasi. Sampai jumpa lagi di HoneyCake.',
  },
  expired: {
    icon: TimerOff,
    title: 'Sesi pesanan berakhir',
    body: 'Untuk makan di tempat, minta pelayan membuat QR meja baru.',
  },
  invalid: {
    icon: QrCode,
    title: 'Pesan di HoneyCake',
    body: 'Untuk makan di tempat, pindai QR meja dari pelayan.',
  },
  // Kembali dari Midtrans setelah membayar lewat QR/link kasir.
  paid: {
    icon: Coffee,
    title: 'Terima kasih!',
    body: 'Pembayaran berhasil. Untuk pesanan bungkus, ambil di kasir saat sudah siap.',
  },
  pending: {
    icon: Clock,
    title: 'Pembayaran sedang diproses',
    body: 'Midtrans belum mengonfirmasi pembayaran Anda. Tanyakan statusnya ke kasir.',
  },
  failed: {
    icon: CircleX,
    title: 'Pembayaran belum berhasil',
    body: 'Silakan coba lagi atau bayar tunai di kasir.',
  },
};

/**
 * Halaman akhir/awal tanpa sesi. QR hanya untuk makan di tempat;
 * pesanan bungkus dilayani langsung di kasir.
 */
export function ClosedPage() {
  const endReason = useSessionStore((s) => s.endReason);
  const payment = paymentReturn(useLocation().search);
  // Sesi meja yang ditutup karena lunas memakai layar 'closed' supaya kode ambilnya tetap tampil.
  const reason = payment && !(payment === 'paid' && endReason === 'closed') ? payment : (endReason ?? 'invalid');
  const pickupCode = useSessionStore((s) => s.lastPickupCode);
  const { icon: Icon, title, body } = copy[reason];

  return (
    <div className="flex min-h-dvh flex-col items-center justify-center bg-cream px-8 text-center">
      <div className="relative mb-8">
        <div className="absolute inset-0 -m-6 rounded-full bg-beige/60" />
        <div className="relative flex size-20 items-center justify-center rounded-3xl bg-paper text-wood shadow-lift">
          <Icon className="size-9" strokeWidth={1.5} />
        </div>
      </div>
      <h1 className="text-3xl font-semibold">{title}</h1>
      <p className="mt-3 max-w-xs text-sm leading-relaxed text-ink-soft">{body}</p>
      {reason === 'closed' && pickupCode && (
        <p className="mt-4 rounded-xl bg-paper px-4 py-3 text-sm text-wood-dark">
          Kode ambil <strong>{pickupCode}</strong>. Tunjukkan ke staf saat mengambil pesanan.
        </p>
      )}
      {!payment && (
        <p className="mt-6 flex max-w-xs items-center gap-2 rounded-xl bg-paper px-4 py-3 text-left text-sm text-wood-dark">
          <Store className="size-5 shrink-0" />
          Ingin dibawa pulang? Pesan bungkus langsung di kasir.
        </p>
      )}
      <div className="mt-12 flex items-center gap-2 text-ink-faint">
        <LogoMark className="size-6" />
        <span className="font-display text-sm">HoneyCake Café</span>
      </div>
    </div>
  );
}
