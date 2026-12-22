import type { ReactNode } from 'react';
import { Card, cn } from '@honeycake/shared/ui';

export function StatCard({
  label,
  value,
  icon,
  hint,
  accent = 'wood',
}: {
  label: string;
  value: ReactNode;
  icon: ReactNode;
  hint?: ReactNode;
  accent?: 'wood' | 'olive' | 'honey' | 'terracotta';
}) {
  const accents = {
    wood: 'bg-beige text-wood',
    olive: 'bg-olive-soft text-olive-dark',
    honey: 'bg-honey-soft text-wood-dark',
    terracotta: 'bg-terracotta-soft text-terracotta',
  };

  return (
    <Card className="p-5 print:break-inside-avoid print:p-3">
      <div className="flex items-start justify-between">
        <p className="text-sm font-medium text-ink-soft">{label}</p>
        <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-xl print:hidden', accents[accent])}>{icon}</span>
      </div>
      <p className="mt-3 font-display text-[1.75rem] font-semibold leading-none text-wood-deep print:mt-1 print:text-lg">{value}</p>
      {hint && <p className="mt-2 text-xs text-ink-faint print:mt-1">{hint}</p>}
    </Card>
  );
}
