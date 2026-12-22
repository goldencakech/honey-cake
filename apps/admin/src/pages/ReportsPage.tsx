import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Banknote, Bike, Landmark, Package, Printer, Smartphone, Utensils, Wallet } from 'lucide-react';
import {
  CHANNEL_LABEL,
  ONLINE_PLATFORMS,
  PAYMENT_METHOD_LABEL,
  PLATFORM_LABEL,
  channelLabel,
  errorMessage,
  formatRupiah,
  formatTime,
  isoDate,
  paymentLabel,
  serviceLabel,
  type OnlinePlatform,
  type OrderChannel,
  type Payment,
  type PaymentMethod,
} from '@honeycake/shared';
import { Button, Card, CardHeader, EmptyState, Input, PageLoader } from '@honeycake/shared/ui';
import { PageHeader } from '../components/PageHeader';
import { DeliveryReport, type DeliveryReportData } from '../components/DeliveryReport';
import { StatCard } from '../components/StatCard';
import { api } from '../lib/api';

export interface PlatformSummary {
  count: number;
  gross: number;
  commission: number;
  net: number;
  /** Pesanan yang komisinya belum diketahui. */
  unreconciled: number;
}

export interface DailyReport {
  date: string;
  totalSales: number;
  paidSessions: number;
  byMethod: Record<PaymentMethod, { count: number; total: number }>;
  byChannel: Record<OrderChannel, { count: number; total: number }>;
  byPlatform: Record<OnlinePlatform, PlatformSummary>;
  items: { menuId: string; name: string; quantity: number; price: number }[];
  payments: Payment[];
  delivery: DeliveryReportData;
}

const METHOD_ICON: Record<PaymentMethod, typeof Wallet> = { M_BANKING: Landmark, E_WALLET: Smartphone, CASH: Banknote, PLATFORM: Bike };
const CHANNEL_ICON: Record<OrderChannel, typeof Wallet> = { DINE_IN: Utensils, TAKEAWAY: Package, ONLINE: Bike };
const CHANNELS: OrderChannel[] = ['DINE_IN', 'TAKEAWAY', 'ONLINE'];

/** "2026-12-23" → "Rabu, 23 Desember 2026" (dibaca sebagai tanggal lokal, bukan UTC). */
const longDate = (date: string) =>
  new Date(`${date}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

export function ReportsPage() {
  const [date, setDate] = useState(isoDate());
  const report = useQuery({
    queryKey: ['reports', 'daily', date],
    queryFn: () => api.get<DailyReport>('/reports/daily', { date }),
  });

  const r = report.data;

  return (
    <>
      <PageHeader
        title="Laporan Harian"
        description="Seluruh transaksi kasir: makan di tempat, bungkus, serta pesanan GoFood, GrabFood, dan ShopeeFood."
        actions={
          <>
            <div className="w-44">
              <Input type="date" aria-label="Tanggal laporan" value={date} max={isoDate()} onChange={(e) => e.target.value && setDate(e.target.value)} />
            </div>
            <Button variant="secondary" icon={<Printer className="size-4" />} onClick={() => window.print()}>
              Cetak
            </Button>
          </>
        }
      />

      {report.isError ? (
        <p role="alert" className="text-sm text-terracotta">{errorMessage(report.error)}</p>
      ) : report.isLoading || !r ? (
        <PageLoader />
      ) : (
        <div className="space-y-6 print:space-y-4">
          <p className="hidden text-sm font-semibold text-wood-deep print:block">Tanggal laporan: {longDate(r.date)}</p>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4 print:grid-cols-4 print:gap-2">
            <StatCard label="Total penjualan" value={formatRupiah(r.totalSales)} icon={<Wallet className="size-5" />} accent="olive"
              hint={`${r.paidSessions} transaksi · semua channel`} />
            {CHANNELS.map((c) => {
              const Icon = CHANNEL_ICON[c];
              return (
                <StatCard key={c} label={CHANNEL_LABEL[c]} value={formatRupiah(r.byChannel[c].total)} icon={<Icon className="size-5" />}
                  hint={`${r.byChannel[c].count} transaksi`} />
              );
            })}
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4 print:grid-cols-4 print:gap-2">
            {(Object.keys(PAYMENT_METHOD_LABEL) as PaymentMethod[]).map((m) => {
              const Icon = METHOD_ICON[m];
              return (
                <StatCard
                  key={m}
                  label={PAYMENT_METHOD_LABEL[m]}
                  value={formatRupiah(r.byMethod[m].total)}
                  icon={<Icon className="size-5" />}
                  hint={`${r.byMethod[m].count} transaksi`}
                />
              );
            })}
          </div>

          <Card className="print:break-inside-avoid">
            <CardHeader title="Pesanan online per platform" subtitle="Kotor dari harga menu, komisi dari input kasir atau impor CSV merchant." />
            <div className="overflow-x-auto print:overflow-visible">
              <table className="mt-3 w-full min-w-[520px] text-sm print:min-w-0">
                <thead className="border-y border-beige bg-cream/70 text-left text-xs uppercase tracking-[0.08em] text-ink-faint">
                  <tr>
                    <th className="px-5 py-2.5 font-medium">Platform</th>
                    <th className="px-5 py-2.5 text-right font-medium">Pesanan</th>
                    <th className="px-5 py-2.5 text-right font-medium">Kotor</th>
                    <th className="px-5 py-2.5 text-right font-medium">Komisi</th>
                    <th className="px-5 py-2.5 text-right font-medium">Bersih</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-beige/70">
                  {ONLINE_PLATFORMS.map((p) => {
                    const s = r.byPlatform[p];
                    return (
                      <tr key={p}>
                        <td className="px-5 py-2.5 text-ink">
                          {PLATFORM_LABEL[p]}
                          {s.unreconciled > 0 && <span className="ml-2 text-xs text-terracotta">{s.unreconciled} komisi belum diketahui</span>}
                        </td>
                        <td className="px-5 py-2.5 text-right">{s.count}</td>
                        <td className="px-5 py-2.5 text-right">{formatRupiah(s.gross)}</td>
                        <td className="px-5 py-2.5 text-right">{formatRupiah(s.commission)}</td>
                        <td className="px-5 py-2.5 text-right font-semibold text-wood-deep">{formatRupiah(s.net)}</td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </Card>

          {/* minmax(0, …) + min-w-0: tabel lebar tidak memaksa kolom grid melebar lalu terpotong; ia di-scroll di kartunya. */}
          <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] print:block print:space-y-4">
            <Card className="min-w-0">
              <CardHeader title="Menu terjual" subtitle={`${r.items.reduce((s, i) => s + i.quantity, 0)} porsi dari ${r.paidSessions} transaksi semua channel`} />
              {r.items.length === 0 ? (
                <EmptyState title="Belum ada penjualan" className="py-12" />
              ) : (
                <table className="mt-3 w-full text-sm">
                  <thead className="border-y border-beige bg-cream/70 text-left text-xs uppercase tracking-[0.08em] text-ink-faint">
                    <tr>
                      <th className="px-5 py-2.5 font-medium">Menu</th>
                      <th className="px-5 py-2.5 text-right font-medium">Qty</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-beige/70">
                    {r.items.map((i) => (
                      <tr key={i.menuId}>
                        <td className="break-words px-5 py-2.5 text-ink">{i.name}</td>
                        <td className="px-5 py-2.5 text-right font-semibold text-wood-deep">{i.quantity}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </Card>

            <Card className="min-w-0">
              <CardHeader title="Transaksi" subtitle={`${r.payments.length} pembayaran`} />
              {r.payments.length === 0 ? (
                <EmptyState title="Belum ada transaksi" className="py-12" />
              ) : (
                <div className="overflow-x-auto print:overflow-visible" data-testid="transactions-scroll">
                  <table className="mt-3 w-full min-w-[620px] text-sm print:min-w-0">
                    <thead className="border-y border-beige bg-cream/70 text-left text-xs uppercase tracking-[0.08em] text-ink-faint">
                      <tr>
                        <th className="px-4 py-2.5 font-medium">Waktu</th>
                        <th className="px-4 py-2.5 font-medium">Channel</th>
                        <th className="px-4 py-2.5 font-medium">Pesanan</th>
                        <th className="px-4 py-2.5 font-medium">Metode</th>
                        <th className="px-4 py-2.5 text-right font-medium">Jumlah</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-beige/70">
                      {r.payments.map((p) => (
                        <tr key={p.id}>
                          <td className="whitespace-nowrap px-4 py-2.5 text-ink-soft">{formatTime(p.paidAt)}</td>
                          <td className="whitespace-nowrap px-4 py-2.5 text-ink-soft">{channelLabel(p)}</td>
                          <td className="break-words px-4 py-2.5 text-ink">{serviceLabel(p)}</td>
                          <td className="px-4 py-2.5 text-ink-soft">{paymentLabel(p)}</td>
                          <td className="whitespace-nowrap px-4 py-2.5 text-right font-semibold text-wood-deep">
                            {formatRupiah(p.totalAmount)}
                            {p.commission != null && (
                              <span className="block text-xs font-normal text-ink-faint">Komisi {formatRupiah(p.commission)}</span>
                            )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </Card>
          </div>
          <DeliveryReport data={r.delivery} />
        </div>
      )}
    </>
  );
}
