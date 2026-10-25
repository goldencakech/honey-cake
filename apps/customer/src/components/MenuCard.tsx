import { Link } from 'react-router-dom';
import { Plus } from 'lucide-react';
import { formatRupiah, type Menu } from '@honeycake/shared';
import { MenuThumb, cn } from '@honeycake/shared/ui';

export function MenuCard({ menu, categoryName }: { menu: Menu; categoryName?: string }) {
  const soldOut = !menu.isAvailable;

  return (
    <Link
      to={`/menu/${menu.id}`}
      aria-disabled={soldOut}
      className={cn(
        'group flex gap-4 rounded-2xl border border-sand/60 bg-paper p-3 shadow-soft transition-all',
        soldOut ? 'opacity-60' : 'hover:border-sand hover:shadow-lift active:scale-[0.99]',
      )}
    >
      <MenuThumb
        name={menu.name}
        imageUrl={menu.imageUrl}
        category={categoryName}
        className="size-24 shrink-0 rounded-xl"
      />
      <div className="flex min-w-0 flex-1 flex-col py-0.5">
        <h3 className="font-display text-base font-semibold leading-snug text-wood-deep">{menu.name}</h3>
        <p className="mt-1 line-clamp-2 text-xs leading-relaxed text-ink-soft">{menu.description}</p>
        <div className="mt-auto flex items-end justify-between pt-2">
          <span className="text-sm font-semibold text-wood">{formatRupiah(menu.price)}</span>
          {soldOut ? (
            <span className="rounded-full bg-cream-deep px-2.5 py-1 text-[11px] font-medium text-ink-soft">Habis</span>
          ) : (
            <span className="flex size-9 items-center justify-center rounded-xl bg-olive text-cream transition-colors group-hover:bg-olive-dark">
              <Plus className="size-4.5" />
            </span>
          )}
        </div>
      </div>
    </Link>
  );
}
