import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Banknote, Landmark, Printer, Smartphone, Wallet } from 'lucide-react';
import {
  PAYMENT_METHOD_LABEL,
  errorMessage,
  formatRupiah,
  formatTime,
  isoDate,
  serviceLabel,
  type Payment,
  type PaymentMethod,
} from '@honeycake/shared';
import { Button, Card, CardHeader, EmptyState, Input, PageLoader } from '@honeycake/shared/ui';
import { PageHeader } from '../components/PageHeader';
import { DeliveryReport, type DeliveryReportData } from '../components/DeliveryReport';
import { StatCard } from '../components/StatCard';
import { api } from '../lib/api';

interface DailyReport {
  date: string;
  totalSales: number;
  paidSessions: number;
  byMethod: Record<PaymentMethod, { count: number; total: number }>;
  items: { menuId: string; name: string; quantity: number; price: number }[];
  payments: Payment[];
  delivery: DeliveryReportData;
}

const METHOD_ICON: Record<PaymentMethod, typeof Wallet> = { M_BANKING: Landmark, E_WALLET: Smartphone, CASH: Banknote };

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
        description="Rincian pembayaran kasir dan penjualan dari GoFood serta GrabFood."
        actions={
          <>
            <Input type="date" value={date} max={isoDate()} onChange={(e) => e.target.value && setDate(e.target.value)} className="w-44" />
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
        <div className="space-y-6">
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Penjualan di kasir" value={formatRupiah(r.totalSales)} icon={<Wallet className="size-5" />} accent="olive" />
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

          <div className="grid gap-6 xl:grid-cols-2">
            <Card>
              <CardHeader title="Menu terjual di kasir" subtitle={`${r.items.reduce((s, i) => s + i.quantity, 0)} porsi dari ${r.paidSessions} transaksi`} />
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
                        <td className="px-5 py-2.5 text-ink">{i.name}</td>
                        <td className="px-5 py-2.5 text-right font-semibold text-wood-deep">{i.quantity}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </Card>

            <Card>
              <CardHeader title="Transaksi" subtitle={`${r.payments.length} pembayaran`} />
              {r.payments.length === 0 ? (
                <EmptyState title="Belum ada transaksi" className="py-12" />
              ) : (
                <table className="mt-3 w-full text-sm">
                  <thead className="border-y border-beige bg-cream/70 text-left text-xs uppercase tracking-[0.08em] text-ink-faint">
                    <tr>
                      <th className="px-5 py-2.5 font-medium">Waktu</th>
                      <th className="px-5 py-2.5 font-medium">Pesanan</th>
                      <th className="px-5 py-2.5 font-medium">Metode</th>
                      <th className="px-5 py-2.5 text-right font-medium">Jumlah</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-beige/70">
                    {r.payments.map((p) => (
                      <tr key={p.id}>
                        <td className="px-5 py-2.5 text-ink-soft">{formatTime(p.paidAt)}</td>
                        <td className="px-5 py-2.5 text-ink">{serviceLabel(p)}</td>
                        <td className="px-5 py-2.5 text-ink-soft">{PAYMENT_METHOD_LABEL[p.method]}</td>
                        <td className="px-5 py-2.5 text-right font-semibold text-wood-deep">{formatRupiah(p.totalAmount)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </Card>
          </div>
          <DeliveryReport data={r.delivery} />
        </div>
      )}
    </>
  );
}
