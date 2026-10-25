import { formatRupiah, type OrderItem } from '@honeycake/shared';
import { cn } from '@honeycake/shared/ui';

export function OrderItems({ items, showPrice, className }: { items: OrderItem[]; showPrice?: boolean; className?: string }) {
  return (
    <ul className={cn('space-y-2', className)}>
      {items.map((item, i) => (
        <li key={i} className="flex gap-3 text-sm">
          <span className="flex h-6 min-w-6 items-center justify-center rounded-md bg-beige px-1 text-xs font-semibold text-wood-dark">
            {item.quantity}
          </span>
          <div className="min-w-0 flex-1">
            <p className="font-medium text-ink">{item.name}</p>
            {item.selectedVariants.length > 0 && (
              <p className="text-xs text-ink-soft">{item.selectedVariants.map((v) => v.label).join(' · ')}</p>
            )}
            {item.notes && <p className="mt-0.5 rounded-md bg-honey-soft/60 px-2 py-1 text-xs text-wood-dark">📝 {item.notes}</p>}
          </div>
          {showPrice && <span className="shrink-0 text-ink-soft">{formatRupiah(item.lineTotal)}</span>}
        </li>
      ))}
    </ul>
  );
}
