import { useRef, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { ONLINE_PLATFORMS, PLATFORM_LABEL, errorMessage, formatRupiah, type OnlinePlatform } from '@honeycake/shared';
import { Button, Card, Input, Select, toast } from '@honeycake/shared/ui';
import { StatCard } from './StatCard';
import { api } from '../lib/api';
import { Bike, ReceiptText } from 'lucide-react';

const TEMPLATE = 'order_id,date,gross,deductions\n';
type Provider = OnlinePlatform;

export interface DeliveryReportData {
  byProvider: Record<Provider, { count: number; gross: number; deductions: number; net: number }>;
  sales: { id: string; provider: Provider; externalOrderId: string; gross: number; deductions: number; net: number }[];
}

export interface DeliveryImportResult {
  added: number;
  duplicates: number;
  reconciled: number;
}

export function importMessage({ added, duplicates, reconciled }: DeliveryImportResult): string {
  return `${reconciled} pesanan kasir direkonsiliasi · ${added} transaksi di luar kasir ditambahkan · ${duplicates} sudah tercatat.`;
}

export function DeliveryReport({ data }: { data: DeliveryReportData }) {
  const [provider, setProvider] = useState<Provider>('GOFOOD');
  const [file, setFile] = useState<File | null>(null);
  const input = useRef<HTMLInputElement>(null);
  const queryClient = useQueryClient();
  const upload = useMutation({
    mutationFn: async ({ provider, file }: { provider: Provider; file: File }) => {
      if (file.size > 50_000) throw new Error('Ukuran CSV maksimal 50 KB.');
      return api.post<DeliveryImportResult>('/reports/delivery/import', { provider, csv: await file.text() });
    },
    onSuccess: (result) => {
      setFile(null);
      if (input.current) input.current.value = '';
      queryClient.invalidateQueries({ queryKey: ['reports', 'daily'] });
      toast.success(importMessage(result));
    },
  });

  return (
    <Card className="space-y-4 p-5">
      <div>
        <h2 className="text-lg font-semibold">Impor laporan GoFood, GrabFood & ShopeeFood</h2>
        <p className="mt-1 text-sm text-ink-soft">
          Baris CSV yang ID-nya cocok dengan pesanan online di kasir hanya memperbarui komisi (tidak dihitung dua kali).
          Transaksi yang tidak dicatat kasir ditampilkan di bawah, terpisah dari total penjualan kasir.
        </p>
      </div>
      <form className="flex flex-wrap items-end gap-3 print:hidden" onSubmit={(event) => {
        event.preventDefault();
        if (file) upload.mutate({ provider, file });
      }}>
        <label className="text-sm">Platform
          <Select value={provider} onChange={(event) => setProvider(event.target.value as Provider)} className="mt-1">
            {ONLINE_PLATFORMS.map((p) => <option key={p} value={p}>{PLATFORM_LABEL[p]}</option>)}
          </Select>
        </label>
        <label className="min-w-0 text-sm">File CSV
          <Input ref={input} type="file" accept=".csv,text/csv" required className="mt-1 max-w-full" onChange={(event) => {
            setFile(event.target.files?.[0] ?? null);
            upload.reset();
          }} />
        </label>
        <Button type="submit" loading={upload.isPending} disabled={!file}>Impor laporan ojol</Button>
        <a className="pb-2 text-sm font-semibold text-wood underline" href={`data:text/csv;charset=utf-8,${encodeURIComponent(TEMPLATE)}`} download="template-transaksi-ojol.csv">
          Unduh template CSV
        </a>
      </form>
      <p className="text-xs text-ink-soft print:hidden">
        Salin ID pesanan, tanggal transaksi (YYYY-MM-DD), penjualan kotor, dan total potongan ke template. Masukkan nominal rupiah bulat tanpa pemisah, maksimal 100 transaksi per file.
      </p>
      {upload.isError && <p role="alert" className="text-sm text-terracotta">{errorMessage(upload.error)}</p>}
      <div className="grid gap-3 sm:grid-cols-3">
        {ONLINE_PLATFORMS.map((key) => {
          const summary = data.byProvider[key];
          return (
            <StatCard key={key} label={`${PLATFORM_LABEL[key]} di luar kasir`} value={formatRupiah(summary.net)} icon={<Bike className="size-5" />}
              hint={`${summary.count} transaksi · Kotor ${formatRupiah(summary.gross)} · Potongan ${formatRupiah(summary.deductions)}`} />
          );
        })}
      </div>
      {data.sales.length === 0 ? (
        <p className="flex items-center gap-2 text-sm text-ink-faint"><ReceiptText className="size-4" /> Tidak ada transaksi impor di luar kasir pada tanggal ini.</p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[450px] text-sm">
            <thead className="border-b border-beige text-left text-ink-soft">
              <tr><th className="py-2">Platform / ID pesanan</th><th className="text-right">Kotor</th><th className="text-right">Potongan</th><th className="text-right">Bersih</th></tr>
            </thead>
            <tbody className="divide-y divide-beige">
              {data.sales.map((sale) => (
                <tr key={sale.id}>
                  <td className="py-2">{PLATFORM_LABEL[sale.provider]} · {sale.externalOrderId}</td>
                  <td className="text-right">{formatRupiah(sale.gross)}</td>
                  <td className="text-right">{formatRupiah(sale.deductions)}</td>
                  <td className="text-right font-semibold">{formatRupiah(sale.net)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  );
}
