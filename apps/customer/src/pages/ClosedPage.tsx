import { Coffee, QrCode, TimerOff } from 'lucide-react';
import { LogoMark } from '@honeycake/shared/ui';
import { useSessionStore } from '../stores/session';

const copy = {
  closed: {
    icon: Coffee,
    title: 'Terima kasih!',
    body: 'Pembayaran sudah dikonfirmasi dan sesi meja telah ditutup. Sampai jumpa lagi di HoneyCake.',
  },
  expired: {
    icon: TimerOff,
    title: 'Sesi meja berakhir',
    body: 'Sesi meja ini sudah ditutup atau kedaluwarsa. Minta pelayan untuk membuat QR baru bila ingin memesan lagi.',
  },
  invalid: {
    icon: QrCode,
    title: 'Pindai QR di meja',
    body: 'Untuk memesan, pindai QR Code yang diberikan pelayan di meja Anda.',
  },
};

export function ClosedPage() {
  const reason = useSessionStore((s) => s.endReason) ?? 'invalid';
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
      <div className="mt-12 flex items-center gap-2 text-ink-faint">
        <LogoMark className="size-6" />
        <span className="font-display text-sm">HoneyCake Café</span>
      </div>
    </div>
  );
}
