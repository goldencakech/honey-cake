import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  AlertTriangle,
  Banknote,
  Bike,
  CheckCircle2,
  CreditCard,
  ExternalLink,
  Package,
  PackageCheck,
  Plus,
  ReceiptText,
  RotateCcw,
  XCircle,
} from 'lucide-react';
import {
  CASHIER_PAYMENT_OPTIONS,
  CASHIER_PAYMENT_OPTION_LABEL,
  PLATFORM_LABEL,
  POLL_INTERVAL,
  SHIFT_PERIOD_LABEL,
  billMethodLabel,
  errorMessage,
  formatRupiah,
  formatTime,
  handoverLabel,
  isOnlineMethod,
  isPickup,
  serviceLabel,
  timeAgo,
  type CashierOrderResult,
  type CashierPaymentOption,
  type CashierShift,
  type OnlinePaymentStatus,
  type Order,
  type SessionWithBill,
} from '@honeycake/shared';
import { Button, Card, EmptyState, OrderStatusBadge, PageLoader, cn, toast } from '@honeycake/shared/ui';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { NewOrderDialog } from '../components/NewOrderDialog';
import { OnlinePaymentPanel } from '../components/OnlinePaymentPanel';
import { OrderItems } from '../components/OrderItems';
import { PageHeader } from '../components/PageHeader';
import { api } from '../lib/api';
import { useNow } from '../lib/useNow';
import { useAuthStore } from '../stores/auth';

const METHOD_ICON: Record<CashierPaymentOption, typeof Banknote> = {
  ONLINE: CreditCard,
  CASH: Banknote,
};

/** Ada transaksi Midtrans yang belum final: tunai & pembatalan pesanan ditahan agar tidak dibayar dua kali. */
const isOnlinePending = (bill: SessionWithBill) =>
  bill.onlinePayment?.status === 'PENDING' || bill.onlinePayment?.status === 'CREATING';

type PaymentConfirmation = { bill: SessionWithBill; shift: CashierShift };

/** Teks dialog konfirmasi tunai: selalu masuk ke shift aktif milik kasir (tidak ada pilihan shift). */
function paymentNote({ bill, shift }: PaymentConfirmation): string {
  const where = `Shift ${SHIFT_PERIOD_LABEL[shift.period]} · dibuka ${shift.openedByName} ${formatTime(shift.openedAt)}`;
  return `${formatRupiah(bill.total)} via ${CASHIER_PAYMENT_OPTION_LABEL.CASH}. Pembayaran tunai masuk ke ${where}.`;
}

export function CashierPage() {
  const now = useNow();
  const userId = useAuthStore((state) => state.user?.id);
  const queryClient = useQueryClient();
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [method, setMethod] = useState<CashierPaymentOption>('CASH');
  const [payment, setPayment] = useState<PaymentConfirmation | null>(null);
  const [reopening, setReopening] = useState<SessionWithBill | null>(null);
  const [cancelling, setCancelling] = useState<SessionWithBill | null>(null);
  const [handingOver, setHandingOver] = useState<Order | null>(null);
  const [creating, setCreating] = useState(false);
  const [cancellingOnline, setCancellingOnline] = useState<SessionWithBill | null>(null);
  /** Tagihan yang pembayaran Midtrans-nya sedang dipantau; tetap dipantau walau sudah hilang dari daftar. */
  const [watched, setWatched] = useState<SessionWithBill | null>(null);
  const [paid, setPaid] = useState<SessionWithBill | null>(null);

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
  // Bungkus/online yang sudah siap (lunas maupun belum) menunggu diambil pelanggan / driver.
  const ready = useQuery({
    queryKey: ['orders', 'handover'],
    queryFn: () => api.page<Order>('/orders', { status: 'READY', limit: 50 }),
    refetchInterval: POLL_INTERVAL,
  });
  const readyPickups = (ready.data?.items ?? []).filter(isPickup);

  const list = useMemo(
    () =>
      [...(bills.data?.items ?? [])].sort(
        (a, b) => new Date(a.billRequestedAt ?? 0).getTime() - new Date(b.billRequestedAt ?? 0).getTime(),
      ),
    [bills.data],
  );
  const unpaidSessionIds = useMemo(() => new Set(list.map((s) => s.id)), [list]);
  const isOrderPaid = (order: Order) => order.channel === 'ONLINE' || !unpaidSessionIds.has(order.sessionId);
  const selected = list.find((s) => s.id === selectedId) ?? list[0] ?? null;

  const selectedPending = !!selected && isOnlinePending(selected);
  // Sesi QR yang memilih online sendiri: hanya Midtrans yang bisa melunasi.
  const customerOnline = !!selected && selected.source !== 'CASHIER' && isOnlineMethod(selected.paymentMethod);

  useEffect(() => {
    setMethod(isOnlineMethod(selected?.paymentMethod) ? 'ONLINE' : 'CASH');
  }, [selected?.id, selected?.paymentMethod]);

  const attemptId = selectedPending ? selected.onlinePayment?.providerOrderId : null;
  useEffect(() => {
    if (attemptId) setWatched(selected);
    // Dipantau per percobaan: percobaan yang sudah final tidak dipantau ulang dari data daftar yang basi.
  }, [attemptId]);

  // Webhook bisa terlambat atau tidak sampai, jadi status juga ditanyakan langsung ke Midtrans.
  // Tetap berjalan di latar belakang karena checkout dibuka di tab lain.
  const status = useQuery({
    queryKey: ['payment-status', watched?.id, watched?.onlinePayment?.providerOrderId],
    queryFn: () => api.post<OnlinePaymentStatus>(`/sessions/${watched!.id}/payment/refresh`, {}),
    enabled: !!watched,
    refetchInterval: POLL_INTERVAL,
    refetchIntervalInBackground: true,
    staleTime: 0,
    gcTime: 0,
    retry: false,
  });

  const onlineSettled = (bill: SessionWithBill) => {
    toast.success(`Pembayaran online lunas · ${serviceLabel(bill)}.`);
    setPaid(bill);
    setWatched(null);
    setCancellingOnline(null);
    setSelectedId((current) => (current === bill.id ? null : current));
    for (const key of ['sessions', 'orders', 'dashboard', 'shifts']) queryClient.invalidateQueries({ queryKey: [key] });
  };

  const done = (message: string) => {
    toast.success(message);
    setPayment(null);
    setReopening(null);
    setCancelling(null);
    setSelectedId(null);
    queryClient.invalidateQueries({ queryKey: ['sessions'] });
    queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    queryClient.invalidateQueries({ queryKey: ['shifts'] });
  };

  const close = useMutation({
    mutationFn: ({ bill, shift }: PaymentConfirmation) =>
      api.post(`/sessions/${bill.id}/close`, { paymentMethod: 'CASH', shiftId: shift.id, expectedTotal: bill.total }),
    onSuccess: (_, { bill }) => done(`Pembayaran dikonfirmasi · ${serviceLabel(bill)}.`),
    onError: (e) => {
      toast.error(errorMessage(e));
      setPayment(null);
      queryClient.invalidateQueries({ queryKey: ['sessions'] });
      queryClient.invalidateQueries({ queryKey: ['shifts', 'current'] });
    },
  });
  const startOnline = useMutation({
    mutationFn: ({ bill }: { bill: SessionWithBill; tab: Window | null }) =>
      api.post<{ status: string; redirectUrl: string | null }>(`/sessions/${bill.id}/payment`, {}),
    onSuccess: ({ status, redirectUrl }, { bill, tab }) => {
      if (status === 'PAID') {
        tab?.close();
        onlineSettled(bill);
        return;
      }
      if (tab && redirectUrl) {
        tab.location.href = redirectUrl;
        toast.success(`Checkout Midtrans ${serviceLabel(bill)} dibuka di tab baru.`);
      } else {
        tab?.close();
        toast.success(`Link pembayaran ${serviceLabel(bill)} siap.`);
      }
      return queryClient.invalidateQueries({ queryKey: ['sessions'] });
    },
    onError: (e, { tab }) => {
      tab?.close();
      toast.error(errorMessage(e));
      queryClient.invalidateQueries({ queryKey: ['sessions'] });
      queryClient.invalidateQueries({ queryKey: ['shifts', 'current'] });
    },
  });
  const payOnline = (bill: SessionWithBill) => {
    // Tab dibuka langsung saat klik; bila menunggu jawaban API, browser memblokirnya sebagai pop-up.
    const tab = window.open('', '_blank');
    if (tab) tab.opener = null;
    setPaid(null);
    setSelectedId(bill.id);
    startOnline.mutate({ bill, tab });
  };
  const cancelOnline = useMutation({
    mutationFn: (bill: SessionWithBill) => api.post<OnlinePaymentStatus>(`/sessions/${bill.id}/payment/cancel`, {}),
    onSuccess: ({ status }, bill) => {
      if (status === 'PAID') {
        onlineSettled(bill);
        return;
      }
      setWatched(null);
      setCancellingOnline(null);
      setSelectedId(bill.id);
      toast.success(`Pembayaran online dibatalkan · ${serviceLabel(bill)}.`);
      queryClient.invalidateQueries({ queryKey: ['sessions'] });
    },
    onError: (e) => {
      setCancellingOnline(null);
      toast.error(errorMessage(e));
      queryClient.invalidateQueries({ queryKey: ['sessions'] });
    },
  });
  useEffect(() => {
    if (!watched || !status.data) return;
    if (status.data.status === 'PAID') {
      onlineSettled(watched);
    } else if (!cancelOnline.isPending && (status.data.status === 'FAILED' || status.data.status === 'NONE')) {
      toast.error(`Pembayaran online ${serviceLabel(watched)} gagal atau kedaluwarsa. Silakan coba lagi.`);
      setWatched(null);
      setCancellingOnline(null);
      queryClient.invalidateQueries({ queryKey: ['sessions'] });
    }
  }, [status.data, watched, cancelOnline.isPending]);
  const checkOnline = async () => {
    const { data } = await status.refetch();
    if (data?.status === 'PENDING') toast.success('Belum ada pembayaran masuk. Status terus dipantau.');
  };
  const reopen = useMutation({
    mutationFn: (bill: SessionWithBill) => api.post(`/sessions/${bill.id}/reopen`),
    onSuccess: (_, bill) => done(`Sesi dibuka kembali · ${serviceLabel(bill)}.`),
    onError: (e) => toast.error(errorMessage(e)),
  });
  const cancel = useMutation({
    mutationFn: (bill: SessionWithBill) => api.post(`/cashier/orders/${bill.id}/cancel`),
    onSuccess: (_, bill) => {
      done(`Pesanan dibatalkan · ${serviceLabel(bill)}.`);
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  // Serah terima bungkus mewajibkan sudah lunas dan mengirim pickupCode untuk verifikasi.
  const handover = useMutation({
    mutationFn: (order: Order) =>
      api.patch(
        `/orders/${order.id}/handover`,
        order.channel === 'TAKEAWAY' && order.pickupCode ? { pickupCode: order.pickupCode } : {},
      ),
    onSuccess: (_, order) => {
      setHandingOver(null);
      toast.success(`${serviceLabel(order)} · ${handoverLabel(order)}`);
      queryClient.invalidateQueries({ queryKey: ['orders'] });
      queryClient.invalidateQueries({ queryKey: ['sessions'] });
    },
    onError: (e) => {
      setHandingOver(null);
      toast.error(errorMessage(e));
    },
  });
  const handoverButton = (order: Order, paid = isOrderPaid(order)) => (
    <Button
      size="sm"
      variant="secondary"
      disabled={!paid}
      title={paid ? undefined : 'Konfirmasi pembayaran terlebih dahulu sebelum serah terima'}
      icon={<PackageCheck className="size-4" />}
      loading={handover.isPending && handover.variables?.id === order.id}
      onClick={() => setHandingOver(order)}
    >
      {handoverLabel(order)}
    </Button>
  );

  const created = ({ session, payment }: CashierOrderResult) => {
    setCreating(false);
    queryClient.invalidateQueries({ queryKey: ['sessions'] });
    queryClient.invalidateQueries({ queryKey: ['orders'] });
    queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    if (payment) {
      queryClient.invalidateQueries({ queryKey: ['shifts'] });
      toast.success(`Pesanan ${serviceLabel(session)} masuk dapur dan tercatat lunas via platform.`);
    } else {
      setSelectedId(session.id);
      toast.success(`Pesanan bungkus masuk dapur · kode ambil ${session.pickupCode}. Lanjutkan pembayaran.`);
    }
  };

  if (bills.isLoading) return <PageLoader />;

  return (
    <>
      <PageHeader
        title="Kasir"
        description="Verifikasi pembayaran makan di tempat dan bungkus, serta catat pesanan GoFood, GrabFood, dan ShopeeFood."
        actions={
          <Button icon={<Plus className="size-4" />} onClick={() => setCreating(true)}>
            Pesanan Baru
          </Button>
        }
      />
      {!ownsShift && !shift.isLoading && (
        <Card className="mb-5 p-4 text-sm">
          {shift.isError ? errorMessage(shift.error) : activeShift ?
            `Shift aktif dimiliki ${activeShift.openedByName}. Lakukan serah terima sebelum menerima pembayaran.` :
            'Buka shift sebelum mengonfirmasi pembayaran.'}{' '}
          <Link className="font-semibold text-wood underline" to="/shifts">Buka Shift Kasir</Link>
        </Card>
      )}

      {paid && (
        <Card role="status" className="mb-5 flex flex-wrap items-center justify-between gap-3 p-4">
          <p className="flex items-center gap-2 text-sm font-semibold text-olive-dark">
            <CheckCircle2 className="size-5 text-olive" />
            Lunas via Pembayaran Online · {serviceLabel(paid)} · {formatRupiah(paid.total)}
          </p>
          <Button size="sm" variant="secondary" onClick={() => setPaid(null)}>Tutup</Button>
        </Card>
      )}

      {readyPickups.length > 0 && (
        <Card className="mb-5 p-4">
          <p className="mb-3 flex items-center gap-2 text-sm font-semibold text-wood-dark">
            <PackageCheck className="size-4 text-olive" />
            Siap diserahkan · {readyPickups.length} pesanan bungkus/online
          </p>
          <ul className="divide-y divide-beige">
            {readyPickups.map((order) => {
              const paid = isOrderPaid(order);
              return (
                <li key={order.id} className="flex flex-wrap items-center justify-between gap-3 py-2">
                  <span className="flex min-w-0 flex-wrap items-center gap-2 text-sm">
                    <span className="font-medium text-wood-deep">{serviceLabel(order)}</span>
                    <span
                      className={cn(
                        'rounded-full px-2 py-0.5 text-[11px] font-medium',
                        paid ? 'bg-olive-soft text-olive-dark' : 'bg-terracotta-soft text-terracotta',
                      )}
                    >
                      {paid ? 'Lunas' : 'Belum bayar'}
                    </span>
                    <span className="text-ink-faint">· siap {timeAgo(order.updatedAt ?? order.createdAt, now)}</span>
                  </span>
                  {handoverButton(order, paid)}
                </li>
              );
            })}
          </ul>
        </Card>
      )}

      {list.length === 0 ? (
        <Card>
          <EmptyState
            icon={<ReceiptText className="size-6" />}
            title="Belum ada permintaan tagihan"
            description="Sesi yang menekan Request Bill dan pesanan bungkus dari kasir akan muncul di sini secara otomatis."
          />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-[340px_1fr]">
          <div className="space-y-3">
            {list.map((s) => {
              const Icon = s.paymentMethod ? METHOD_ICON[isOnlineMethod(s.paymentMethod) ? 'ONLINE' : 'CASH'] : ReceiptText;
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
                    {s.channel === 'TAKEAWAY' ? <Package className="size-5" /> : s.channel === 'ONLINE' ? <Bike className="size-5" /> : s.tableNumber}
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="text-xs font-medium text-ink-soft">{serviceLabel(s)}</p>
                    <p className="font-semibold text-wood-deep">{formatRupiah(s.total)}</p>
                    <p className="flex items-center gap-1.5 text-xs text-ink-soft">
                      <Icon className="size-3.5" />
                      {s.paymentMethod ? `${billMethodLabel(s.paymentMethod)}${isOnlinePending(s) ? ' · menunggu' : ''}` : s.source === 'CASHIER' ? 'Pesanan kasir · pilih metode' : null}
                    </p>
                  </div>
                  <div className="text-right">
                    <p className="text-xs text-ink-faint">{s.billRequestedAt && timeAgo(s.billRequestedAt, now)}</p>
                    {s.undeliveredCount > 0 && (
                      <span className="mt-1 inline-block rounded-full bg-terracotta-soft px-2 py-0.5 text-[11px] text-terracotta">
                        {s.undeliveredCount} {isPickup(s) ? 'belum diserahkan' : 'belum diantar'}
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
                    {selected.source === 'CASHIER' ? 'Dibuat kasir' : 'Tagihan diminta'} {formatTime(selected.billRequestedAt)} · {selected.orders.length} pesanan
                    {selected.platform && ` · ${PLATFORM_LABEL[selected.platform]}`}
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
                        <span className="flex items-center gap-2">
                          {isPickup(order) && order.orderStatus === 'READY' && handoverButton(order)}
                          <OrderStatusBadge status={order.orderStatus} />
                        </span>
                      </div>
                      <OrderItems items={order.orderItems} showPrice />
                    </div>
                  ))}
                </div>

                <div className="space-y-4">
                  {selectedPending ? (
                    <OnlinePaymentPanel
                      key={selected.id}
                      session={selected}
                      checkError={status.error && watched?.id === selected.id ? errorMessage(status.error) : null}
                      starting={startOnline.isPending}
                      onCheck={checkOnline}
                      onStart={() => payOnline(selected)}
                      onCancel={() => setCancellingOnline(selected)}
                    />
                  ) : (
                    <>
                      <div>
                        <p className="mb-2 text-sm font-semibold text-wood-dark">Metode pembayaran</p>
                        <div className="space-y-2" role="radiogroup" aria-label="Metode pembayaran">
                          {CASHIER_PAYMENT_OPTIONS.map((m) => {
                            const Icon = METHOD_ICON[m];
                            return (
                              <button
                                key={m}
                                type="button"
                                role="radio"
                                aria-checked={method === m}
                                disabled={m === 'CASH' && customerOnline}
                                onClick={() => setMethod(m)}
                                className={cn(
                                  'flex h-12 w-full cursor-pointer items-center gap-3 rounded-xl border px-3 text-sm transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                                  method === m ? 'border-olive bg-olive-soft font-medium text-olive-dark' : 'border-sand text-ink-soft hover:bg-cream',
                                )}
                              >
                                <Icon className="size-4" />
                                {CASHIER_PAYMENT_OPTION_LABEL[m]}
                              </button>
                            );
                          })}
                        </div>
                        {customerOnline && (
                          <p className="mt-2 text-xs leading-relaxed text-ink-faint">
                            Pelanggan memilih pembayaran online. Buka kembali sesi bila ingin mengganti ke tunai.
                          </p>
                        )}
                      </div>
                      {method === 'ONLINE' ? (
                        <Button size="lg" variant="olive" block disabled={(!ownsShift && !customerOnline) || selected.total <= 0}
                          loading={startOnline.isPending} icon={<ExternalLink className="size-5" />} onClick={() => payOnline(selected)}>
                          Bayar via Midtrans
                        </Button>
                      ) : (
                        <Button size="lg" variant="olive" block disabled={!ownsShift || selected.total <= 0} icon={<CheckCircle2 className="size-5" />}
                          onClick={() => activeShift && setPayment({ bill: selected, shift: activeShift })}>
                          Konfirmasi & Tutup
                        </Button>
                      )}
                    </>
                  )}
                  {selected.source === 'CASHIER' ? (
                    <Button
                      variant="danger"
                      block
                      disabled={selectedPending}
                      title={selectedPending ? 'Batalkan pembayaran online terlebih dahulu' : undefined}
                      icon={<XCircle className="size-4" />}
                      onClick={() => setCancelling(selected)}
                    >
                      Batalkan pesanan
                    </Button>
                  ) : (
                    !selectedPending && (
                      <Button variant="secondary" block icon={<RotateCcw className="size-4" />} onClick={() => setReopening(selected)}>
                        Buka kembali sesi
                      </Button>
                    )
                  )}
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
        description={payment ? paymentNote(payment) : undefined}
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
      <ConfirmDialog
        open={!!cancellingOnline}
        onClose={() => setCancellingOnline(null)}
        title={cancellingOnline ? `Batalkan pembayaran online · ${serviceLabel(cancellingOnline)}?` : 'Batalkan pembayaran online?'}
        description="Link dan QR Midtrans dimatikan sehingga tidak bisa dibayar lagi. Tagihan tetap terbuka: pilih Cash atau mulai pembayaran online baru."
        confirmLabel="Ya, batalkan"
        tone="danger"
        loading={cancelOnline.isPending}
        onConfirm={() => cancellingOnline && cancelOnline.mutate(cancellingOnline)}
      />
      <ConfirmDialog
        open={!!cancelling}
        onClose={() => setCancelling(null)}
        title={cancelling ? `Batalkan pesanan · ${serviceLabel(cancelling)}?` : 'Batalkan pesanan?'}
        description="Semua pesanan yang belum diserahkan dibatalkan di dapur dan tidak ada pembayaran yang dicatat."
        confirmLabel="Batalkan pesanan"
        tone="danger"
        loading={cancel.isPending}
        onConfirm={() => cancelling && cancel.mutate(cancelling)}
      />
      <ConfirmDialog
        open={!!handingOver}
        onClose={() => setHandingOver(null)}
        title={handingOver ? (handingOver.channel === 'ONLINE' ? 'Serahkan ke driver?' : 'Konfirmasi serah terima bungkus?') : 'Serah terima'}
        description={
          handingOver
            ? handingOver.channel === 'ONLINE'
              ? `${serviceLabel(handingOver)} · Pastikan ID pesanan ${handingOver.externalOrderId ?? '-'} sesuai dengan driver.`
              : `${serviceLabel(handingOver)} · Pastikan kode ambil ${handingOver.pickupCode ?? '-'} cocok sebelum diserahkan.`
            : undefined
        }
        confirmLabel={handingOver ? handoverLabel(handingOver) : 'Konfirmasi'}
        tone="olive"
        loading={handover.isPending}
        onConfirm={() => handingOver && handover.mutate(handingOver)}
      />
      <NewOrderDialog
        open={creating}
        onClose={() => setCreating(false)}
        onCreated={created}
        shiftId={ownsShift && activeShift ? activeShift.id : null}
      />
    </>
  );
}
