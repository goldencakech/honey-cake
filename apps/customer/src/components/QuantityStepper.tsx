import { Minus, Plus } from 'lucide-react';
import { cn } from '@honeycake/shared/ui';

export function QuantityStepper({
  value,
  onChange,
  min = 1,
  max = 50,
  size = 'md',
}: {
  value: number;
  onChange: (value: number) => void;
  min?: number;
  max?: number;
  size?: 'sm' | 'md';
}) {
  const btn = cn(
    'flex items-center justify-center rounded-full text-wood transition-colors hover:bg-beige disabled:opacity-30 cursor-pointer',
    size === 'md' ? 'size-11' : 'size-9',
  );

  return (
    <div className="inline-flex items-center rounded-full border border-sand bg-paper">
      <button type="button" className={btn} aria-label="Kurangi" onClick={() => onChange(value - 1)} disabled={value <= min}>
        <Minus className="size-4" />
      </button>
      <span className={cn('text-center font-semibold tabular-nums text-wood-deep', size === 'md' ? 'w-8 text-base' : 'w-6 text-sm')}>
        {value}
      </span>
      <button type="button" className={btn} aria-label="Tambah" onClick={() => onChange(value + 1)} disabled={value >= max}>
        <Plus className="size-4" />
      </button>
    </div>
  );
}
