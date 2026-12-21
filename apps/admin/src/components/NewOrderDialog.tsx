import { useMemo, useState, type FormEvent } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Bike, Minus, Package, Plus, Search, Trash2 } from 'lucide-react';
import {
  ONLINE_PLATFORMS,
  PLATFORM_LABEL,
  errorMessage,
  formatRupiah,
  type CashierOrderInput,
  type CashierOrderResult,
  type Menu,
  type OnlinePlatform,
} from '@honeycake/shared';
import { Button, Field, IconButton, Input, Modal, Select, cn } from '@honeycake/shared/ui';
import { ConfirmDialog } from './ConfirmDialog';
import { api } from '../lib/api';

export type NewOrderType = CashierOrderInput['type'];

export interface Line {
  key: string;
  menu: Menu;
  quantity: number;
  variants: Record<string, string>;
  notes?: string;
}

function defaultVariants(menu: Menu): Record<string, string> {
  return Object.fromEntries(menu.variants.filter((g) => g.options.length > 0).map((g) => [g.name, g.options[0].label]));
}

function linePrice(line: Line): number {
  const extra = line.menu.variants.reduce((sum, group) => {
    const option = group.options.find((o) => o.label === line.variants[group.name]);
    return sum + (option?.extraPrice ?? 0);
  }, 0);
  return (line.menu.price + extra) * line.quantity;
}

/** Menyusun body POST /cashier/orders dari isi form. */
export function buildCashierOrder(
  type: NewOrderType,
  lines: Line[],
  fields: { customerName: string; platform: OnlinePlatform; externalOrderId: string; commission: string; shiftId?: string },
): CashierOrderInput {
  const items = lines.map((l) => ({
    menuId: l.menu.id,
    quantity: l.quantity,
    variants: Object.entries(l.variants).map(([name, label]) => ({ name, label })),
    ...((l.notes ?? '').trim() ? { notes: (l.notes ?? '').trim() } : {}),
  }));
  const customerName = fields.customerName.trim() || undefined;
  if (type === 'TAKEAWAY') return { type, customerName, items };
  return {
    type,
    customerName,
    platform: fields.platform,
    externalOrderId: fields.externalOrderId.trim().toUpperCase(),
    commission: fields.commission === '' ? undefined : Number(fields.commission),
    shiftId: fields.shiftId,
    items,
  };
}

/**
 * Form "Pesanan Baru" kasir: bungkus (dibayar di kasir) atau pesanan aplikasi
 * online (lunas via platform). Keduanya langsung masuk antrean dapur.
 */
export function NewOrderDialog({
  open,
  onClose,
  onCreated,
  shiftId,
}: {
  open: boolean;
  onClose: () => void;
  onCreated: (result: CashierOrderResult) => void;
  /** Shift aktif milik kasir; pesanan online langsung tercatat lunas di shift ini. */
  shiftId: string | null;
}) {
  const [type, setType] = useState<NewOrderType>('TAKEAWAY');
  const [lines, setLines] = useState<Line[]>([]);
  const [search, setSearch] = useState('');
  const [customerName, setCustomerName] = useState('');
  const [platform, setPlatform] = useState<OnlinePlatform>('GOFOOD');
  const [externalOrderId, setExternalOrderId] = useState('');
  const [commission, setCommission] = useState('');
  const [confirmOnline, setConfirmOnline] = useState(false);

  const menus = useQuery({
    queryKey: ['menus', 'cashier'],
    queryFn: () => api.page<Menu>('/menus', { isAvailable: true, limit: 100 }),
    enabled: open,
  });
  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    return (menus.data?.items ?? []).filter((m) => m.name.toLowerCase().includes(q));
  }, [menus.data, search]);
  const total = lines.reduce((sum, l) => sum + linePrice(l), 0);

  const create = useMutation({
    mutationFn: (body: CashierOrderInput) => api.post<CashierOrderResult>('/cashier/orders', body),
    onSuccess: (result) => {
      reset();
      onCreated(result);
    },
    onError: () => setConfirmOnline(false),
  });

  const reset = () => {
    setType('TAKEAWAY');
    setPlatform('GOFOOD');
    setLines([]);
    setSearch('');
    setCustomerName('');
    setExternalOrderId('');
    setCommission('');
    setConfirmOnline(false);
    create.reset();
  };

  const handleClose = () => {
    reset();
    onClose();
  };

  const add = (menu: Menu) =>
    setLines((prev) => {
      const variants = defaultVariants(menu);
      const existing = prev.find((l) => l.menu.id === menu.id && JSON.stringify(l.variants) === JSON.stringify(variants) && !(l.notes ?? ''));
      if (existing) return prev.map((l) => (l === existing ? { ...l, quantity: Math.min(50, l.quantity + 1) } : l));
      return [...prev, { key: `${menu.id}-${Date.now()}`, menu, quantity: 1, variants, notes: '' }];
    });
  const update = (key: string, change: Partial<Line>) =>
    setLines((prev) => prev.map((l) => (l.key === key ? { ...l, ...change } : l)).filter((l) => l.quantity > 0));

  const onlineBlocked = type === 'ONLINE' && !shiftId;
  const doSubmit = () =>
    create.mutate(buildCashierOrder(type, lines, { customerName, platform, externalOrderId, commission, shiftId: shiftId ?? undefined }));
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (lines.length === 0 || onlineBlocked) return;
    if (type === 'ONLINE') {
      setConfirmOnline(true);
      return;
    }
    doSubmit();
  };

  return (
    <>
    <Modal
      open={open}
      onClose={handleClose}
      size="lg"
      title="Pesanan Baru"
      description="Pesanan tanpa meja langsung masuk dapur tanpa persetujuan."
      footer={
        <>
          <span className="mr-auto self-center text-sm text-ink-soft">
            Total <strong className="text-wood-deep">{formatRupiah(total)}</strong>
          </span>
          <Button variant="secondary" onClick={handleClose}>Batal</Button>
          <Button type="submit" form="new-order-form" loading={create.isPending} disabled={lines.length === 0 || onlineBlocked}>
            {type === 'ONLINE' ? 'Simpan & tandai lunas' : 'Kirim ke dapur'}
          </Button>
        </>
      }
    >
      <form id="new-order-form" className="space-y-5" onSubmit={submit}>
        <div role="radiogroup" aria-label="Tipe pesanan" className="grid grid-cols-2 gap-2">
          {([
            ['TAKEAWAY', 'Bungkus', 'Dibayar di kasir', Package],
            ['ONLINE', 'Online', 'GoFood · GrabFood · ShopeeFood', Bike],
          ] as const).map(([value, label, hint, Icon]) => (
            <button
              key={value}
              type="button"
              role="radio"
              aria-checked={type === value}
              onClick={() => { setType(value); create.reset(); }}
              className={cn(
                'flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-left transition-colors',
                type === value ? 'border-olive bg-olive-soft text-olive-dark' : 'border-sand text-ink-soft hover:bg-cream',
              )}
            >
              <Icon className="size-5 shrink-0" />
              <span>
                <span className="block text-sm font-semibold">{label}</span>
                <span className="block text-xs">{hint}</span>
              </span>
            </button>
          ))}
        </div>

        <div className="grid gap-3 sm:grid-cols-2">
          {type === 'ONLINE' && (
            <>
              <Field label="Platform" htmlFor="order-platform">
                <Select id="order-platform" value={platform} onChange={(e) => setPlatform(e.target.value as OnlinePlatform)}>
                  {ONLINE_PLATFORMS.map((p) => <option key={p} value={p}>{PLATFORM_LABEL[p]}</option>)}
                </Select>
              </Field>
              <Field label="ID pesanan aplikasi" htmlFor="order-external-id" hint="Salin dari aplikasi merchant, mis. #F-123456.">
                <Input id="order-external-id" required maxLength={120} pattern="\s*[A-Za-z0-9_.:#\/\-]+\s*" value={externalOrderId}
                  onChange={(e) => setExternalOrderId(e.target.value)} />
              </Field>
              <Field label="Komisi platform (Rp, opsional)" htmlFor="order-commission" hint="Kosongkan bila belum tahu; bisa dilengkapi lewat impor CSV.">
                <Input id="order-commission" type="number" min={0} step={1} value={commission} onChange={(e) => setCommission(e.target.value)} />
              </Field>
            </>
          )}
          <Field label="Nama pelanggan (opsional)" htmlFor="order-customer">
            <Input id="order-customer" maxLength={60} value={customerName} onChange={(e) => setCustomerName(e.target.value)} />
          </Field>
        </div>

        {onlineBlocked && (
          <p role="alert" className="rounded-xl bg-honey-soft px-3 py-2 text-sm text-wood-dark">
            Buka shift kasir Anda terlebih dahulu. Pesanan online langsung dicatat lunas di shift aktif.
          </p>
        )}

        <div className="grid gap-4 md:grid-cols-2">
          <div>
            <Input leading={<Search className="size-4" />} placeholder="Cari menu" aria-label="Cari menu" value={search}
              onChange={(e) => setSearch(e.target.value)} />
            <ul className="mt-2 max-h-64 divide-y divide-beige overflow-y-auto rounded-xl border border-beige">
              {menus.isLoading && <li className="p-3 text-sm text-ink-faint">Memuat menu…</li>}
              {menus.isError && <li role="alert" className="p-3 text-sm text-terracotta">{errorMessage(menus.error)}</li>}
              {!menus.isLoading && filtered.length === 0 && <li className="p-3 text-sm text-ink-faint">Menu tidak ditemukan.</li>}
              {filtered.map((m) => (
                <li key={m.id}>
                  <button type="button" onClick={() => add(m)}
                    className="flex w-full cursor-pointer items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-cream">
                    <span className="font-medium text-ink">{m.name}</span>
                    <span className="flex items-center gap-2 text-ink-soft">{formatRupiah(m.price)}<Plus className="size-4" /></span>
                  </button>
                </li>
              ))}
            </ul>
          </div>

          <div>
            <p className="mb-2 text-sm font-semibold text-wood-dark">Item pesanan</p>
            {lines.length === 0 ? (
              <p className="rounded-xl border border-dashed border-sand p-4 text-center text-sm text-ink-faint">Pilih menu di sebelah kiri.</p>
            ) : (
              <ul className="space-y-2">
                {lines.map((line) => (
                  <li key={line.key} className="rounded-xl border border-beige p-3">
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-sm font-medium text-ink">{line.menu.name}</span>
                      <span className="text-sm text-ink-soft">{formatRupiah(linePrice(line))}</span>
                    </div>
                    {line.menu.variants.filter((g) => g.options.length > 0).map((group) => (
                      <Select key={group.name} aria-label={`${group.name} ${line.menu.name}`} className="mt-2 h-9"
                        value={line.variants[group.name]}
                        onChange={(e) => update(line.key, { variants: { ...line.variants, [group.name]: e.target.value } })}>
                        {group.options.map((o) => (
                          <option key={o.label} value={o.label}>
                            {group.name}: {o.label}{o.extraPrice ? ` (+${formatRupiah(o.extraPrice)})` : ''}
                          </option>
                        ))}
                      </Select>
                    ))}
                    <Input
                      aria-label={`Catatan ${line.menu.name}`}
                      placeholder="Catatan item (opsional, mis. less ice)"
                      maxLength={200}
                      className="mt-2 h-9 text-xs"
                      value={line.notes ?? ''}
                      onChange={(e) => update(line.key, { notes: e.target.value })}
                    />
                    <div className="mt-2 flex items-center gap-2">
                      <IconButton label={`Kurangi ${line.menu.name}`} className="size-8" onClick={() => update(line.key, { quantity: line.quantity - 1 })}>
                        <Minus className="size-4" />
                      </IconButton>
                      <span aria-label={`Jumlah ${line.menu.name}`} className="w-6 text-center text-sm font-semibold">{line.quantity}</span>
                      <IconButton label={`Tambah ${line.menu.name}`} className="size-8" onClick={() => update(line.key, { quantity: Math.min(50, line.quantity + 1) })}>
                        <Plus className="size-4" />
                      </IconButton>
                      <IconButton label={`Hapus ${line.menu.name}`} className="ml-auto size-8 text-terracotta" onClick={() => update(line.key, { quantity: 0 })}>
                        <Trash2 className="size-4" />
                      </IconButton>
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </div>

        {create.isError && <p role="alert" className="text-sm text-terracotta">{errorMessage(create.error)}</p>}
      </form>
    </Modal>
    <ConfirmDialog
      open={confirmOnline}
      onClose={() => setConfirmOnline(false)}
      title={`Simpan pesanan ${PLATFORM_LABEL[platform]}?`}
      description={`ID ${externalOrderId.trim().toUpperCase()} · ${formatRupiah(total)}. Pesanan langsung masuk dapur dan tercatat lunas via platform di shift aktif.`}
      confirmLabel="Ya, simpan & tandai lunas"
      tone="olive"
      loading={create.isPending}
      onConfirm={doSubmit}
    />
    </>
  );
}
