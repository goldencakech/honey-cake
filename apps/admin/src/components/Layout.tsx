import { useState } from 'react';
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import {
  BarChart3,
  ChefHat,
  Clock,
  FileText,
  LayoutGrid,
  LogOut,
  Menu as MenuIcon,
  ReceiptText,
  UsersRound,
  UtensilsCrossed,
  X,
} from 'lucide-react';
import { ROLE_LABEL, type Role } from '@honeycake/shared';
import { IconButton, Logo, cn } from '@honeycake/shared/ui';
import { api } from '../lib/api';
import { hasRole, useAuthStore } from '../stores/auth';

export const NAV: { to: string; label: string; icon: typeof BarChart3; roles: Role[] }[] = [
  { to: '/dashboard', label: 'Dashboard', icon: BarChart3, roles: ['cashier'] },
  { to: '/tables', label: 'Meja & QR', icon: LayoutGrid, roles: ['waiter'] },
  { to: '/kitchen', label: 'Papan Dapur', icon: ChefHat, roles: ['kitchen', 'waiter'] },
  { to: '/cashier', label: 'Kasir', icon: ReceiptText, roles: ['cashier'] },
  { to: '/shifts', label: 'Shift Kasir', icon: Clock, roles: ['cashier'] },
  { to: '/menus', label: 'Menu', icon: UtensilsCrossed, roles: [] },
  { to: '/users', label: 'Akun Staff', icon: UsersRound, roles: [] },
  { to: '/reports', label: 'Laporan', icon: FileText, roles: [] },
];

export function Layout() {
  const [open, setOpen] = useState(false);
  const location = useLocation();
  const current = NAV.find((n) => location.pathname.startsWith(n.to));

  return (
    <div className="min-h-dvh bg-cream lg:pl-68 print:bg-white print:pl-0">
      {/* Sidebar desktop */}
      <aside className="fixed inset-y-0 left-0 z-30 hidden w-68 border-r border-beige bg-paper lg:block print:hidden">
        <Sidebar />
      </aside>

      {/* Drawer mobile/tablet */}
      {open && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <div className="absolute inset-0 animate-fade-in bg-wood-deep/40" onClick={() => setOpen(false)} />
          <aside className="absolute inset-y-0 left-0 w-72 animate-slide-in bg-paper shadow-lift">
            <IconButton label="Tutup menu" onClick={() => setOpen(false)} className="absolute right-3 top-4">
              <X className="size-5" />
            </IconButton>
            <Sidebar onNavigate={() => setOpen(false)} />
          </aside>
        </div>
      )}

      <header className="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-beige/70 bg-cream/90 px-4 backdrop-blur-md lg:hidden print:hidden">
        <IconButton label="Buka menu" onClick={() => setOpen(true)}>
          <MenuIcon className="size-5" />
        </IconButton>
        <span className="font-display text-lg font-semibold text-wood-deep">{current?.label ?? 'HoneyCake'}</span>
      </header>

      <main className="mx-auto max-w-[1400px] px-4 py-6 sm:px-6 lg:px-10 lg:py-9 print:max-w-none print:p-px">
        <Outlet />
      </main>
    </div>
  );
}

function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
  const user = useAuthStore((s) => s.user);
  const logout = useAuthStore((s) => s.logout);
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const handleLogout = async () => {
    try {
      await api.post('/auth/logout');
    } catch {
      // token mungkin sudah tidak berlaku; tetap keluar
    }
    logout();
    queryClient.clear();
    navigate('/login', { replace: true });
  };

  return (
    <div className="flex h-full flex-col">
      <div className="px-6 pb-6 pt-6">
        <Logo subtitle="Staff Dashboard" />
      </div>

      <nav className="flex-1 space-y-1 px-3">
        {NAV.filter((item) => hasRole(user, item.roles)).map(({ to, label, icon: Icon }) => (
          <NavLink
            key={to}
            to={to}
            onClick={onNavigate}
            className={({ isActive }) =>
              cn(
                'flex h-11 items-center gap-3 rounded-xl px-3.5 text-sm font-medium transition-colors',
                isActive ? 'bg-olive-soft text-olive-dark' : 'text-ink-soft hover:bg-cream-deep hover:text-wood-dark',
              )
            }
          >
            {({ isActive }) => (
              <>
                <Icon className={cn('size-[18px]', isActive ? 'text-olive' : 'text-ink-faint')} />
                {label}
              </>
            )}
          </NavLink>
        ))}
      </nav>

      <div className="m-3 rounded-2xl border border-beige bg-cream p-3">
        <div className="flex items-center gap-3">
          <span className="flex size-10 items-center justify-center rounded-xl bg-wood font-display text-base font-semibold text-cream">
            {user?.name.charAt(0).toUpperCase()}
          </span>
          <div className="min-w-0 flex-1">
            <p className="truncate text-sm font-semibold text-wood-deep">{user?.name}</p>
            <p className="text-xs text-ink-faint">{user?.role && ROLE_LABEL[user.role]}</p>
          </div>
          <IconButton label="Keluar" onClick={handleLogout} className="size-9 text-ink-faint hover:text-terracotta">
            <LogOut className="size-4" />
          </IconButton>
        </div>
      </div>
    </div>
  );
}
