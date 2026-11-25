import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Banknote, Clock, ExternalLink, Landmark, ReceiptText, Smartphone } from 'lucide-react';
import {
  PAYMENT_METHOD_LABEL,
  errorMessage,
  formatRupiah,
  type CustomerSession,
  type PaymentMethod,
} from '@honeycake/shared';
import { Button, EmptyState, Modal, PageLoader, cn, toast } from '@honeycake/shared/ui';
import { PageTitle } from '../components/PageTitle';
import { StickyFooter } from '../components/StickyFooter';
import { api } from '../lib/api';
import { useMyOrders } from '../lib/hooks';
import { useSessionStore } from '../stores/session';

const methods: { value: PaymentMethod; icon: typeof Landmark; description: string }[] = [
  { value: 'E_WALLET', icon: Smartphone, description: 'GoPay, OVO, DANA, ShopeePay via QRIS' },
  { value: 'M_BANKING', icon: Landmark, description: 'Transfer ke rekening kafe' },
  { value: 'CASH', icon: Banknote, description: 'Bayar tunai/kartu di kasir' },
];

export function BillPage() {
  const queryClient = useQueryClient();
  const session = useSessionStore((s) => s.session);
  const setSession = useSessionStore((s) => s.setSession);
  const { data, isLoading } = useMyOrders();
  const [method, setMethod] = useState<PaymentMethod>('E_WALLET');
  const [confirming, setConfirming] = useState(false);

  const request = useMutation({
    mutationFn: () => api.post<CustomerSession>('/sessions/current/bill-request', { paymentMethod: method }),
    onSuccess: (updated) => {
      setSession(updated);
      setConfirming(false);
      queryClient.invalidateQueries({ queryKey: ['orders', 'mine'] });
      if (updated.paymentMethod === 'CASH') {
        toast.success('Tagihan diminta. Silakan lanjutkan pembayaran di kasir.');
      } else {
        startPayment.mutate();
      }
    },
    onError: (error) => {
      setConfirming(false);
      toast.error(errorMessage(error));
    },
  });

  const startPayment = useMutation({
    mutationFn: () => api.post<{ status: string; redirectUrl: string }>('/sessions/current/payment', {}),
    onSuccess: (payment) => {
      if (payment.redirectUrl) window.location.assign(payment.redirectUrl);
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  if (isLoading || !session) return <PageLoader />;

  const orders = (data?.orders ?? []).filter((o) => o.orderStatus !== 'CANCELLED');
  const lines = aggregate(orders.flatMap((o) => o.orderItems));
  const total = data?.total ?? 0;

  if (orders.length === 0) {
    return (
      <>
        <PageTitle title="Tagihan" />
        <EmptyState
          icon={<ReceiptText className="size-6" />}
          title="Belum ada tagihan"
          description="Tagihan muncul setelah Anda mengirim pesanan."
          action={
            <Link to="/menu">
              <Button>Lihat menu</Button>
            </Link>
          }
        />
      </>
    );
  }

  const requested = session.status === 'BILL_REQUESTED';

  return (
    <div className="pb-28">
      <PageTitle title="Tagihan" subtitle={`Meja ${session.tableNumber}`} />

      {/* Struk */}
      <section className="mx-5 rounded-2xl border border-sand/60 bg-paper shadow-soft">
        <ul className="space-y-2.5 px-5 py-5">
          {lines.map((line) => (
            <li key={line.key} className="flex justify-between gap-3 text-sm">
              <span className="min-w-0 text-ink">
                <span className="font-semibold text-wood">{line.quantity}×</span> {line.name}
                {line.variants && <span className="block text-xs text-ink-faint">{line.variants}</span>}
              </span>
              <span className="shrink-0 text-ink-soft">{formatRupiah(line.total)}</span>
            </li>
          ))}
        </ul>
        <div className="relative flex items-center justify-between border-t border-dashed border-sand px-5 py-4">
          <span className="absolute -left-2.5 -top-2.5 size-5 rounded-full bg-cream" />
          <span className="absolute -right-2.5 -top-2.5 size-5 rounded-full bg-cream" />
          <span className="text-sm font-medium text-wood-dark">Total</span>
          <span className="font-display text-2xl font-semibold text-wood-deep">{formatRupiah(total)}</span>
        </div>
      </section>

      {requested ? (
        <PaymentInstructions session={session} total={total} startPayment={() => startPayment.mutate()} loading={startPayment.isPending} />
      ) : (
        <section className="px-5 pt-6">
          <h2 className="mb-3 text-lg font-semibold">Metode pembayaran</h2>
          <div className="space-y-2.5" role="radiogroup">
            {methods.map(({ value, icon: Icon, description }) => (
              <button
                key={value}
                type="button"
                role="radio"
                aria-checked={method === value}
                onClick={() => setMethod(value)}
                className={cn(
                  'flex w-full cursor-pointer items-center gap-4 rounded-2xl border px-4 py-3.5 text-left transition-colors',
                  method === value ? 'border-olive bg-olive-soft/60' : 'border-sand bg-paper hover:border-wood-light/40',
                )}
              >
                <span
                  className={cn(
                    'flex size-11 items-center justify-center rounded-xl',
                    method === value ? 'bg-olive text-cream' : 'bg-beige text-wood',
                  )}
                >
                  <Icon className="size-5" />
                </span>
                <span className="flex-1">
                  <span className="block text-sm font-semibold text-wood-deep">{PAYMENT_METHOD_LABEL[value]}</span>
                  <span className="block text-xs text-ink-soft">{description}</span>
                </span>
                <span
                  className={cn(
                    'size-5 rounded-full border-2',
                    method === value ? 'border-olive bg-olive shadow-[inset_0_0_0_3px_var(--color-olive-soft)]' : 'border-sand',
                  )}
                />
              </button>
            ))}
          </div>
          <p className="mt-4 text-xs leading-relaxed text-ink-faint">
            Setelah meminta tagihan, pemesanan akan dikunci. Hubungi pelayan bila ingin menambah pesanan.
          </p>
        </section>
      )}

      {!requested && (
        <StickyFooter>
          <Button size="lg" block onClick={() => setConfirming(true)}>
            Minta Tagihan · {formatRupiah(total)}
          </Button>
        </StickyFooter>
      )}

      <Modal
        open={confirming}
        onClose={() => setConfirming(false)}
        title="Minta tagihan sekarang?"
        description={`Pembayaran via ${PAYMENT_METHOD_LABEL[method]}. Pesanan baru tidak bisa ditambahkan setelah ini.`}
        size="sm"
        footer={
          <>
            <Button variant="secondary" onClick={() => setConfirming(false)}>
              Batal
            </Button>
            <Button loading={request.isPending} onClick={() => request.mutate()}>
              Ya, minta tagihan
            </Button>
          </>
        }
      >
        <div className="flex items-center justify-between rounded-xl bg-cream-deep px-4 py-3">
          <span className="text-sm text-ink-soft">Total</span>
          <span className="font-display text-xl font-semibold text-wood-deep">{formatRupiah(total)}</span>
        </div>
      </Modal>
    </div>
  );
}

function PaymentInstructions({
  session,
  total,
  startPayment,
  loading,
}: {
  session: CustomerSession;
  total: number;
  startPayment: () => void;
  loading: boolean;
}) {
  const info = session.paymentInfo;
  const isOnline = session.paymentMethod === 'E_WALLET' || session.paymentMethod === 'M_BANKING';

  return (
    <section className="space-y-4 px-5 pt-6">
      <div className="flex items-center gap-3 rounded-2xl bg-honey-soft px-4 py-3.5">
        <Clock className="size-5 shrink-0 text-wood" />
        <p className="text-sm text-wood-dark">
          {isOnline
            ? 'Status pembayaran diperbarui otomatis setelah Midtrans mengonfirmasi transaksi.'
            : 'Menunggu pembayaran di kasir. Halaman ini akan berubah otomatis setelah pembayaran dikonfirmasi.'}
        </p>
      </div>

      <div className="rounded-2xl border border-sand/60 bg-paper p-5 shadow-soft">
        <p className="text-xs uppercase tracking-[0.14em] text-ink-faint">Metode</p>
        <p className="mt-1 font-display text-lg font-semibold text-wood-deep">
          {session.paymentMethod && PAYMENT_METHOD_LABEL[session.paymentMethod]}
        </p>

        {session.paymentMethod === 'E_WALLET' && (
          <div className="mt-4 rounded-xl bg-cream px-4 py-4 text-sm text-ink-soft">
            Lanjutkan pembayaran melalui halaman checkout Midtrans.
          </div>
        )}

        {session.paymentMethod === 'M_BANKING' && info && (
          <dl className="mt-4 space-y-2 rounded-xl bg-cream px-4 py-4 text-sm">
            <Row label="Bank" value={info.bank} />
            <Row label="No. rekening" value={info.accountNumber} mono />
            <Row label="Atas nama" value={info.accountHolder} />
          </dl>
        )}

        {session.paymentMethod === 'M_BANKING' && !info && (
          <div className="mt-4 rounded-xl bg-cream px-4 py-4 text-sm text-ink-soft">
            Pilih rekening atau metode pembayaran yang tersedia di checkout Midtrans.
          </div>
        )}

        {session.paymentMethod === 'CASH' && info && <p className="mt-3 text-sm text-ink-soft">{info.note}</p>}

        <div className="mt-4 flex items-center justify-between border-t border-beige pt-4">
          <span className="text-sm text-ink-soft">Jumlah dibayar</span>
          <span className="font-display text-xl font-semibold text-wood-deep">{formatRupiah(total)}</span>
        </div>
      </div>
      {isOnline ? (
        <Button block loading={loading} onClick={startPayment}>
          <ExternalLink className="size-4" />
          Lanjutkan pembayaran
        </Button>
      ) : (
        <p className="text-center text-xs text-ink-faint">Tunjukkan bukti pembayaran ke kasir bila diminta.</p>
      )}
    </section>
  );
}

function Row({ label, value, mono }: { label: string; value?: string; mono?: boolean }) {
  return (
    <div className="flex justify-between gap-4">
      <dt className="text-ink-soft">{label}</dt>
      <dd className={cn('font-semibold text-wood-deep', mono && 'tracking-wider tabular-nums')}>{value}</dd>
    </div>
  );
}

function aggregate(items: { name: string; quantity: number; lineTotal: number; selectedVariants: { label: string }[] }[]) {
  const map = new Map<string, { key: string; name: string; variants: string; quantity: number; total: number }>();
  for (const item of items) {
    const variants = item.selectedVariants.map((v) => v.label).join(' · ');
    const key = `${item.name}|${variants}`;
    const line = map.get(key) ?? { key, name: item.name, variants, quantity: 0, total: 0 };
    line.quantity += item.quantity;
    line.total += item.lineTotal;
    map.set(key, line);
  }
  return [...map.values()];
}
