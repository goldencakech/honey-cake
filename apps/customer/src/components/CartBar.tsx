import { Link } from 'react-router-dom';
import { ShoppingBag } from 'lucide-react';
import { formatRupiah } from '@honeycake/shared';
import { useSessionStore } from '../stores/session';
import { cartCount, cartTotal, useCart } from '../stores/cart';

export function CartBar() {
  const sessionId = useSessionStore((s) => s.session?.id);
  const items = useCart(sessionId);
  if (items.length === 0) return null;

  return (
    <div className="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 mx-auto max-w-md px-4 pb-3">
      <Link
        to="/cart"
        className="flex h-14 animate-slide-up items-center justify-between rounded-2xl bg-wood px-4 text-cream shadow-lift transition-colors hover:bg-wood-dark"
      >
        <span className="flex items-center gap-3">
          <span className="relative">
            <ShoppingBag className="size-5" />
            <span className="absolute -right-2 -top-2 flex size-4.5 items-center justify-center rounded-full bg-honey text-[10px] font-semibold text-wood-deep">
              {cartCount(items)}
            </span>
          </span>
          <span className="text-sm font-medium">Lihat keranjang</span>
        </span>
        <span className="font-display text-base font-semibold">{formatRupiah(cartTotal(items))}</span>
      </Link>
    </div>
  );
}
