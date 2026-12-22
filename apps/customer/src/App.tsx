import { useEffect, type ReactElement } from 'react';
import { Navigate, Route, Routes, useLocation, useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { Toaster } from '@honeycake/shared/ui';
import { AppShell } from './components/AppShell';
import { BillPage } from './pages/BillPage';
import { CartPage } from './pages/CartPage';
import { ClosedPage } from './pages/ClosedPage';
import { GatePage } from './pages/GatePage';
import { MenuDetailPage } from './pages/MenuDetailPage';
import { MenuPage } from './pages/MenuPage';
import { OrdersPage } from './pages/OrdersPage';
import { closedPath } from './lib/paymentReturn';
import { useSessionStore } from './stores/session';

function RequireSession({ children }: { children: ReactElement }) {
  const token = useSessionStore((s) => s.token);
  const location = useLocation();
  return token ? children : <Navigate to={closedPath(location)} replace />;
}

/** Saat sesi berakhir (ditutup kasir / kedaluwarsa), arahkan ke /closed. */
function SessionWatcher() {
  const token = useSessionStore((s) => s.token);
  const navigate = useNavigate();
  const location = useLocation();
  const queryClient = useQueryClient();

  useEffect(() => {
    if (!token && !location.pathname.startsWith('/t/') && location.pathname !== '/closed') {
      queryClient.clear();
      navigate(closedPath(location), { replace: true });
    }
  }, [token, location.pathname, location.search, navigate, queryClient]);

  return null;
}

export function App() {
  return (
    <>
      <SessionWatcher />
      <Routes>
        <Route path="/t/:token" element={<GatePage />} />
        <Route path="/closed" element={<ClosedPage />} />
        <Route
          element={
            <RequireSession>
              <AppShell />
            </RequireSession>
          }
        >
          <Route path="/menu" element={<MenuPage />} />
          <Route path="/menu/:id" element={<MenuDetailPage />} />
          <Route path="/cart" element={<CartPage />} />
          <Route path="/orders" element={<OrdersPage />} />
          <Route path="/bill" element={<BillPage />} />
        </Route>
        <Route path="*" element={<Navigate to="/menu" replace />} />
      </Routes>
      <Toaster position="bottom" />
    </>
  );
}
