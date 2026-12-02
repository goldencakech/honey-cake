import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { Coffee, Package, QrCode, TimerOff } from 'lucide-react';
import { errorMessage, type CustomerSession } from '@honeycake/shared';
import { Button, LogoMark, toast } from '@honeycake/shared/ui';
import { api } from '../lib/api';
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
};

export function ClosedPage() {
  const reason = useSessionStore((s) => s.endReason) ?? 'invalid';
  const pickupCode = useSessionStore((s) => s.lastPickupCode);
  const setAuth = useSessionStore((s) => s.setAuth);
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const { icon: Icon, title, body } = copy[reason];
  const takeaway = useMutation({
    mutationFn: () => api.post<{ accessToken: string; session: CustomerSession }>('/sessions/takeaway'),
    onSuccess: (data) => {
      queryClient.clear();
      setAuth(data.accessToken, data.session);
      navigate('/menu', { replace: true });
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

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
      <Button className="mt-6" icon={<Package className="size-5" />} loading={takeaway.isPending} onClick={() => takeaway.mutate()}>
        {reason === 'closed' ? 'Pesan bungkus lagi' : 'Pesan bungkus'}
      </Button>
      <div className="mt-12 flex items-center gap-2 text-ink-faint">
        <LogoMark className="size-6" />
        <span className="font-display text-sm">HoneyCake Café</span>
      </div>
    </div>
  );
}
