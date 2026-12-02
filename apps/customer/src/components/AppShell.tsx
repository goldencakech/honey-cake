import { NavLink, Outlet, useLocation } from 'react-router-dom';
import { ClipboardList, Package, ReceiptText, UtensilsCrossed } from 'lucide-react';
import { serviceLabel } from '@honeycake/shared';
import { LogoMark, cn } from '@honeycake/shared/ui';
import { useSessionStore } from '../stores/session';
import { useCurrentSession } from '../lib/hooks';
import { CartBar } from './CartBar';

const tabs = [
  { to: '/menu', label: 'Menu', icon: UtensilsCrossed },
  { to: '/orders', label: 'Pesanan', icon: ClipboardList },
  { to: '/bill', label: 'Tagihan', icon: ReceiptText },
];

export function AppShell() {
  const session = useSessionStore((s) => s.session);
  const location = useLocation();
  useCurrentSession();

  const showCartBar = location.pathname === '/menu';
  const locked = session?.status === 'BILL_REQUESTED';

  return (
    <div className="mx-auto flex min-h-dvh max-w-md flex-col bg-cream">
      <header className="sticky top-0 z-30 border-b border-beige/80 bg-cream/90 backdrop-blur-md">
        <div className="flex h-16 items-center justify-between px-5">
          <div className="flex items-center gap-2.5">
            <LogoMark className="size-8" />
            <span className="font-display text-lg font-semibold text-wood-deep">HoneyCake</span>
          </div>
          {session && (
            <div className="flex items-center gap-2 rounded-full border border-sand bg-paper py-1 pl-1 pr-3">
              <span className="flex size-7 items-center justify-center rounded-full bg-olive font-display text-sm font-semibold text-cream">
                {session.channel === 'TAKEAWAY' ? <Package className="size-4" /> : session.tableNumber}
              </span>
              <span className="text-sm font-medium text-wood-dark">{serviceLabel(session)}</span>
            </div>
          )}
        </div>
        {locked && (
          <div className="bg-honey-soft px-5 py-2 text-center text-xs font-medium text-wood-dark">
            Tagihan sudah diminta · pemesanan dikunci
          </div>
        )}
      </header>

      <main className={cn('flex-1 pb-28', showCartBar && 'pb-44')}>
        <Outlet />
      </main>

      {showCartBar && <CartBar />}

      <nav className="fixed inset-x-0 bottom-0 z-30 mx-auto max-w-md border-t border-beige bg-paper/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-md">
        <div className="grid grid-cols-3">
          {tabs.map(({ to, label, icon: Icon }) => (
            <NavLink
              key={to}
              to={to}
              className={({ isActive }) =>
                cn(
                  'flex h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium transition-colors',
                  isActive ? 'text-wood' : 'text-ink-faint hover:text-ink-soft',
                )
              }
            >
              {({ isActive }) => (
                <>
                  <span className={cn('flex h-7 w-12 items-center justify-center rounded-full transition-colors', isActive && 'bg-beige')}>
                    <Icon className="size-5" strokeWidth={isActive ? 2.2 : 1.8} />
                  </span>
                  {label}
                </>
              )}
            </NavLink>
          ))}
        </div>
      </nav>
    </div>
  );
}
