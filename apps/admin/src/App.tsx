import { lazy, Suspense, type ComponentType } from 'react';
import { Navigate, Route, Routes } from 'react-router-dom';
import { PageLoader, Toaster } from '@honeycake/shared/ui';
import { Layout } from './components/Layout';
import { RequireRole } from './components/RequireRole';
import { LoginPage } from './pages/LoginPage';
import { RegisterPage } from './pages/RegisterPage';
import { homePath, useAuthStore } from './stores/auth';

// Halaman dashboard dimuat terpisah agar bundle awal (login) tetap kecil.
const page = <K extends string>(load: () => Promise<Record<K, ComponentType>>, name: K) =>
  lazy(() => load().then((m) => ({ default: m[name] })));

const CashierPage = page(() => import('./pages/CashierPage'), 'CashierPage');
const DashboardPage = page(() => import('./pages/DashboardPage'), 'DashboardPage');
const KitchenPage = page(() => import('./pages/KitchenPage'), 'KitchenPage');
const MenusPage = page(() => import('./pages/MenusPage'), 'MenusPage');
const ReportsPage = page(() => import('./pages/ReportsPage'), 'ReportsPage');
const ShiftsPage = page(() => import('./pages/ShiftsPage'), 'ShiftsPage');
const TablesPage = page(() => import('./pages/TablesPage'), 'TablesPage');
const UsersPage = page(() => import('./pages/UsersPage'), 'UsersPage');

function Home() {
  const user = useAuthStore((s) => s.user);
  return <Navigate to={user ? homePath(user.role) : '/login'} replace />;
}

export function App() {
  return (
    <>
      <Suspense fallback={<PageLoader />}>
      <Routes>
        <Route path="/login" element={<LoginPage />} />
        <Route path="/register" element={<RegisterPage />} />
        <Route
          element={
            <RequireRole roles={['waiter', 'kitchen', 'cashier']}>
              <Layout />
            </RequireRole>
          }
        >
          <Route path="/dashboard" element={<RequireRole roles={['cashier']}><DashboardPage /></RequireRole>} />
          <Route path="/tables" element={<RequireRole roles={['waiter']}><TablesPage /></RequireRole>} />
          <Route path="/kitchen" element={<RequireRole roles={['kitchen', 'waiter']}><KitchenPage /></RequireRole>} />
          <Route path="/cashier" element={<RequireRole roles={['cashier']}><CashierPage /></RequireRole>} />
          <Route path="/shifts" element={<RequireRole roles={['cashier']}><ShiftsPage /></RequireRole>} />
          <Route path="/menus" element={<RequireRole roles={[]}><MenusPage /></RequireRole>} />
          <Route path="/users" element={<RequireRole roles={[]}><UsersPage /></RequireRole>} />
          <Route path="/reports" element={<RequireRole roles={[]}><ReportsPage /></RequireRole>} />
        </Route>
        <Route path="*" element={<Home />} />
      </Routes>
      </Suspense>
      <Toaster />
    </>
  );
}
