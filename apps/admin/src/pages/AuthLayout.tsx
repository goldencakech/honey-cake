import type { ReactNode } from 'react';
import { Logo, LogoMark } from '@honeycake/shared/ui';

export function AuthLayout({ title, subtitle, children }: { title: string; subtitle: string; children: ReactNode }) {
  return (
    <div className="grid min-h-dvh bg-cream lg:grid-cols-[1.05fr_1fr]">
      <aside className="wood-grain relative hidden flex-col justify-between overflow-hidden p-12 text-cream lg:flex">
        <div className="flex items-center gap-3">
          <LogoMark className="size-10" />
          <span className="font-display text-2xl font-semibold text-cream">HoneyCake</span>
        </div>
        <div className="max-w-md">
          <p className="mb-4 text-xs uppercase tracking-[0.2em] text-honey-soft/80">Smart Self-Ordering Café</p>
          <h2 className="font-display text-4xl font-semibold leading-tight text-cream">
            Pesanan mengalir tenang, dari meja ke dapur hingga kasir.
          </h2>
          <p className="mt-5 text-sm leading-relaxed text-cream/70">
            Kelola sesi meja, antrean dapur, dan pembayaran dalam satu dashboard yang hangat dan sederhana.
          </p>
        </div>
        <div className="flex gap-2">
          {['#e8dcc8', '#d9c7a7', '#a3a86b', '#6b7445', '#c99a4b'].map((c) => (
            <span key={c} className="size-3 rounded-full" style={{ background: c }} />
          ))}
        </div>
        <div className="pointer-events-none absolute -bottom-24 -right-24 size-80 rounded-full border border-cream/10" />
        <div className="pointer-events-none absolute -bottom-10 -right-10 size-52 rounded-full border border-cream/10" />
      </aside>

      <section className="flex items-center justify-center px-5 py-12">
        <div className="w-full max-w-sm">
          <Logo className="mb-10 lg:hidden" subtitle="Staff Dashboard" />
          <h1 className="text-3xl font-semibold">{title}</h1>
          <p className="mb-8 mt-2 text-sm text-ink-soft">{subtitle}</p>
          {children}
        </div>
      </section>
    </div>
  );
}
