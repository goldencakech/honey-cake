import { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { QRCodeSVG } from 'qrcode.react';
import {
  AlertTriangle,
  Banknote,
  Check,
  CheckCircle2,
  Clock,
  Copy,
  ExternalLink,
  Landmark,
  Link2,
  ReceiptText,
  RotateCcw,
  Smartphone,
} from 'lucide-react';
import {
  PAYMENT_METHOD_LABEL,
  POLL_INTERVAL,
  errorMessage,
  formatRupiah,
  formatTime,
  timeAgo,
  type PaymentMethod,
  type SessionWithBill,
} from '@honeycake/shared';
import { Button, Card, EmptyState, OrderStatusBadge, PageLoader, cn, toast } from '@honeycake/shared/ui';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { OrderItems } from '../components/OrderItems';
import { PageHeader } from '../components/PageHeader';
import { api } from '../lib/api';
import { useNow } from '../lib/useNow';

const METHOD_ICON: Record<PaymentMethod, typeof Landmark> = {
  M_BANKING: Landmark,
  E_WALLET: Smartphone,
  CASH: Banknote,
};

export function CashierPage() {
  const now = useNow();
  const queryClient = useQueryClient();
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [method, setMethod] = useState<PaymentMethod>('CASH');
  const [confirm, setConfirm] = useState<'close' | 'reopen' | null>(null);

  const bills = useQuery({
    queryKey: ['sessions', 'bills'],
    queryFn: () => api.page<SessionWithBill>('/sessions', { status: 'BILL_REQUESTED', withOrders: 1, limit: 50 }),
    refetchInterval: POLL_INTERVAL,
  });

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
    setConfirm(null);
    setSelectedId(null);
    queryClient.invalidateQueries({ queryKey: ['sessions'] });
    queryClient.invalidateQueries({ queryKey: ['dashboard'] });
  };

  const close = useMutation({
    mutationFn: () => api.post(`/sessions/${selected!.id}/close`, { paymentMethod: method }),
    onSuccess: () => done(`Pembayaran meja ${selected!.tableNumber} dikonfirmasi. Sesi ditutup.`),
    onError: (e) => toast.error(errorMessage(e)),
  });
  const reopen = useMutation({
    mutationFn: () => api.post(`/sessions/${selected!.id}/reopen`),
    onSuccess: () => done(`Sesi meja ${selected!.tableNumber} dibuka kembali.`),
    onError: (e) => toast.error(errorMessage(e)),
  });

  if (bills.isLoading) return <PageLoader />;

  return (
    <>
      <PageHeader title="Kasir" description="Verifikasi pembayaran dan tutup sesi meja." />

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
                    {s.tableNumber}
                  </span>
                  <div className="min-w-0 flex-1">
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
                  <h2 className="text-2xl font-semibold">Meja {selected.tableNumber}</h2>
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
                  {selected.undeliveredCount} pesanan belum diantar. Pastikan pesanan selesai atau dibatalkan sebelum menutup sesi.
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
                  {selected.paymentMethod === 'CASH' ? (
                    <>
                      <p className="text-sm text-ink-soft">Pelanggan akan membayar tunai langsung di kasir.</p>
                      <Button size="lg" variant="olive" block icon={<CheckCircle2 className="size-5" />} onClick={() => setConfirm('close')}>
                        Konfirmasi & Tutup
                      </Button>
                      <Button variant="secondary" block icon={<RotateCcw className="size-4" />} onClick={() => setConfirm('reopen')}>
                        Buka kembali sesi
                      </Button>
                    </>
                  ) : (
                    <OnlinePaymentPanel session={selected} />
                  )}
                </div>
              </div>
            </Card>
          )}
        </div>
      )}

      <ConfirmDialog
        open={confirm === 'close'}
        onClose={() => setConfirm(null)}
        title={`Konfirmasi pembayaran meja ${selected?.tableNumber ?? ''}`}
        description={`${formatRupiah(selected?.total ?? 0)} via ${PAYMENT_METHOD_LABEL[method]}. Sesi akan ditutup dan QR tidak berlaku lagi.`}
        confirmLabel="Konfirmasi & Tutup"
        tone="olive"
        loading={close.isPending}
        onConfirm={() => close.mutate()}
      />
      <ConfirmDialog
        open={confirm === 'reopen'}
        onClose={() => setConfirm(null)}
        title="Buka kembali sesi?"
        description="Pelanggan dapat memesan lagi. Gunakan bila pelanggan salah tekan atau ingin menambah pesanan."
        confirmLabel="Buka kembali"
        loading={reopen.isPending}
        onConfirm={() => reopen.mutate()}
      />
    </>
  );
}

/**
 * Pembayaran Midtrans untuk sesi BILL_REQUESTED. Kasir bisa menunjukkan QR link pembayaran
 * atau menyalinnya bila pelanggan menutup tab atau kehilangan link checkout.
 */
function OnlinePaymentPanel({ session }: { session: SessionWithBill }) {
  const queryClient = useQueryClient();
  const [copied, setCopied] = useState(false);
  const payment = session.onlinePayment;
  const link = payment?.status === 'PENDING' ? payment.redirectUrl : null;

  const create = useMutation({
    mutationFn: () => api.post<{ status: string; redirectUrl: string | null }>(`/sessions/${session.id}/payment`, {}),
    onSuccess: () => {
      toast.success(`Link pembayaran meja ${session.tableNumber} siap`);
      queryClient.invalidateQueries({ queryKey: ['sessions', 'bills'] });
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  const copy = async () => {
    if (!link) return;
    try {
      await navigator.clipboard.writeText(link);
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
    } catch {
      toast.error('Gagal menyalin. Salin link secara manual.');
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex items-start gap-3 rounded-xl bg-honey-soft p-4 text-sm text-wood-dark">
        <Clock className="mt-0.5 size-4 shrink-0" />
        Pembayaran {session.paymentMethod && PAYMENT_METHOD_LABEL[session.paymentMethod]} ditangani Midtrans. Sesi akan tertutup otomatis setelah notifikasi pembayaran terverifikasi.
      </div>

      {link ? (
        <div className="space-y-3 rounded-xl border border-beige p-4">
          <p className="text-sm font-semibold text-wood-dark">Link pembayaran pelanggan</p>
          <p className="text-xs text-ink-soft">
            Bila pelanggan kehilangan halaman pembayaran, minta pelanggan memindai QR ini atau kirim link-nya.
          </p>
          <div className="flex justify-center rounded-xl border border-sand bg-white p-3">
            <QRCodeSVG value={link} size={176} fgColor="#35251b" level="M" marginSize={1} />
          </div>
          <div className="flex items-center gap-2 rounded-xl bg-cream-deep p-1.5 pl-3">
            <code className="min-w-0 flex-1 truncate text-xs text-ink-soft">{link}</code>
            <Button size="sm" variant="secondary" onClick={copy} icon={copied ? <Check className="size-4" /> : <Copy className="size-4" />}>
              {copied ? 'Tersalin' : 'Salin'}
            </Button>
          </div>
          <a
            href={link}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-1.5 text-sm font-medium text-olive hover:underline"
          >
            <ExternalLink className="size-4" /> Buka checkout Midtrans
          </a>
          {payment?.providerOrderId && (
            <p className="text-xs text-ink-faint">
              Order ID Midtrans: <span className="font-mono">{payment.providerOrderId}</span>
            </p>
          )}
        </div>
      ) : (
        <div className="space-y-3 rounded-xl border border-beige p-4">
          <p className="text-sm text-ink-soft">
            {payment?.status === 'CREATING'
              ? 'Link pembayaran sedang disiapkan. Tunggu beberapa detik.'
              : 'Pelanggan belum membuka checkout Midtrans. Buat link bila pelanggan tidak bisa membukanya sendiri.'}
          </p>
          <Button
            variant="secondary"
            block
            icon={<Link2 className="size-4" />}
            loading={create.isPending}
            disabled={payment?.status === 'CREATING'}
            onClick={() => create.mutate()}
          >
            Buat link pembayaran
          </Button>
        </div>
      )}
    </div>
  );
}
