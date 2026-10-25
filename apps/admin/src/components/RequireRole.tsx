import type { ReactElement } from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import type { Role } from '@honeycake/shared';
import { hasRole, homePath, useAuthStore } from '../stores/auth';

/** Route guard per role. Admin selalu diizinkan. */
export function RequireRole({ roles, children }: { roles: Role[]; children: ReactElement }) {
  const { token, user } = useAuthStore();
  const location = useLocation();

  if (!token || !user) return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  if (!hasRole(user, roles)) return <Navigate to={homePath(user.role)} replace />;

  return children;
}
