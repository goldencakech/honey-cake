import { Cake, Coffee, CupSoda, UtensilsCrossed } from 'lucide-react';
import { cn } from './cn';

const palettes = [
  'bg-honey-soft text-wood',
  'bg-olive-soft text-olive-dark',
  'bg-beige text-wood-dark',
  'bg-terracotta-soft text-terracotta',
];

function pickIcon(name: string, category?: string) {
  const text = `${category ?? ''} ${name}`.toLowerCase();
  if (/(cake|bread|croissant|cookie|dessert|kue|roti)/.test(text)) return Cake;
  if (/(kopi|coffee|latte|espresso|americano|cappuccino)/.test(text)) return Coffee;
  if (/(tea|teh|matcha|chocolate|non-kopi|minum|juice|soda)/.test(text)) return CupSoda;
  return UtensilsCrossed;
}

/** Gambar menu (lazy load) atau ilustrasi ikon hangat bila tidak ada gambar. */
export function MenuThumb({
  name,
  imageUrl,
  category,
  className,
  iconClassName,
}: {
  name: string;
  imageUrl?: string | null;
  category?: string;
  className?: string;
  iconClassName?: string;
}) {
  if (imageUrl) {
    return (
      <img
        src={imageUrl}
        alt={name}
        loading="lazy"
        decoding="async"
        className={cn('object-cover', className)}
      />
    );
  }

  const Icon = pickIcon(name, category);
  const palette = palettes[[...name].reduce((sum, c) => sum + c.charCodeAt(0), 0) % palettes.length];

  return (
    <div className={cn('flex items-center justify-center', palette, className)} aria-hidden="true">
      <Icon className={cn('size-8 opacity-80', iconClassName)} strokeWidth={1.5} />
    </div>
  );
}
