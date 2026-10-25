import { cn } from './cn';

/** Logo HoneyCake: potongan kue dengan tetes madu, garis tunggal. */
export function LogoMark({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 32 32" fill="none" className={cn('size-8', className)} aria-hidden="true">
      <rect width="32" height="32" rx="9" className="fill-wood" />
      <path d="M8 21.5 16 9l8 12.5H8Z" className="fill-honey-soft" />
      <path d="M8 21.5h16v2.2c0 .7-.6 1.3-1.3 1.3H9.3c-.7 0-1.3-.6-1.3-1.3v-2.2Z" className="fill-sand" />
      <path d="M10.6 17.5h10.8" className="stroke-wood-light" strokeWidth="1.4" strokeLinecap="round" />
      <path d="M16 9c0 0 2.2 2.4 2.2 3.8a2.2 2.2 0 1 1-4.4 0C13.8 11.4 16 9 16 9Z" className="fill-honey" />
    </svg>
  );
}

export function Logo({ className, subtitle }: { className?: string; subtitle?: string }) {
  return (
    <div className={cn('flex items-center gap-2.5', className)}>
      <LogoMark />
      <div className="leading-tight">
        <p className="font-display text-lg font-semibold tracking-tight text-wood-deep">HoneyCake</p>
        {subtitle && <p className="text-[11px] uppercase tracking-[0.14em] text-ink-faint">{subtitle}</p>}
      </div>
    </div>
  );
}
