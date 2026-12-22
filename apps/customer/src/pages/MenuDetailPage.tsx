import { useMemo, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';
import { ApiError, formatRupiah, type SelectedVariant } from '@honeycake/shared';
import { Button, EmptyState, Field, IconButton, LoadError, MenuThumb, PageLoader, Textarea, cn, toast } from '@honeycake/shared/ui';
import { QuantityStepper } from '../components/QuantityStepper';
import { StickyFooter } from '../components/StickyFooter';
import { useMenu } from '../lib/hooks';
import { useCartStore } from '../stores/cart';
import { useSessionStore } from '../stores/session';

export function MenuDetailPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const { data: menu, isLoading, isFetching, error, refetch } = useMenu(id);
  const session = useSessionStore((s) => s.session);
  const add = useCartStore((s) => s.add);

  const [choices, setChoices] = useState<Record<string, string>>({});
  const [quantity, setQuantity] = useState(1);
  const [notes, setNotes] = useState('');

  const selected: SelectedVariant[] = useMemo(() => {
    if (!menu) return [];
    return menu.variants
      .filter((g) => g.options.length > 0)
      .map((g) => {
        const option = g.options.find((o) => o.label === choices[g.name]) ?? g.options[0];
        return { name: g.name, label: option.label, extraPrice: option.extraPrice };
      });
  }, [menu, choices]);

  if (isLoading) return <PageLoader />;
  if (!menu && !(error instanceof ApiError && error.status === 404)) {
    return <LoadError title="Gagal memuat menu" error={error} retrying={isFetching} onRetry={() => refetch()} />;
  }
  if (!menu) {
    return <EmptyState title="Menu tidak ditemukan" action={<Button onClick={() => navigate('/menu')}>Kembali ke menu</Button>} />;
  }

  const unit = menu.price + selected.reduce((sum, v) => sum + v.extraPrice, 0);
  const locked = session?.status !== 'ACTIVE';

  const handleAdd = () => {
    if (!session) return;
    add(session.id, {
      menuId: menu.id,
      name: menu.name,
      basePrice: menu.price,
      variants: selected,
      quantity,
      notes,
      imageUrl: menu.imageUrl,
    });
    toast.success(`${quantity}× ${menu.name} masuk keranjang`);
    navigate('/menu');
  };

  return (
    <div className="pb-24">
      <div className="relative">
        <MenuThumb name={menu.name} imageUrl={menu.imageUrl} className="h-60 w-full" iconClassName="size-16" />
        <IconButton
          label="Kembali"
          onClick={() => navigate(-1)}
          className="absolute left-4 top-4 bg-paper/90 shadow-soft backdrop-blur hover:bg-paper"
        >
          <ArrowLeft className="size-5" />
        </IconButton>
      </div>

      <div className="relative -mt-6 rounded-t-3xl bg-cream px-5 pt-6">
        <div className="flex items-start justify-between gap-4">
          <h1 className="text-2xl font-semibold leading-tight">{menu.name}</h1>
          <span className="shrink-0 pt-1 font-display text-lg font-semibold text-wood">{formatRupiah(menu.price)}</span>
        </div>
        {menu.description && <p className="mt-2 text-sm leading-relaxed text-ink-soft">{menu.description}</p>}
        {!menu.isAvailable && (
          <p className="mt-4 rounded-xl bg-terracotta-soft px-4 py-3 text-sm text-terracotta">Menu ini sedang habis.</p>
        )}

        {menu.variants.map((group) => (
          <fieldset key={group.name} className="mt-6">
            <legend className="mb-3 text-sm font-semibold text-wood-dark">{group.name}</legend>
            <div className="flex flex-wrap gap-2">
              {group.options.map((option) => {
                const active = (choices[group.name] ?? group.options[0]?.label) === option.label;
                return (
                  <button
                    key={option.label}
                    type="button"
                    aria-pressed={active}
                    onClick={() => setChoices((c) => ({ ...c, [group.name]: option.label }))}
                    className={cn(
                      'min-h-11 cursor-pointer rounded-xl border px-4 text-sm transition-colors',
                      active
                        ? 'border-olive bg-olive-soft font-medium text-olive-dark'
                        : 'border-sand bg-paper text-ink-soft hover:border-wood-light/50',
                    )}
                  >
                    {option.label}
                    {option.extraPrice > 0 && <span className="ml-1.5 text-xs opacity-80">+{formatRupiah(option.extraPrice)}</span>}
                  </button>
                );
              })}
            </div>
          </fieldset>
        ))}

        <Field label="Catatan (opsional)" className="mt-6" hint={`${notes.length}/200`}>
          <Textarea
            value={notes}
            maxLength={200}
            onChange={(e) => setNotes(e.target.value)}
            placeholder="Mis. tanpa es, potong dua bagian"
          />
        </Field>

        <div className="mt-6 flex items-center justify-between">
          <span className="text-sm font-semibold text-wood-dark">Jumlah</span>
          <QuantityStepper value={quantity} onChange={setQuantity} />
        </div>
      </div>

      <StickyFooter>
        <Button size="lg" block onClick={handleAdd} disabled={!menu.isAvailable || locked}>
          {locked ? 'Pemesanan dikunci' : `Tambah · ${formatRupiah(unit * quantity)}`}
        </Button>
      </StickyFooter>
    </div>
  );
}
