import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { QRCodeSVG } from 'qrcode.react';
import { Check, Clock, Copy, Pencil, Plus, Printer, QrCode, RefreshCw, Timer, Trash2, Users, XCircle } from 'lucide-react';
import {
  POLL_INTERVAL,
  errorMessage,
  formatRupiah,
  formatTime,
  timeAgo,
  timeLeft,
  type CafeTable,
  type Order,
  type SessionWithBill,
  type TableSession,
} from '@honeycake/shared';
import {
  Button,
  Card,
  EmptyState,
  Field,
  Input,
  Modal,
  OrderStatusBadge,
  PageLoader,
  SessionStatusBadge,
  Switch,
  cn,
  toast,
} from '@honeycake/shared/ui';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { OrderItems } from '../components/OrderItems';
import { PageHeader } from '../components/PageHeader';
import { api } from '../lib/api';
import { useNow } from '../lib/useNow';
import { useAuthStore } from '../stores/auth';

interface QrResult {
  session: TableSession;
  token: string;
  qrUrl: string;
}

export function TablesPage() {
  const isAdmin = useAuthStore((s) => s.user?.role === 'admin');
  const now = useNow();
  const queryClient = useQueryClient();
  const [qr, setQr] = useState<QrResult | null>(null);
  const [creating, setCreating] = useState<CafeTable | null>(null);
  const [detail, setDetail] = useState<CafeTable | null>(null);
  const [editing, setEditing] = useState<CafeTable | 'new' | null>(null);

  const tables = useQuery({
    queryKey: ['tables'],
    queryFn: () => api.get<CafeTable[]>('/tables'),
    refetchInterval: POLL_INTERVAL,
  });

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['tables'] });

  const list = tables.data ?? [];
  const active = list.filter((t) => t.currentSession).length;

  return (
    <>
      <PageHeader
        title="Meja & QR Code"
        description={`${active} dari ${list.filter((t) => t.isActive).length} meja sedang terisi`}
        actions={
          isAdmin && (
            <Button icon={<Plus className="size-4" />} onClick={() => setEditing('new')}>
              Tambah meja
            </Button>
          )
        }
      />

      <div className="mb-5 flex flex-wrap gap-4 text-xs text-ink-soft">
        <Legend className="bg-paper border border-sand" label="Kosong" />
        <Legend className="bg-olive-soft" label="Aktif" />
        <Legend className="bg-honey-soft" label="Minta tagihan" />
      </div>

      {tables.isLoading ? (
        <PageLoader />
      ) : list.length === 0 ? (
        <EmptyState title="Belum ada meja" description="Tambahkan meja untuk mulai membuat sesi." />
      ) : (
        <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5">
          {list.map((table) => (
            <TableCard
              key={table.id}
              table={table}
              now={now}
              isAdmin={isAdmin}
              onCreate={() => setCreating(table)}
              onOpen={() => setDetail(table)}
              onEdit={() => setEditing(table)}
            />
          ))}
        </div>
      )}

      <CreateSessionDialog
        table={creating}
        onClose={() => setCreating(null)}
        onCreated={(result) => {
          setCreating(null);
          setQr(result);
          refresh();
        }}
      />
      <QrDialog result={qr} onClose={() => setQr(null)} />
      <SessionDrawer
        table={detail}
        isAdmin={isAdmin}
        onClose={() => setDetail(null)}
        onQr={(result) => {
          setDetail(null);
          setQr(result);
        }}
        onChanged={refresh}
      />
      {isAdmin && <TableFormDialog table={editing} onClose={() => setEditing(null)} onSaved={refresh} />}
    </>
  );
}

function Legend({ className, label }: { className: string; label: string }) {
  return (
    <span className="flex items-center gap-2">
      <span className={cn('size-3 rounded', className)} /> {label}
    </span>
  );
}

function TableCard({
  table,
  now,
  isAdmin,
  onCreate,
  onOpen,
  onEdit,
}: {
  table: CafeTable;
  now: number;
  isAdmin: boolean;
  onCreate: () => void;
  onOpen: () => void;
  onEdit: () => void;
}) {
  const session = table.currentSession;
  const billing = session?.status === 'BILL_REQUESTED';

  return (
    <Card
      className={cn(
        'group relative flex flex-col p-4 transition-shadow hover:shadow-lift',
        !table.isActive && 'opacity-50',
        session && !billing && 'border-olive-light/50 bg-olive-soft/50',
        billing && 'border-honey/40 bg-honey-soft/60',
      )}
    >
      <div className="flex items-start justify-between">
        <div>
          <p className="text-xs uppercase tracking-[0.12em] text-ink-faint">Meja</p>
          <p className="font-display text-4xl font-semibold leading-none text-wood-deep">{table.tableNumber}</p>
        </div>
        {isAdmin && (
          <button
            onClick={onEdit}
            className="rounded-lg p-2 text-ink-faint opacity-0 transition-opacity hover:bg-beige hover:text-wood group-hover:opacity-100 focus:opacity-100"
            aria-label={`Ubah meja ${table.tableNumber}`}
          >
            <Pencil className="size-4" />
          </button>
        )}
      </div>

      <p className="mt-2 flex items-center gap-1.5 text-xs text-ink-soft">
        <Users className="size-3.5" /> {table.capacity} kursi
      </p>

      <div className="mt-4 min-h-6">
        {session ? (
          <div className="flex flex-wrap items-center gap-2">
            <SessionStatusBadge status={session.status} />
            <span className="flex items-center gap-1 text-xs text-ink-soft">
              <Timer className="size-3.5" /> {timeLeft(session.expiresAt, now)}
            </span>
          </div>
        ) : (
          <span className="text-xs text-ink-faint">{table.isActive ? 'Kosong' : 'Nonaktif'}</span>
        )}
      </div>

      <div className="mt-4">
        {session ? (
          <Button variant="secondary" size="sm" block onClick={onOpen}>
            Kelola sesi
          </Button>
        ) : (
          <Button size="sm" block disabled={!table.isActive} icon={<QrCode className="size-4" />} onClick={onCreate}>
            Buat sesi
          </Button>
        )}
      </div>
    </Card>
  );
}

function CreateSessionDialog({
  table,
  onClose,
  onCreated,
}: {
  table: CafeTable | null;
  onClose: () => void;
  onCreated: (r: QrResult) => void;
}) {
  const [approval, setApproval] = useState(false);
  const create = useMutation({
    mutationFn: () => api.post<QrResult>(`/tables/${table!.id}/sessions`, { requiresFirstOrderApproval: approval }),
    onSuccess: (result) => {
      toast.success(`Sesi meja ${result.session.tableNumber} dibuat`);
      onCreated(result);
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  return (
    <ConfirmDialog
      open={!!table}
      onClose={onClose}
      title={`Buat sesi meja ${table?.tableNumber ?? ''}`}
      description="Sesi berlaku 4 jam dan dapat diperpanjang. QR Code hanya ditampilkan sekali."
      confirmLabel="Buat sesi & QR"
      loading={create.isPending}
      onConfirm={() => create.mutate()}
    >
      <label className="flex items-center justify-between gap-4 rounded-xl border border-sand bg-cream px-4 py-3">
        <span>
          <span className="block text-sm font-medium text-wood-dark">Setujui pesanan pertama</span>
          <span className="block text-xs text-ink-soft">Pesanan pertama baru masuk dapur setelah dikonfirmasi pelayan.</span>
        </span>
        <Switch checked={approval} onChange={setApproval} label="Persetujuan pesanan pertama" />
      </label>
    </ConfirmDialog>
  );
}

function QrDialog({ result, onClose }: { result: QrResult | null; onClose: () => void }) {
  const [copied, setCopied] = useState(false);
  if (!result) return null;

  const copy = async () => {
    await navigator.clipboard.writeText(result.qrUrl);
    setCopied(true);
    setTimeout(() => setCopied(false), 1500);
  };

  const print = () => {
    const svg = document.getElementById('session-qr')?.outerHTML ?? '';
    const w = window.open('', '_blank', 'width=420,height=560');
    if (!w) return;
    w.document.write(
      `<html><head><title>QR Meja ${result.session.tableNumber}</title></head><body style="font-family:Georgia,serif;text-align:center;padding:32px;color:#35251b">` +
        `<h1 style="margin:0">HoneyCake</h1><p style="margin:4px 0 24px">Meja ${result.session.tableNumber}</p>${svg}` +
        `<p style="font-family:sans-serif;font-size:13px;margin-top:20px">Pindai untuk melihat menu &amp; memesan</p></body></html>`,
    );
    w.document.close();
    w.print();
  };

  return (
    <Modal
      open
      onClose={onClose}
      title={`QR Code meja ${result.session.tableNumber}`}
      description="Tunjukkan atau cetak QR ini untuk pelanggan. Token tidak dapat ditampilkan ulang."
      size="sm"
      footer={
        <>
          <Button variant="secondary" icon={<Printer className="size-4" />} onClick={print}>
            Cetak
          </Button>
          <Button onClick={onClose}>Selesai</Button>
        </>
      }
    >
      <div className="flex flex-col items-center">
        <div className="rounded-3xl border border-sand bg-white p-5 shadow-soft">
          <QRCodeSVG id="session-qr" value={result.qrUrl} size={232} fgColor="#35251b" level="M" marginSize={1} />
        </div>
        <p className="mt-4 flex items-center gap-1.5 text-sm text-ink-soft">
          <Clock className="size-4" /> Berlaku sampai {formatTime(result.session.expiresAt)}
        </p>
        <div className="mt-4 flex w-full items-center gap-2 rounded-xl bg-cream-deep p-1.5 pl-3">
          <code className="flex-1 truncate text-xs text-ink-soft">{result.qrUrl}</code>
          <Button size="sm" variant="secondary" onClick={copy} icon={copied ? <Check className="size-4" /> : <Copy className="size-4" />}>
            {copied ? 'Tersalin' : 'Salin'}
          </Button>
        </div>
      </div>
    </Modal>
  );
}

function SessionDrawer({
  table,
  isAdmin,
  onClose,
  onQr,
  onChanged,
}: {
  table: CafeTable | null;
  isAdmin: boolean;
  onClose: () => void;
  onQr: (r: QrResult) => void;
  onChanged: () => void;
}) {
  const sessionId = table?.currentSession?.id;
  const queryClient = useQueryClient();
  const now = useNow(15_000);
  const [confirmForce, setConfirmForce] = useState(false);

  const detail = useQuery({
    queryKey: ['session', sessionId],
    enabled: !!sessionId,
    queryFn: () => api.get<SessionWithBill>(`/sessions/${sessionId}`),
    refetchInterval: POLL_INTERVAL,
  });

  const after = (message: string) => {
    toast.success(message);
    queryClient.invalidateQueries({ queryKey: ['session', sessionId] });
    onChanged();
  };

  const extend = useMutation({
    mutationFn: () => api.post(`/sessions/${sessionId}/extend`, { hours: 1 }),
    onSuccess: () => after('Sesi diperpanjang 1 jam'),
    onError: (e) => toast.error(errorMessage(e)),
  });
  const rotate = useMutation({
    mutationFn: () => api.post<QrResult>(`/sessions/${sessionId}/rotate-token`),
    onSuccess: (r) => onQr(r),
    onError: (e) => toast.error(errorMessage(e)),
  });
  const forceClose = useMutation({
    mutationFn: () => api.post(`/sessions/${sessionId}/force-close`),
    onSuccess: () => {
      setConfirmForce(false);
      after('Sesi ditutup paksa');
      onClose();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  const orderAction = useMutation({
    mutationFn: ({ order, action }: { order: Order; action: 'approve' | 'deliver' }) =>
      action === 'approve'
        ? api.patch(`/orders/${order.id}/approve`)
        : api.patch(`/orders/${order.id}/status`, { status: 'DELIVERED' }),
    onSuccess: (_, { action }) => after(action === 'approve' ? 'Pesanan disetujui' : 'Pesanan ditandai diantar'),
    onError: (e) => toast.error(errorMessage(e)),
  });

  const session = detail.data;

  return (
    <Modal
      open={!!table}
      onClose={onClose}
      size="lg"
      title={`Meja ${table?.tableNumber ?? ''}`}
      description={session && `Sesi dibuka ${formatTime(session.createdAt)} · sisa ${timeLeft(session.expiresAt, now)}`}
      footer={
        <>
          {isAdmin && (
            <Button variant="danger" icon={<XCircle className="size-4" />} onClick={() => setConfirmForce(true)}>
              Tutup paksa
            </Button>
          )}
          <Button
            variant="secondary"
            icon={<RefreshCw className="size-4" />}
            loading={rotate.isPending}
            disabled={session?.status !== 'ACTIVE' && session?.status !== 'BILL_REQUESTED'}
            onClick={() => rotate.mutate()}
          >
            QR baru
          </Button>
          <Button variant="secondary" icon={<Timer className="size-4" />} loading={extend.isPending} onClick={() => extend.mutate()}>
            Perpanjang 1 jam
          </Button>
        </>
      }
    >
      {!session ? (
        <PageLoader />
      ) : (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-3 rounded-xl bg-cream px-4 py-3">
            <SessionStatusBadge status={session.status} />
            <span className="text-sm text-ink-soft">{session.orders.length} pesanan</span>
            <span className="ml-auto font-display text-lg font-semibold text-wood-deep">{formatRupiah(session.total)}</span>
          </div>

          {session.orders.length === 0 && <p className="py-6 text-center text-sm text-ink-faint">Belum ada pesanan.</p>}

          {session.orders.map((order) => (
            <div key={order.id} className="rounded-xl border border-beige p-4">
              <div className="mb-3 flex items-center justify-between gap-3">
                <span className="text-xs text-ink-faint">{timeAgo(order.createdAt, now)}</span>
                <div className="flex items-center gap-2">
                  {order.needsApproval && order.orderStatus === 'PENDING' && (
                    <Button
                      size="sm"
                      variant="olive"
                      loading={orderAction.isPending}
                      onClick={() => orderAction.mutate({ order, action: 'approve' })}
                    >
                      Setujui
                    </Button>
                  )}
                  {order.orderStatus === 'READY' && (
                    <Button size="sm" variant="olive" onClick={() => orderAction.mutate({ order, action: 'deliver' })}>
                      Tandai diantar
                    </Button>
                  )}
                  <OrderStatusBadge status={order.orderStatus} />
                </div>
              </div>
              <OrderItems items={order.orderItems} showPrice />
            </div>
          ))}
        </div>
      )}

      <ConfirmDialog
        open={confirmForce}
        onClose={() => setConfirmForce(false)}
        title="Tutup sesi secara paksa?"
        description="Sesi dan meja akan ditutup tanpa mencatat pembayaran manual. Jika Midtrans mengonfirmasi transaksi tertunda setelahnya, sistem tetap akan mencatatnya."
        confirmLabel="Tutup paksa"
        tone="danger"
        loading={forceClose.isPending}
        onConfirm={() => forceClose.mutate()}
      />
    </Modal>
  );
}

function TableFormDialog({
  table,
  onClose,
  onSaved,
}: {
  table: CafeTable | 'new' | null;
  onClose: () => void;
  onSaved: () => void;
}) {
  const isNew = table === 'new';
  const current = table && table !== 'new' ? table : null;
  const [form, setForm] = useState({ tableNumber: '', capacity: '4', isActive: true });
  const [lastKey, setLastKey] = useState<string | null>(null);
  const [confirmDelete, setConfirmDelete] = useState(false);

  const key = table ? (isNew ? 'new' : current!.id) : null;
  if (key !== lastKey) {
    setLastKey(key);
    setForm({
      tableNumber: current ? String(current.tableNumber) : '',
      capacity: current ? String(current.capacity) : '4',
      isActive: current?.isActive ?? true,
    });
  }

  const save = useMutation({
    mutationFn: () => {
      const body = { tableNumber: Number(form.tableNumber), capacity: Number(form.capacity), isActive: form.isActive };
      return isNew ? api.post('/tables', body) : api.put(`/tables/${current!.id}`, body);
    },
    onSuccess: () => {
      toast.success(isNew ? 'Meja ditambahkan' : 'Meja diperbarui');
      onSaved();
      onClose();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  const remove = useMutation({
    mutationFn: () => api.del(`/tables/${current!.id}`),
    onSuccess: () => {
      toast.success('Meja dihapus');
      setConfirmDelete(false);
      onSaved();
      onClose();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  return (
    <Modal
      open={!!table}
      onClose={onClose}
      size="sm"
      title={isNew ? 'Tambah meja' : `Ubah meja ${current?.tableNumber}`}
      footer={
        <>
          {!isNew && (
            <Button variant="danger" icon={<Trash2 className="size-4" />} onClick={() => setConfirmDelete(true)} className="mr-auto">
              Hapus
            </Button>
          )}
          <Button variant="secondary" onClick={onClose}>
            Batal
          </Button>
          <Button loading={save.isPending} disabled={!form.tableNumber || !form.capacity} onClick={() => save.mutate()}>
            Simpan
          </Button>
        </>
      }
    >
      <div className="grid grid-cols-2 gap-4">
        <Field label="Nomor meja">
          <Input type="number" min={1} value={form.tableNumber} onChange={(e) => setForm({ ...form, tableNumber: e.target.value })} />
        </Field>
        <Field label="Kapasitas">
          <Input type="number" min={1} value={form.capacity} onChange={(e) => setForm({ ...form, capacity: e.target.value })} />
        </Field>
      </div>
      <label className="mt-4 flex items-center justify-between rounded-xl bg-cream px-4 py-3 text-sm text-wood-dark">
        Meja aktif
        <Switch checked={form.isActive} onChange={(v) => setForm({ ...form, isActive: v })} label="Meja aktif" />
      </label>

      <ConfirmDialog
        open={confirmDelete}
        onClose={() => setConfirmDelete(false)}
        title="Hapus meja ini?"
        description="Meja akan disembunyikan (soft delete). Meja dengan sesi berjalan tidak dapat dihapus."
        confirmLabel="Hapus meja"
        tone="danger"
        loading={remove.isPending}
        onConfirm={() => remove.mutate()}
      />
    </Modal>
  );
}
