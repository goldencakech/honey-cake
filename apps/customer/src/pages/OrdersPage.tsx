import { Link } from 'react-router-dom';
import { Check, ClipboardList, Hourglass } from 'lucide-react';
import { ORDER_FLOW, ORDER_STATUS_LABEL, formatRupiah, formatTime, type Order } from '@honeycake/shared';
import { Button, EmptyState, LoadError, OrderStatusBadge, PageLoader, cn } from '@honeycake/shared/ui';
import { PageTitle } from '../components/PageTitle';
import { useMyOrders } from '../lib/hooks';

export function OrdersPage() {
  const { data, isLoading, isFetching, isPaused, error, errorUpdateCount, refetch } = useMyOrders();
  // Tetap dianggap gagal selama polling mencoba lagi, supaya layar tidak berkedip.
  const failed = !data && (errorUpdateCount > 0 || isPaused);

  if (failed) {
    return (
      <>
        <PageTitle title="Pesanan Saya" />
        <LoadError title="Gagal memuat pesanan" error={error} retrying={isFetching} onRetry={() => refetch()} />
      </>
    );
  }
  if (isLoading) return <PageLoader label="Memuat pesanan…" />;

  const orders = data?.orders ?? [];
  const active = data?.session.status === 'ACTIVE';

  return (
    <div>
      <PageTitle
        title="Pesanan Saya"
        subtitle={
          <span className="inline-flex items-center gap-1.5">
            <span className="relative flex size-2">
              <span className="absolute inline-flex size-full animate-ping rounded-full bg-olive-light opacity-60" />
              <span className="relative inline-flex size-2 rounded-full bg-olive" />
            </span>
            Status diperbarui otomatis
          </span>
        }
      />

      {orders.length === 0 ? (
        <EmptyState
          icon={<ClipboardList className="size-6" />}
          title="Belum ada pesanan"
          description="Pesanan yang Anda kirim akan muncul di sini beserta statusnya."
          action={
            <Link to="/menu">
              <Button>Pesan sekarang</Button>
            </Link>
          }
        />
      ) : (
        <div className="space-y-4 px-5">
          {orders.map((order, index) => (
            <OrderCard key={order.id} order={order} number={orders.length - index} />
          ))}

          <div className="flex items-center justify-between rounded-2xl bg-wood px-5 py-4 text-cream">
            <span className="text-sm text-cream/80">Total tagihan sementara</span>
            <span className="font-display text-xl font-semibold">{formatRupiah(data?.total ?? 0)}</span>
          </div>

          {active && (
            <div className="grid grid-cols-2 gap-3 pb-4">
              <Link to="/menu">
                <Button variant="secondary" block>
                  Pesan lagi
                </Button>
              </Link>
              <Link to="/bill">
                <Button block>Minta tagihan</Button>
              </Link>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

function OrderCard({ order, number }: { order: Order; number: number }) {
  const cancelled = order.orderStatus === 'CANCELLED';
  const step = ORDER_FLOW.indexOf(order.orderStatus);

  return (
    <article className={cn('rounded-2xl border border-sand/60 bg-paper shadow-soft', cancelled && 'opacity-70')}>
      <header className="flex items-center justify-between border-b border-beige/70 px-4 py-3">
        <div>
          <p className="font-display font-semibold text-wood-deep">Pesanan #{number}</p>
          <p className="text-xs text-ink-faint">Dikirim {formatTime(order.createdAt)}</p>
        </div>
        <OrderStatusBadge status={order.orderStatus} />
      </header>

      {order.needsApproval && !cancelled && (
        <p className="flex items-center gap-2 bg-honey-soft/60 px-4 py-2 text-xs text-wood-dark">
          <Hourglass className="size-3.5" /> Menunggu konfirmasi pelayan sebelum diproses dapur.
        </p>
      )}

      {!cancelled && (
        <ol className="flex items-center gap-1 px-4 pt-4" aria-label="Progres pesanan">
          {ORDER_FLOW.map((status, i) => (
            <li key={status} className="flex flex-1 flex-col items-center gap-1.5">
              <span className="flex w-full items-center">
                <span className={cn('h-0.5 flex-1', i === 0 ? 'bg-transparent' : i <= step ? 'bg-olive' : 'bg-beige')} />
                <span
                  className={cn(
                    'flex size-6 items-center justify-center rounded-full border-2 text-[10px]',
                    i < step && 'border-olive bg-olive text-cream',
                    i === step && 'border-olive bg-olive-soft text-olive-dark',
                    i > step && 'border-beige bg-paper text-ink-faint',
                  )}
                >
                  {i < step ? <Check className="size-3.5" strokeWidth={3} /> : i + 1}
                </span>
                <span
                  className={cn('h-0.5 flex-1', i === ORDER_FLOW.length - 1 ? 'bg-transparent' : i < step ? 'bg-olive' : 'bg-beige')}
                />
              </span>
              <span className={cn('text-[10px] leading-tight', i <= step ? 'font-medium text-olive-dark' : 'text-ink-faint')}>
                {ORDER_STATUS_LABEL[status]}
              </span>
            </li>
          ))}
        </ol>
      )}

      <ul className="space-y-2 px-4 py-4">
        {order.orderItems.map((item, i) => (
          <li key={i} className="flex justify-between gap-3 text-sm">
            <div className="min-w-0">
              <p className="text-ink">
                <span className="font-semibold text-wood">{item.quantity}×</span> {item.name}
              </p>
              {item.selectedVariants.length > 0 && (
                <p className="text-xs text-ink-faint">{item.selectedVariants.map((v) => v.label).join(' · ')}</p>
              )}
              {item.notes && <p className="text-xs italic text-ink-faint">“{item.notes}”</p>}
            </div>
            <span className={cn('shrink-0 text-ink-soft', cancelled && 'line-through')}>{formatRupiah(item.lineTotal)}</span>
          </li>
        ))}
      </ul>
      <footer className="flex justify-between border-t border-dashed border-beige px-4 py-3 text-sm">
        <span className="text-ink-soft">Subtotal</span>
        <span className={cn('font-semibold text-wood-deep', cancelled && 'line-through')}>{formatRupiah(order.subtotal)}</span>
      </footer>
    </article>
  );
}
