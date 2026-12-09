import { Link, useNavigate } from 'react-router-dom';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { ShoppingBag, Trash2 } from 'lucide-react';
import { ApiError, errorMessage, formatRupiah, serviceLabel } from '@honeycake/shared';
import { Button, EmptyState, IconButton, MenuThumb, toast } from '@honeycake/shared/ui';
import { PageTitle } from '../components/PageTitle';
import { QuantityStepper } from '../components/QuantityStepper';
import { StickyFooter } from '../components/StickyFooter';
import { api } from '../lib/api';
import { cartTotal, unitPrice, useCart, useCartStore } from '../stores/cart';
import { useSessionStore } from '../stores/session';

export function CartPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const session = useSessionStore((s) => s.session);
  const items = useCart(session?.id);
  const { setQuantity, remove, clear } = useCartStore();
  const locked = session?.status !== 'ACTIVE';

  const submit = useMutation({
    // Harga & nomor meja tidak dikirim: server menghitung dari database.
    mutationFn: () =>
      api.post<{ orderId: string; subtotal: number; needsApproval: boolean }>('/orders', {
        items: items.map((i) => ({
          menuId: i.menuId,
          quantity: i.quantity,
          notes: i.notes || null,
          variants: i.variants.map((v) => ({ name: v.name, label: v.label })),
        })),
      }),
    onSuccess: (order) => {
      if (session) clear(session.id);
      queryClient.invalidateQueries({ queryKey: ['orders', 'mine'] });
      toast.success(
        order.needsApproval
          ? 'Pesanan terkirim dan menunggu konfirmasi pelayan.'
          : `Pesanan terkirim · ${formatRupiah(order.subtotal)}`,
      );
      navigate('/orders');
    },
    onError: (error) => {
      toast.error(errorMessage(error));
      if (error instanceof ApiError && error.code === 'SESSION_LOCKED') {
        queryClient.invalidateQueries({ queryKey: ['session', 'current'] });
      }
    },
  });

  if (items.length === 0) {
    return (
      <>
        <PageTitle title="Keranjang" />
        <EmptyState
          icon={<ShoppingBag className="size-6" />}
          title="Keranjang masih kosong"
          description="Pilih menu favorit Anda dan tambahkan ke keranjang."
          action={
            <Link to="/menu">
              <Button>Lihat menu</Button>
            </Link>
          }
        />
      </>
    );
  }

  return (
    <div className="pb-24">
      <PageTitle title="Keranjang" subtitle={session ? `${serviceLabel(session)} · ${items.length} item` : undefined} />

      <ul className="space-y-3 px-5">
        {items.map((item) => (
          <li key={item.key} className="rounded-2xl border border-sand/60 bg-paper p-3 shadow-soft">
            <div className="flex gap-3">
              <MenuThumb name={item.name} imageUrl={item.imageUrl} className="size-16 shrink-0 rounded-xl" iconClassName="size-6" />
              <div className="min-w-0 flex-1">
                <div className="flex items-start justify-between gap-2">
                  <p className="font-display font-semibold leading-snug text-wood-deep">{item.name}</p>
                  <IconButton
                    label={`Hapus ${item.name}`}
                    onClick={() => session && remove(session.id, item.key)}
                    className="-mr-1 -mt-1 size-9 text-ink-faint hover:text-terracotta"
                  >
                    <Trash2 className="size-4" />
                  </IconButton>
                </div>
                {item.variants.length > 0 && (
                  <p className="text-xs text-ink-soft">{item.variants.map((v) => v.label).join(' · ')}</p>
                )}
                {item.notes && <p className="mt-0.5 text-xs italic text-ink-faint">“{item.notes}”</p>}
              </div>
            </div>
            <div className="mt-3 flex items-center justify-between">
              <span className="text-sm font-semibold text-wood">{formatRupiah(unitPrice(item) * item.quantity)}</span>
              <QuantityStepper
                size="sm"
                min={0}
                value={item.quantity}
                onChange={(q) => session && setQuantity(session.id, item.key, q)}
              />
            </div>
          </li>
        ))}
      </ul>

      <div className="mx-5 mt-5 rounded-2xl bg-cream-deep px-4 py-4">
        <div className="flex items-center justify-between">
          <span className="text-sm text-ink-soft">Estimasi total</span>
          <span className="font-display text-xl font-semibold text-wood-deep">{formatRupiah(cartTotal(items))}</span>
        </div>
        <p className="mt-1 text-xs text-ink-faint">Total akhir dihitung ulang oleh kasir sesuai harga terbaru.</p>
      </div>

      <StickyFooter>
        <Button size="lg" variant="olive" block loading={submit.isPending} disabled={locked} onClick={() => submit.mutate()}>
          {locked ? 'Pemesanan dikunci' : 'Kirim Pesanan'}
        </Button>
      </StickyFooter>
    </div>
  );
}
