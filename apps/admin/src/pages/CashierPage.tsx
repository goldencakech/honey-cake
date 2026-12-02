import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Banknote, CheckCircle2, Landmark, Package, ReceiptText, RotateCcw, Smartphone } from 'lucide-react';
import {
  PAYMENT_METHOD_LABEL,
  POLL_INTERVAL,
  errorMessage,
  formatRupiah,
  formatTime,
  serviceLabel,
  timeAgo,
  type CashierShift,
  type PaymentMethod,
  type SessionWithBill,
} from '@honeycake/shared';
import { Button, Card, EmptyState, OrderStatusBadge, PageLoader, cn, toast } from '@honeycake/shared/ui';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { OrderItems } from '../components/OrderItems';
import { PageHeader } from '../components/PageHeader';
import { api } from '../lib/api';
import { useNow } from '../lib/useNow';
import { useAuthStore } from '../stores/auth';

const METHOD_ICON: Record<PaymentMethod, typeof Landmark> = {
  M_BANKING: Landmark,
  E_WALLET: Smartphone,
  CASH: Banknote,
};

type PaymentConfirmation = { bill: SessionWithBill; method: PaymentMethod; shiftId: string };

export function CashierPage() {
  const now = useNow();
  const userId = useAuthStore((state) => state.user?.id);
  const queryClient = useQueryClient();
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [method, setMethod] = useState<PaymentMethod>('CASH');
  const [payment, setPayment] = useState<PaymentConfirmation | null>(null);
  const [reopening, setReopening] = useState<SessionWithBill | null>(null);

  const bills = useQuery({
    queryKey: ['sessions', 'bills'],
    queryFn: () => api.page<SessionWithBill>('/sessions', { status: 'BILL_REQUESTED', withOrders: 1, limit: 50 }),
    refetchInterval: POLL_INTERVAL,
  });
  const shift = useQuery({
    queryKey: ['shifts', 'current'],
    queryFn: () => api.get<CashierShift | null>('/shifts/current'),
    refetchInterval: POLL_INTERVAL,
  });
  const activeShift = shift.data;
  const ownsShift = !!activeShift && activeShift.openedBy === userId;

  const list = useMemo(
    () =>
      [...(bills.data?.items ?? [])].sort(
        (a, b) => new Date(a.billRequestedAt ?? 0).getTime() - new Date(b.billRequestedAt ?? 0).getTime(),
      ),
    [bills.data],
  );
  const selected = list.find((s) => s.id === selectedId) ?? list[0] ?? null;

  useEffect(() => {
    if (selected?.paymentMethod) setMethod(selected.paymentMethod);
  }, [selected?.id, selected?.paymentMethod]);

  const done = (message: string) => {
    toast.success(message);
    setPayment(null);
    setReopening(null);
    setSelectedId(null);
    queryClient.invalidateQueries({ queryKey: ['sessions'] });
    queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    queryClient.invalidateQueries({ queryKey: ['shifts'] });
  };

  const close = useMutation({
    mutationFn: ({ bill, method, shiftId }: PaymentConfirmation) =>
      api.post(`/sessions/${bill.id}/close`, { paymentMethod: method, shiftId, expectedTotal: bill.total }),
    onSuccess: (_, { bill }) => done(`Pembayaran dikonfirmasi · ${serviceLabel(bill)}.`),
    onError: (e) => {
      toast.error(errorMessage(e));
      setPayment(null);
      queryClient.invalidateQueries({ queryKey: ['sessions'] });
      queryClient.invalidateQueries({ queryKey: ['shifts', 'current'] });
    },
  });
  const reopen = useMutation({
    mutationFn: (bill: SessionWithBill) => api.post(`/sessions/${bill.id}/reopen`),
    onSuccess: (_, bill) => done(`Sesi dibuka kembali · ${serviceLabel(bill)}.`),
    onError: (e) => toast.error(errorMessage(e)),
  });

  if (bills.isLoading) return <PageLoader />;

  return (
    <>
      <PageHeader title="Kasir" description="Verifikasi pembayaran makan di tempat dan pesanan bungkus." />
      {!ownsShift && !shift.isLoading && (
        <Card className="mb-5 p-4 text-sm">
          {shift.isError ? errorMessage(shift.error) : activeShift ?
            `Shift aktif dimiliki ${activeShift.openedByName}. Lakukan serah terima sebelum menerima pembayaran.` :
            'Buka shift sebelum mengonfirmasi pembayaran.'}{' '}
          <Link className="font-semibold text-wood underline" to="/shifts">Buka Shift Kasir</Link>
        </Card>
      )}

      {list.length === 0 ? (
        <Card>
          <EmptyState
            icon={<ReceiptText className="size-6" />}
            title="Belum ada permintaan tagihan"
            description="Sesi yang menekan Request Bill akan muncul di sini secara otomatis."
          />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-[340px_1fr]">
          <div className="space-y-3">
            {list.map((s) => {
              const Icon = s.paymentMethod ? METHOD_ICON[s.paymentMethod] : ReceiptText;
              const active = selected?.id === s.id;
              return (
                <button
                  key={s.id}
                  onClick={() => setSelectedId(s.id)}
                  className={cn(
                    'flex w-full cursor-pointer items-center gap-4 rounded-2xl border p-4 text-left transition-all',
                    active ? 'border-wood bg-paper shadow-lift' : 'border-sand/70 bg-paper/70 hover:bg-paper',
                  )}
                >
                  <span
                    className={cn(
                      'flex size-12 items-center justify-center rounded-xl font-display text-xl font-semibold',
                      active ? 'bg-wood text-cream' : 'bg-beige text-wood-dark',
                    )}
                  >
                    {s.channel === 'TAKEAWAY' ? <Package className="size-5" /> : s.tableNumber}
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="text-xs font-medium text-ink-soft">{serviceLabel(s)}</p>
                    <p className="font-semibold text-wood-deep">{formatRupiah(s.total)}</p>
                    <p className="flex items-center gap-1.5 text-xs text-ink-soft">
                      <Icon className="size-3.5" />
                      {s.paymentMethod && PAYMENT_METHOD_LABEL[s.paymentMethod]}
                    </p>
                  </div>
                  <div className="text-right">
                    <p className="text-xs text-ink-faint">{s.billRequestedAt && timeAgo(s.billRequestedAt, now)}</p>
                    {s.undeliveredCount > 0 && (
                      <span className="mt-1 inline-block rounded-full bg-terracotta-soft px-2 py-0.5 text-[11px] text-terracotta">
                        {s.undeliveredCount} belum diantar
                      </span>
                    )}
                  </div>
                </button>
              );
            })}
          </div>

          {selected && (
            <Card className="overflow-hidden">
              <div className="flex flex-wrap items-center justify-between gap-3 border-b border-beige bg-cream/60 px-6 py-5">
                <div>
                  <h2 className="text-2xl font-semibold">{serviceLabel(selected)}</h2>
                  <p className="text-sm text-ink-soft">
                    Tagihan diminta {formatTime(selected.billRequestedAt)} · {selected.orders.length} pesanan
                  </p>
                </div>
                <div className="text-right">
                  <p className="text-xs uppercase tracking-[0.14em] text-ink-faint">Total</p>
                  <p className="font-display text-3xl font-semibold text-wood-deep">{formatRupiah(selected.total)}</p>
                </div>
              </div>

              {selected.undeliveredCount > 0 && (
                <div className="flex items-center gap-3 border-b border-terracotta/15 bg-terracotta-soft/70 px-6 py-3 text-sm text-terracotta">
                  <AlertTriangle className="size-4 shrink-0" />
                  {selected.undeliveredCount} pesanan belum diserahkan. Periksa pesanan sebelum menutup sesi.
                </div>
              )}

              <div className="grid gap-6 p-6 xl:grid-cols-[1fr_300px]">
                <div className="space-y-4">
                  {selected.orders.map((order, i) => (
                    <div key={order.id} className={cn('rounded-xl border border-beige p-4', order.orderStatus === 'CANCELLED' && 'opacity-60')}>
                      <div className="mb-3 flex items-center justify-between">
                        <span className="text-sm font-semibold text-wood-dark">
                          Pesanan #{selected.orders.length - i} · {formatTime(order.createdAt)}
                        </span>
                        <OrderStatusBadge status={order.orderStatus} />
                      </div>
                      <OrderItems items={order.orderItems} showPrice />
                    </div>
                  ))}
                </div>

                <div className="space-y-4">
                  <div>
                    <p className="mb-2 text-sm font-semibold text-wood-dark">Metode pembayaran</p>
                    <div className="space-y-2">
                      {(Object.keys(PAYMENT_METHOD_LABEL) as PaymentMethod[]).map((m) => {
                        const Icon = METHOD_ICON[m];
                        return (
                          <button
                            key={m}
                            onClick={() => setMethod(m)}
                            className={cn(
                              'flex h-12 w-full cursor-pointer items-center gap-3 rounded-xl border px-3 text-sm transition-colors',
                              method === m ? 'border-olive bg-olive-soft font-medium text-olive-dark' : 'border-sand text-ink-soft hover:bg-cream',
                            )}
                          >
                            <Icon className="size-4" />
                            {PAYMENT_METHOD_LABEL[m]}
                            {selected.paymentMethod === m && <span className="ml-auto text-[11px] text-ink-faint">dipilih pelanggan</span>}
                          </button>
                        );
                      })}
                    </div>
                  </div>
                  <Button size="lg" variant="olive" block disabled={!ownsShift} icon={<CheckCircle2 className="size-5" />}
                    onClick={() => activeShift && setPayment({ bill: selected, method, shiftId: activeShift.id })}>
                    Konfirmasi & Tutup
                  </Button>
                  <Button variant="secondary" block icon={<RotateCcw className="size-4" />} onClick={() => setReopening(selected)}>
                    Buka kembali sesi
                  </Button>
                  <p className="text-xs leading-relaxed text-ink-faint">
                    Untuk M-Banking/E-Wallet, pastikan dana sudah masuk ke rekening/QRIS kafe sebelum konfirmasi.
                  </p>
                </div>
              </div>
            </Card>
          )}
        </div>
      )}

      <ConfirmDialog
        open={!!payment}
        onClose={() => setPayment(null)}
        title={payment ? `Konfirmasi pembayaran · ${serviceLabel(payment.bill)}` : 'Konfirmasi pembayaran'}
        description={payment ? `${formatRupiah(payment.bill.total)} via ${PAYMENT_METHOD_LABEL[payment.method]}. Pembayaran masuk ke shift yang dipilih.` : undefined}
        confirmLabel="Konfirmasi & Tutup"
        tone="olive"
        loading={close.isPending}
        onConfirm={() => payment && close.mutate(payment)}
      />
      <ConfirmDialog
        open={!!reopening}
        onClose={() => setReopening(null)}
        title="Buka kembali sesi?"
        description="Pelanggan dapat memesan lagi. Gunakan bila pelanggan salah tekan atau ingin menambah pesanan."
        confirmLabel="Buka kembali"
        loading={reopen.isPending}
        onConfirm={() => reopening && reopen.mutate(reopening)}
      />
    </>
  );
}
