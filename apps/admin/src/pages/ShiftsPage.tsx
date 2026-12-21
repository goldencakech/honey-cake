import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PAYMENT_METHOD_LABEL, POLL_INTERVAL, SHIFT_PERIOD_LABEL as PERIOD_LABEL, errorMessage, formatDate, formatRupiah, serviceLabel, type CashierShift, type ExpenseMethod, type Payment, type ShiftExpense, type ShiftPeriod } from '@honeycake/shared';
import { Button, Card, Input, PageLoader, Select, toast } from '@honeycake/shared/ui';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { PageHeader } from '../components/PageHeader';
import { api } from '../lib/api';
import { useAuthStore } from '../stores/auth';

interface ShiftDetails {
  shift: CashierShift;
  expenses: ShiftExpense[];
  payments: Payment[];
}

export function ShiftsPage() {
  const user = useAuthStore((state) => state.user);
  const queryClient = useQueryClient();
  const [selected, setSelected] = useState<string | null>(null);
  const [voiding, setVoiding] = useState<Payment | null>(null);
  const voidOrder = useMutation({
    mutationFn: (payment: Payment) => api.post(`/cashier/orders/${payment.sessionId}/void`, {}),
    onSuccess: (_, payment) => {
      setVoiding(null);
      queryClient.invalidateQueries({ queryKey: ['shifts'] });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
      queryClient.invalidateQueries({ queryKey: ['dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['reports'] });
      toast.success(`Pesanan online dibatalkan · ${serviceLabel(payment)}`);
    },
    onError: (error) => {
      setVoiding(null);
      toast.error(errorMessage(error));
    },
  });
  const active = useQuery({
    queryKey: ['shifts', 'current'],
    queryFn: () => api.get<CashierShift | null>('/shifts/current'),
    refetchInterval: POLL_INTERVAL,
  });
  const history = useQuery({
    queryKey: ['shifts', 'history'],
    queryFn: () => api.get<CashierShift[]>('/shifts'),
    refetchInterval: POLL_INTERVAL,
  });
  const id = selected ?? active.data?.id ?? null;
  const details = useQuery({
    queryKey: ['shifts', 'details', id],
    enabled: id !== null,
    queryFn: () => api.get<ShiftDetails>(`/shifts/${id}`),
    refetchInterval: POLL_INTERVAL,
  });
  const shift = details.data?.shift;
  const previous = history.data?.find((row) => row.status === 'CLOSED');
  const ownShift = shift && shift.openedBy === user?.id;
  const canClose = shift && (ownShift || user?.role === 'admin');

  return (
    <>
      <PageHeader title="Shift Kasir" description="Catat kas awal, penjualan, pengeluaran, dan kas aktual saat serah terima. Kas yang diharapkan hanya menghitung pembayaran tunai." />
      {active.isLoading ? <PageLoader /> : active.isError ? (
        <p role="alert" className="text-sm text-terracotta">{errorMessage(active.error)}</p>
      ) : !active.data ? <OpenShift previous={previous} onOpened={(opened) => setSelected(opened.id)} /> : (
        <Card className="flex flex-wrap items-center justify-between gap-3 p-5">
          <p className="text-sm"><strong>Shift {PERIOD_LABEL[active.data.period]} aktif</strong> · {active.data.openedByName}</p>
          <Button size="sm" variant="secondary" onClick={() => setSelected(active.data!.id)}>Lihat shift aktif</Button>
        </Card>
      )}

      <div className="my-5 max-w-sm">
        <label className="block text-sm font-semibold">
          Riwayat shift
          <Select value={selected ?? ''} onChange={(event) => setSelected(event.target.value || null)} className="mt-1">
            <option value="">Shift aktif</option>
            {history.data?.map((row) => (
              <option key={row.id} value={row.id}>
                {PERIOD_LABEL[row.period]} · {formatDate(row.openedAt, true)} · {row.openedByName} · {row.status === 'OPEN' ? 'Aktif' : 'Ditutup'}
              </option>
            ))}
          </Select>
        </label>
        {history.isError && <p role="alert" className="mt-2 text-sm text-terracotta">{errorMessage(history.error)}</p>}
      </div>

      {details.isError && <p role="alert" className="text-sm text-terracotta">{errorMessage(details.error)}</p>}
      {id && details.isLoading && <PageLoader />}
      {shift && details.data && (
        <div className="space-y-5">
          <ShiftSummary shift={shift} />
          {shift.status === 'OPEN' && (ownShift || canClose) && (
            <div className="grid gap-5 xl:grid-cols-2">
              {ownShift && <AddExpense key={`expense-${shift.id}`} shift={shift} />}
              {canClose && <CloseShift key={`close-${shift.id}`} shift={shift} onClosed={(closed) => setSelected(closed.id)} />}
            </div>
          )}
          <div className="grid gap-5 lg:grid-cols-2">
            <Card className="p-5">
              <h2 className="mb-3 text-lg font-semibold">Pembayaran</h2>
              {details.data.payments.length === 0 && <p className="text-sm text-ink-faint">Belum ada pembayaran.</p>}
              <ul className="divide-y divide-beige">
                {details.data.payments.map((payment) => (
                  <li key={payment.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                    <span>{serviceLabel(payment)} · {PAYMENT_METHOD_LABEL[payment.method]} · {formatDate(payment.paidAt, true)}</span>
                    <span className="flex shrink-0 items-center gap-2">
                      <strong>{formatRupiah(payment.totalAmount)}</strong>
                      {payment.channel === 'ONLINE' && shift.status === 'OPEN' && canClose && (
                        <Button size="sm" variant="danger" onClick={() => setVoiding(payment)}>
                          Void
                        </Button>
                      )}
                    </span>
                  </li>
                ))}
              </ul>
            </Card>
            <Card className="p-5">
              <h2 className="mb-3 text-lg font-semibold">Pengeluaran</h2>
              {details.data.expenses.length === 0 && <p className="text-sm text-ink-faint">Belum ada pengeluaran.</p>}
              <ul className="divide-y divide-beige">
                {details.data.expenses.map((expense) => (
                  <li key={expense.id} className="flex justify-between gap-3 py-2 text-sm">
                    <span className="min-w-0 break-words">{expense.description} · {expense.method === 'CASH' ? 'Tunai' : 'Non-tunai'} · {formatDate(expense.createdAt, true)}</span>
                    <strong className="shrink-0">{formatRupiah(expense.amount)}</strong>
                  </li>
                ))}
              </ul>
            </Card>
          </div>
        </div>
      )}
      <ConfirmDialog
        open={!!voiding}
        onClose={() => setVoiding(null)}
        title={voiding ? `Void pesanan online · ${serviceLabel(voiding)}?` : 'Void pesanan online?'}
        description="Pembayaran platform, laporan harian, dan ringkasan shift akan dibalik, serta pesanan di dapur dibatalkan (selama belum diserahkan ke driver)."
        confirmLabel="Void pesanan"
        tone="danger"
        loading={voidOrder.isPending}
        onConfirm={() => voiding && voidOrder.mutate(voiding)}
      />
    </>
  );
}

function ShiftSummary({ shift }: { shift: CashierShift }) {
  const nonCash = shift.sales.E_WALLET + shift.sales.M_BANKING;
  const rows: [string, number][] = [
    ['Kas awal', shift.openingCash],
    ['Pendapatan tunai', shift.sales.CASH],
    ['Pendapatan non-tunai', nonCash],
    // Pesanan online diselesaikan platform: tampil di ringkasan, tidak masuk kas laci.
    ['Pesanan online (via platform)', shift.sales.PLATFORM ?? 0],
    ['Pengeluaran tunai', shift.cashExpenses],
    ['Pengeluaran non-tunai', shift.nonCashExpenses],
    ['Kas yang diharapkan', shift.expectedCash],
  ];
  if (shift.actualCash !== null) rows.push(['Kas aktual', shift.actualCash]);
  if (shift.difference !== null) rows.push(['Selisih kas', shift.difference]);

  return (
    <Card className="p-5">
      <h2 className="text-lg font-semibold">Shift {PERIOD_LABEL[shift.period]} · {shift.status === 'OPEN' ? 'Aktif' : 'Ditutup'}</h2>
      <p className="mt-1 text-sm text-ink-soft">Dibuka {shift.openedByName} · {formatDate(shift.openedAt, true)}</p>
      {shift.closedAt && <p className="text-sm text-ink-soft">Ditutup {shift.closedByName} · {formatDate(shift.closedAt, true)}</p>}
      <dl className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {rows.map(([label, amount]) => (
          <div key={label} className="rounded-xl bg-cream p-3">
            <dt className="text-xs text-ink-soft">{label}</dt>
            <dd className="font-semibold">{formatRupiah(amount)}</dd>
          </div>
        ))}
      </dl>
      {shift.previousActualCash != null && shift.handoverDifference != null && (
        <p className="mt-4 text-sm text-ink-soft">Kas akhir shift sebelumnya {formatRupiah(shift.previousActualCash)} · Selisih serah terima {formatRupiah(shift.handoverDifference)}</p>
      )}
      {shift.openingNote && <p className="mt-2 break-words text-sm text-ink-soft">Catatan pembukaan · {shift.openingNote}</p>}
      {shift.closingNote && <p className="mt-4 break-words text-sm text-ink-soft">Catatan penutupan · {shift.closingNote}</p>}
    </Card>
  );
}

function OpenShift({ previous, onOpened }: { previous?: CashierShift; onOpened: (shift: CashierShift) => void }) {
  const [period, setPeriod] = useState<ShiftPeriod>('MORNING');
  const [cash, setCash] = useState('');
  const [note, setNote] = useState('');
  const queryClient = useQueryClient();
  const previousCash = previous?.actualCash ?? null;
  const needsNote = previousCash !== null && cash !== '' && Number(cash) !== previousCash;
  const open = useMutation({
    mutationFn: () => api.post<CashierShift>('/shifts', { period, openingCash: Number(cash), note }),
    onSuccess: (shift) => {
      onOpened(shift);
      queryClient.invalidateQueries({ queryKey: ['shifts'] });
      toast.success('Shift dibuka');
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  return (
    <Card className="p-5">
      <h2 className="mb-3 text-lg font-semibold">Buka shift</h2>
      {previousCash !== null && <p className="mb-3 text-sm text-ink-soft">Kas akhir shift sebelumnya {formatRupiah(previousCash)}.</p>}
      <form className="flex flex-wrap items-end gap-3" onSubmit={(event) => { event.preventDefault(); open.mutate(); }}>
        <label className="text-sm">Shift
          <Select value={period} onChange={(event) => setPeriod(event.target.value as ShiftPeriod)} className="mt-1">
            <option value="MORNING">Pagi</option>
            <option value="NIGHT">Malam</option>
          </Select>
        </label>
        <label className="text-sm">Kas awal (Rp)
          <Input className="mt-1" type="number" min={0} step={1} required value={cash} onChange={(event) => setCash(event.target.value)} />
        </label>
        <label className="text-sm">{needsNote ? 'Jelaskan selisih serah terima' : 'Catatan pembukaan (opsional)'}
          <Input className="mt-1" maxLength={500} required={needsNote} value={note} onChange={(event) => setNote(event.target.value)} />
        </label>
        <Button type="submit" loading={open.isPending}>Buka shift</Button>
      </form>
    </Card>
  );
}

function AddExpense({ shift }: { shift: CashierShift }) {
  const [description, setDescription] = useState('');
  const [amount, setAmount] = useState('');
  const [method, setMethod] = useState<ExpenseMethod>('CASH');
  const [requestId, setRequestId] = useState(() => crypto.randomUUID());
  const queryClient = useQueryClient();
  const save = useMutation({
    mutationFn: () => api.post(`/shifts/${shift.id}/expenses`, { requestId, description, amount: Number(amount), method }),
    onSuccess: () => {
      setDescription('');
      setAmount('');
      setRequestId(crypto.randomUUID());
      queryClient.invalidateQueries({ queryKey: ['shifts'] });
      toast.success('Pengeluaran dicatat');
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  return (
    <Card className="p-5">
      <h2 className="mb-3 text-lg font-semibold">Catat pengeluaran</h2>
      <form className="grid gap-3" onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
        <label className="text-sm">Keterangan
          <Input className="mt-1" required maxLength={240} value={description} onChange={(event) => setDescription(event.target.value)} />
        </label>
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="text-sm">Jumlah (Rp)
            <Input className="mt-1" type="number" min={1} step={1} required value={amount} onChange={(event) => setAmount(event.target.value)} />
          </label>
          <label className="text-sm">Metode pengeluaran
            <Select value={method} onChange={(event) => setMethod(event.target.value as ExpenseMethod)} className="mt-1">
              <option value="CASH">Tunai</option>
              <option value="NON_CASH">Non-tunai</option>
            </Select>
          </label>
        </div>
        <Button type="submit" variant="secondary" loading={save.isPending} className="justify-self-start">Simpan pengeluaran</Button>
      </form>
    </Card>
  );
}

function CloseShift({ shift, onClosed }: { shift: CashierShift; onClosed: (shift: CashierShift) => void }) {
  const [cash, setCash] = useState('');
  const [note, setNote] = useState('');
  const queryClient = useQueryClient();
  const difference = cash === '' ? null : Number(cash) - shift.expectedCash;
  const close = useMutation({
    mutationFn: () => api.post<CashierShift>(`/shifts/${shift.id}/close`, { actualCash: Number(cash), note }),
    onSuccess: (closed) => {
      onClosed(closed);
      queryClient.invalidateQueries({ queryKey: ['shifts'] });
      toast.success('Shift ditutup');
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  return (
    <Card className="p-5">
      <h2 className="mb-3 text-lg font-semibold">Tutup shift</h2>
      <form className="grid gap-3" onSubmit={(event) => { event.preventDefault(); close.mutate(); }}>
        <label className="text-sm">Kas aktual di laci (Rp)
          <Input className="mt-1" type="number" min={0} step={1} required value={cash} onChange={(event) => setCash(event.target.value)} />
        </label>
        {difference !== null && <p className="text-sm">Selisih kas · {formatRupiah(difference)}</p>}
        <label className="text-sm">{difference ? 'Jelaskan selisih kas' : 'Catatan penutupan (opsional)'}
          <Input className="mt-1" maxLength={500} required={!!difference} value={note} onChange={(event) => setNote(event.target.value)} />
        </label>
        <Button type="submit" loading={close.isPending} className="justify-self-start">Tutup shift</Button>
      </form>
    </Card>
  );
}
