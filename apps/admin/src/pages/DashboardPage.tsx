import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Bar, BarChart, CartesianGrid, Cell, Line, LineChart, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { ArrowRight, Clock, LayoutGrid, ReceiptText, ShoppingBag, Wallet } from 'lucide-react';
import {
  ORDER_STATUS_LABEL,
  PAYMENT_METHOD_LABEL,
  formatRupiah,
  timeAgo,
  type Order,
  serviceLabel,
  type OrderStatus,
  type SessionWithBill,
} from '@honeycake/shared';
import { Card, CardHeader, EmptyState, OrderStatusBadge, Skeleton } from '@honeycake/shared/ui';
import { PageHeader } from '../components/PageHeader';
import { StatCard } from '../components/StatCard';
import { api } from '../lib/api';
import { useNow } from '../lib/useNow';

interface Summary {
  salesToday: number;
  paidSessionsToday: number;
  ordersToday: number;
  activeTables: number;
  pendingOrders: number;
  billRequests: number;
  orderStatus: { status: OrderStatus; count: number }[];
}

const STATUS_COLORS: Record<OrderStatus, string> = {
  PENDING: '#c99a4b',
  PREPARING: '#8b6b52',
  READY: '#6b7445',
  DELIVERED: '#a3a86b',
  CANCELLED: '#b5654a',
};

const compact = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });

export function DashboardPage() {
  const now = useNow();
  const summary = useQuery({
    queryKey: ['dashboard', 'summary'],
    queryFn: () => api.get<Summary>('/dashboard/summary'),
    refetchInterval: 15_000,
  });
  const sales = useQuery({
    queryKey: ['dashboard', 'sales'],
    queryFn: () => api.get<{ date: string; totalSales: number; paidSessions: number }[]>('/dashboard/sales', { days: 7 }),
    refetchInterval: 60_000,
  });
  const top = useQuery({
    queryKey: ['dashboard', 'top'],
    queryFn: () => api.get<{ menuId: string; name: string; quantity: number }[]>('/dashboard/top-menus', { days: 7 }),
    refetchInterval: 60_000,
  });
  const queue = useQuery({
    queryKey: ['orders', 'queue'],
    queryFn: () => api.page<Order>('/orders', { status: 'PENDING,PREPARING,READY', limit: 8 }),
    refetchInterval: 5_000,
  });
  const bills = useQuery({
    queryKey: ['sessions', 'bills'],
    queryFn: () => api.page<SessionWithBill>('/sessions', { status: 'BILL_REQUESTED', withOrders: 1, limit: 8 }),
    refetchInterval: 5_000,
  });

  const s = summary.data;
  const salesData = (sales.data ?? []).map((d) => ({
    ...d,
    label: new Date(d.date + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric' }),
  }));
  const statusData = (s?.orderStatus ?? []).filter((d) => d.count > 0);

  return (
    <>
      <PageHeader
        title="Dashboard"
        description={new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
      />

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {summary.isLoading || !s ? (
          Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="h-34 rounded-2xl" />)
        ) : (
          <>
            <StatCard
              label="Penjualan hari ini"
              value={formatRupiah(s.salesToday)}
              icon={<Wallet className="size-5" />}
              hint={`${s.paidSessionsToday} meja telah membayar`}
              accent="olive"
            />
            <StatCard label="Pesanan hari ini" value={s.ordersToday} icon={<ShoppingBag className="size-5" />} hint="Termasuk pesanan susulan" />
            <StatCard
              label="Meja aktif"
              value={s.activeTables}
              icon={<LayoutGrid className="size-5" />}
              hint={`${s.billRequests} menunggu pembayaran`}
              accent="honey"
            />
            <StatCard
              label="Pesanan menunggu"
              value={s.pendingOrders}
              icon={<Clock className="size-5" />}
              hint="Belum mulai disiapkan dapur"
              accent={s.pendingOrders > 0 ? 'terracotta' : 'wood'}
            />
          </>
        )}
      </div>

      <div className="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <Card className="xl:col-span-2">
          <CardHeader title="Penjualan 7 hari" subtitle="Total pembayaran terkonfirmasi per hari" />
          <div className="h-72 px-2 pb-4 pt-4">
            <ResponsiveContainer width="100%" height="100%">
              <LineChart data={salesData} margin={{ top: 10, right: 20, left: 0, bottom: 0 }}>
                <CartesianGrid stroke="#e8dcc8" strokeDasharray="3 6" vertical={false} />
                <XAxis dataKey="label" tickLine={false} axisLine={false} tick={{ fill: '#9c8f84', fontSize: 12 }} />
                <YAxis
                  tickLine={false}
                  axisLine={false}
                  tick={{ fill: '#9c8f84', fontSize: 12 }}
                  tickFormatter={(v: number) => compact.format(v)}
                  width={48}
                />
                <Tooltip
                  formatter={(v) => [formatRupiah(Number(v)), 'Penjualan']}
                  contentStyle={{ borderRadius: 12, border: '1px solid #d9c7a7', background: '#fffdf9', fontSize: 13 }}
                  labelStyle={{ color: '#4a3426', fontWeight: 600 }}
                />
                <Line
                  type="monotone"
                  dataKey="totalSales"
                  stroke="#6b4f3a"
                  strokeWidth={2.5}
                  dot={{ r: 3.5, fill: '#fffdf9', stroke: '#6b4f3a', strokeWidth: 2 }}
                  activeDot={{ r: 5.5, fill: '#6b7445', stroke: '#fffdf9', strokeWidth: 2 }}
                />
              </LineChart>
            </ResponsiveContainer>
          </div>
        </Card>

        <Card>
          <CardHeader title="Status pesanan" subtitle="Komposisi pesanan hari ini" />
          {statusData.length === 0 ? (
            <EmptyState title="Belum ada pesanan" className="py-16" />
          ) : (
            <div className="flex flex-col items-center px-5 pb-5">
              <div className="h-48 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <PieChart>
                    <Pie data={statusData} dataKey="count" nameKey="status" innerRadius={52} outerRadius={80} paddingAngle={3} stroke="none">
                      {statusData.map((d) => (
                        <Cell key={d.status} fill={STATUS_COLORS[d.status]} />
                      ))}
                    </Pie>
                    <Tooltip
                      formatter={(v, name) => [v, ORDER_STATUS_LABEL[name as OrderStatus]]}
                      contentStyle={{ borderRadius: 12, border: '1px solid #d9c7a7', background: '#fffdf9', fontSize: 13 }}
                    />
                  </PieChart>
                </ResponsiveContainer>
              </div>
              <ul className="mt-2 grid w-full grid-cols-2 gap-x-4 gap-y-2">
                {statusData.map((d) => (
                  <li key={d.status} className="flex items-center gap-2 text-sm">
                    <span className="size-2.5 rounded-full" style={{ background: STATUS_COLORS[d.status] }} />
                    <span className="flex-1 text-ink-soft">{ORDER_STATUS_LABEL[d.status]}</span>
                    <span className="font-semibold text-wood-deep">{d.count}</span>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </Card>
      </div>

      <div className="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <Card>
          <CardHeader title="Menu terlaris" subtitle="7 hari terakhir" />
          {(top.data ?? []).length === 0 ? (
            <EmptyState title="Belum ada penjualan" description="Data muncul setelah pembayaran dikonfirmasi." className="py-12" />
          ) : (
            <div className="h-64 px-2 pb-4 pt-2">
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={top.data} layout="vertical" margin={{ top: 8, right: 24, left: 8, bottom: 0 }}>
                  <XAxis type="number" hide />
                  <YAxis
                    type="category"
                    dataKey="name"
                    width={130}
                    tickLine={false}
                    axisLine={false}
                    tick={{ fill: '#4a3426', fontSize: 12 }}
                  />
                  <Tooltip
                    cursor={{ fill: '#f3ece0' }}
                    formatter={(v) => [`${v} porsi`, 'Terjual']}
                    contentStyle={{ borderRadius: 12, border: '1px solid #d9c7a7', background: '#fffdf9', fontSize: 13 }}
                  />
                  <Bar dataKey="quantity" fill="#6b7445" radius={[0, 8, 8, 0]} barSize={18} />
                </BarChart>
              </ResponsiveContainer>
            </div>
          )}
        </Card>

        <Card>
          <CardHeader
            title="Antrean pesanan"
            subtitle="Pending, disiapkan, dan siap antar"
            action={
              <Link to="/kitchen" className="flex items-center gap-1 text-sm font-medium text-olive hover:text-olive-dark">
                Dapur <ArrowRight className="size-4" />
              </Link>
            }
          />
          <ul className="divide-y divide-beige/70 px-5 py-3">
            {(queue.data?.items ?? []).length === 0 && <li className="py-8 text-center text-sm text-ink-faint">Antrean kosong</li>}
            {queue.data?.items.map((o) => (
              <li key={o.id} className="flex items-center gap-3 py-3">
                <span className="flex size-10 items-center justify-center rounded-xl bg-beige font-display font-semibold text-wood-dark">
                  {o.channel === 'TAKEAWAY' ? 'B' : o.channel === 'ONLINE' ? 'O' : o.tableNumber}
                </span>
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-medium text-ink">
                    {o.orderItems.map((i) => `${i.quantity}× ${i.name}`).join(', ')}
                  </p>
                  <p className="text-xs text-ink-faint">{timeAgo(o.createdAt, now)}</p>
                </div>
                <OrderStatusBadge status={o.orderStatus} />
              </li>
            ))}
          </ul>
        </Card>

        <Card>
          <CardHeader
            title="Permintaan tagihan"
            subtitle="Sesi menunggu konfirmasi kasir"
            action={
              <Link to="/cashier" className="flex items-center gap-1 text-sm font-medium text-olive hover:text-olive-dark">
                Kasir <ArrowRight className="size-4" />
              </Link>
            }
          />
          <ul className="divide-y divide-beige/70 px-5 py-3">
            {(bills.data?.items ?? []).length === 0 && <li className="py-8 text-center text-sm text-ink-faint">Tidak ada permintaan</li>}
            {bills.data?.items.map((b) => (
              <li key={b.id} className="flex items-center gap-3 py-3">
                <span className="flex size-10 items-center justify-center rounded-xl bg-honey-soft text-wood">
                  <ReceiptText className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                  <p className="text-sm font-semibold text-wood-deep">{serviceLabel(b)}</p>
                  <p className="text-xs text-ink-faint">
                    {b.paymentMethod ? PAYMENT_METHOD_LABEL[b.paymentMethod] : b.source === 'CASHIER' ? 'Pesanan kasir' : ''} · {b.billRequestedAt && timeAgo(b.billRequestedAt, now)}
                  </p>
                </div>
                <span className="text-sm font-semibold text-wood">{formatRupiah(b.total)}</span>
              </li>
            ))}
          </ul>
        </Card>
      </div>
    </>
  );
}
