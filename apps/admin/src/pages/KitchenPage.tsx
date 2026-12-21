import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Bike, ChefHat, CookingPot, Hourglass, Package, PackageCheck, Search, X } from 'lucide-react';
import {
  isPickup,
  ORDER_NEXT,
  ORDER_STATUS_LABEL,
  PLATFORM_LABEL,
  POLL_INTERVAL,
  errorMessage,
  formatTime,
  handoverLabel,
  serviceLabel,
  timeAgo,
  type Menu,
  type Order,
  type OrderStatus,
} from '@honeycake/shared';
import { Button, Card, Input, Modal, Switch, cn, toast } from '@honeycake/shared/ui';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { OrderItems } from '../components/OrderItems';
import { PageHeader } from '../components/PageHeader';
import { api } from '../lib/api';
import { useNow } from '../lib/useNow';
import { useAuthStore } from '../stores/auth';

const COLUMNS: { status: OrderStatus; icon: typeof ChefHat; tint: string; dot: string }[] = [
  { status: 'PENDING', icon: Hourglass, tint: 'bg-honey-soft/50', dot: 'bg-honey' },
  { status: 'PREPARING', icon: CookingPot, tint: 'bg-beige/50', dot: 'bg-wood-light' },
  { status: 'READY', icon: PackageCheck, tint: 'bg-olive-soft/60', dot: 'bg-olive' },
];

const ACTION_LABEL: Partial<Record<OrderStatus, string>> = {
  PENDING: 'Mulai siapkan',
  PREPARING: 'Siap diantar',
  READY: 'Sudah diantar',
};

export function KitchenPage() {
  const role = useAuthStore((s) => s.user?.role);
  const now = useNow(15_000);
  const queryClient = useQueryClient();
  const [stockOpen, setStockOpen] = useState(false);
  const [cancelling, setCancelling] = useState<Order | null>(null);
  const [handingOver, setHandingOver] = useState<Order | null>(null);

  const orders = useQuery({
    queryKey: ['orders', 'kitchen'],
    queryFn: () => api.page<Order>('/orders', { status: 'PENDING,PREPARING,READY', limit: 100 }),
    refetchInterval: POLL_INTERVAL,
  });

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['orders'] });

  const advance = useMutation({
    mutationFn: ({ order, status }: { order: Order; status: OrderStatus }) => api.patch(`/orders/${order.id}/status`, { status }),
    onSuccess: (_, { order, status }) => {
      toast.success(`${serviceLabel(order)} · ${ORDER_STATUS_LABEL[status]}`);
      refresh();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  // Bungkus diambil pelanggan / online diserahkan ke driver: READY -> DELIVERED, kartu hilang dari papan.
  const handover = useMutation({
    mutationFn: (order: Order) =>
      api.patch(
        `/orders/${order.id}/handover`,
        order.channel === 'TAKEAWAY' && order.pickupCode ? { pickupCode: order.pickupCode } : {},
      ),
    onSuccess: (_, order) => {
      setHandingOver(null);
      toast.success(`${serviceLabel(order)} · ${handoverLabel(order)}`);
      refresh();
    },
    onError: (e) => {
      setHandingOver(null);
      toast.error(errorMessage(e));
    },
  });
  const approve = useMutation({
    mutationFn: (order: Order) => api.patch(`/orders/${order.id}/approve`),
    onSuccess: () => {
      toast.success('Pesanan disetujui dan masuk antrean dapur');
      refresh();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  const cancel = useMutation({
    mutationFn: (order: Order) => api.patch(`/orders/${order.id}/cancel`),
    onSuccess: () => {
      toast.success('Pesanan dibatalkan');
      setCancelling(null);
      refresh();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  // Dine-in READY hanya diantar pelayan; bungkus/online boleh diserahkan dapur maupun pelayan.
  const canAdvance = (order: Order) =>
    role === 'admin' || (order.orderStatus === 'READY' && !isPickup(order) ? role === 'waiter' : role === 'kitchen' || role === 'waiter');
  const canApprove = role === 'admin' || role === 'waiter';
  const canManageStock = role === 'admin' || role === 'kitchen';

  const items = orders.data?.items ?? [];

  return (
    <>
      <PageHeader
        title="Papan Dapur"
        description={
          <span className="inline-flex items-center gap-2">
            <span className="relative flex size-2">
              <span className="absolute inline-flex size-full animate-ping rounded-full bg-olive-light opacity-60" />
              <span className="relative inline-flex size-2 rounded-full bg-olive" />
            </span>
            Pembaruan otomatis setiap 5 detik
          </span>
        }
        actions={
          canManageStock && (
            <Button variant="secondary" icon={<ChefHat className="size-4" />} onClick={() => setStockOpen(true)}>
              Stok menu
            </Button>
          )
        }
      />

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        {COLUMNS.map(({ status, icon: Icon, tint, dot }) => {
          const column = items.filter((o) => o.orderStatus === status);
          return (
            <section key={status} className={cn('flex min-h-[60dvh] flex-col rounded-3xl p-3', tint)}>
              <header className="flex items-center justify-between px-2 pb-3 pt-1">
                <h2 className="flex items-center gap-2 font-display text-lg font-semibold">
                  <span className={cn('size-2.5 rounded-full', dot)} />
                  {ORDER_STATUS_LABEL[status]}
                </h2>
                <span className="rounded-full bg-paper px-2.5 py-0.5 text-sm font-semibold text-wood-dark shadow-soft">
                  {column.length}
                </span>
              </header>

              <div className="flex flex-1 flex-col gap-3">
                {column.length === 0 && (
                  <div className="flex flex-1 flex-col items-center justify-center rounded-2xl border border-dashed border-sand py-10 text-ink-faint">
                    <Icon className="mb-2 size-6" strokeWidth={1.5} />
                    <span className="text-sm">Tidak ada pesanan</span>
                  </div>
                )}
                {column.map((order) => {
                  const next = ORDER_NEXT[order.orderStatus];
                  const waitingApproval = !!order.needsApproval;
                  const minutes = Math.floor((now - new Date(order.createdAt).getTime()) / 60000);
                  return (
                    <Card key={order.id} className={cn('animate-fade-in p-4', waitingApproval && 'border-dashed border-honey')}>
                      <div className="flex items-start justify-between gap-3">
                        <div className="flex items-center gap-3">
                          <span
                            className={cn(
                              'flex size-11 items-center justify-center rounded-xl font-display text-lg font-semibold',
                              order.channel === 'TAKEAWAY'
                                ? 'bg-honey text-wood-deep'
                                : order.channel === 'ONLINE'
                                  ? 'bg-olive text-cream'
                                  : 'bg-wood text-cream',
                            )}
                          >
                            {order.channel === 'TAKEAWAY' ? <Package className="size-5" /> : order.channel === 'ONLINE' ? <Bike className="size-5" /> : order.tableNumber}
                          </span>
                          <div>
                            <div className="flex flex-wrap items-center gap-1.5">
                              <p className="text-sm font-semibold text-wood-deep">{serviceLabel(order)}</p>
                              {order.channel === 'TAKEAWAY' && (
                                <span className="rounded-full bg-honey-soft px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-wood-dark">Bungkus</span>
                              )}
                              {order.channel === 'ONLINE' && (
                                <span className="rounded-full bg-olive-soft px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-olive-dark">
                                  {order.platform ? PLATFORM_LABEL[order.platform] : 'Online'}
                                </span>
                              )}
                            </div>
                            <p className="text-xs text-ink-faint">
                              {formatTime(order.createdAt)} · {timeAgo(order.createdAt, now)}
                            </p>
                          </div>
                        </div>
                        {status !== 'READY' && minutes >= 15 && (
                          <span className="rounded-full bg-terracotta-soft px-2 py-0.5 text-[11px] font-medium text-terracotta">
                            {minutes} mnt
                          </span>
                        )}
                      </div>

                      {waitingApproval && (
                        <p className="mt-3 rounded-lg bg-honey-soft px-3 py-2 text-xs text-wood-dark">
                          Menunggu persetujuan pelayan.
                        </p>
                      )}

                      <OrderItems items={order.orderItems} className="mt-4" />

                      <div className="mt-4 flex gap-2">
                        {waitingApproval ? (
                          canApprove && (
                            <Button size="sm" variant="olive" block loading={approve.isPending} onClick={() => approve.mutate(order)}>
                              Setujui pesanan
                            </Button>
                          )
                        ) : (
                          next &&
                          canAdvance(order) &&
                          (isPickup(order) && order.orderStatus === 'READY' ? (
                            <Button
                              size="sm"
                              block
                              loading={handover.isPending && handover.variables?.id === order.id}
                              onClick={() => setHandingOver(order)}
                            >
                              {handoverLabel(order)}
                            </Button>
                          ) : (
                            <Button
                              size="sm"
                              variant={order.orderStatus === 'PREPARING' ? 'olive' : 'primary'}
                              block
                              loading={advance.isPending && advance.variables?.order.id === order.id}
                              onClick={() => advance.mutate({ order, status: next })}
                            >
                              {isPickup(order) && order.orderStatus === 'PREPARING' ? 'Siap diambil' : ACTION_LABEL[order.orderStatus]}
                            </Button>
                          ))
                        )}
                        {order.orderStatus !== 'READY' && order.channel !== 'ONLINE' && (
                          <Button
                            size="sm"
                            variant="ghost"
                            aria-label="Batalkan pesanan"
                            onClick={() => setCancelling(order)}
                            className="shrink-0 text-terracotta hover:bg-terracotta-soft"
                          >
                            <X className="size-4" />
                          </Button>
                        )}
                      </div>
                    </Card>
                  );
                })}
              </div>
            </section>
          );
        })}
      </div>

      <ConfirmDialog
        open={!!cancelling}
        onClose={() => setCancelling(null)}
        title={cancelling ? `Batalkan pesanan ${serviceLabel(cancelling)}?` : 'Batalkan pesanan?'}
        description="Pesanan yang dibatalkan tidak dihitung dalam tagihan."
        confirmLabel="Batalkan pesanan"
        tone="danger"
        loading={cancel.isPending}
        onConfirm={() => cancelling && cancel.mutate(cancelling)}
      >
        {cancelling && <OrderItems items={cancelling.orderItems} />}
      </ConfirmDialog>

      <ConfirmDialog
        open={!!handingOver}
        onClose={() => setHandingOver(null)}
        title={handingOver ? (handingOver.channel === 'ONLINE' ? 'Serahkan ke driver?' : 'Konfirmasi serah terima bungkus?') : 'Serah terima'}
        description={
          handingOver
            ? handingOver.channel === 'ONLINE'
              ? `${serviceLabel(handingOver)} · Pastikan ID pesanan ${handingOver.externalOrderId ?? '-'} sesuai dengan driver.`
              : `${serviceLabel(handingOver)} · Pastikan kode ambil ${handingOver.pickupCode ?? '-'} cocok dan pembayaran sudah lunas.`
            : undefined
        }
        confirmLabel={handingOver ? handoverLabel(handingOver) : 'Konfirmasi'}
        tone="olive"
        loading={handover.isPending}
        onConfirm={() => handingOver && handover.mutate(handingOver)}
      />

      {canManageStock && <StockDialog open={stockOpen} onClose={() => setStockOpen(false)} />}
    </>
  );
}

function StockDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const [q, setQ] = useState('');
  const queryClient = useQueryClient();
  const menus = useQuery({
    queryKey: ['menus', 'stock'],
    enabled: open,
    queryFn: () => api.page<Menu>('/menus', { limit: 100 }),
  });

  const toggle = useMutation({
    mutationFn: (menu: Menu) => api.patch<Menu>(`/menus/${menu.id}/availability`, { isAvailable: !menu.isAvailable }),
    onSuccess: (menu) => {
      toast.success(`${menu.name} ${menu.isAvailable ? 'tersedia kembali' : 'ditandai habis'}`);
      queryClient.invalidateQueries({ queryKey: ['menus'] });
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  const list = (menus.data?.items ?? []).filter((m) => m.name.toLowerCase().includes(q.toLowerCase()));

  return (
    <Modal open={open} onClose={onClose} title="Stok menu" description="Tandai menu yang habis agar tidak bisa dipesan pelanggan.">
      <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Cari menu…" leading={<Search className="size-4" />} />
      <ul className="mt-4 divide-y divide-beige">
        {list.map((menu) => (
          <li key={menu.id} className="flex items-center justify-between py-3">
            <span className={cn('text-sm', menu.isAvailable ? 'text-ink' : 'text-ink-faint line-through')}>{menu.name}</span>
            <Switch
              checked={menu.isAvailable}
              disabled={toggle.isPending}
              onChange={() => toggle.mutate(menu)}
              label={`Ketersediaan ${menu.name}`}
            />
          </li>
        ))}
      </ul>
    </Modal>
  );
}
