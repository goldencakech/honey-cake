import { useState } from 'react';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Eye, EyeOff, Mail } from 'lucide-react';
import { ApiError, errorMessage, type User } from '@honeycake/shared';
import { Button, Field, Input } from '@honeycake/shared/ui';
import { api } from '../lib/api';
import { homePath, useAuthStore } from '../stores/auth';
import { AuthLayout } from './AuthLayout';

export const loginSchema = z.object({
  email: z.string().trim().min(1, 'Email wajib diisi').email('Format email tidak valid'),
  password: z.string().min(1, 'Password wajib diisi'),
});

type LoginForm = z.infer<typeof loginSchema>;

export function LoginPage() {
  const { token, user, setAuth } = useAuthStore();
  const navigate = useNavigate();
  const location = useLocation();
  const [serverError, setServerError] = useState<string | null>(null);
  const [showPassword, setShowPassword] = useState(false);

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<LoginForm>({ resolver: zodResolver(loginSchema) });

  if (token && user) return <Navigate to={homePath(user.role)} replace />;

  const onSubmit = async (values: LoginForm) => {
    setServerError(null);
    try {
      const data = await api.post<{ accessToken: string; user: User }>('/auth/login', values);
      setAuth(data.accessToken, data.user);
      const from = (location.state as { from?: string } | null)?.from;
      navigate(from ?? homePath(data.user.role), { replace: true });
    } catch (error) {
      setServerError(
        error instanceof ApiError && error.code === 'ACCOUNT_INACTIVE'
          ? 'Akun Anda belum diaktifkan. Hubungi Admin untuk aktivasi dan penetapan role.'
          : errorMessage(error),
      );
    }
  };

  return (
    <AuthLayout title="Selamat datang kembali" subtitle="Masuk untuk mengelola pesanan dan meja hari ini.">
      <form onSubmit={handleSubmit(onSubmit)} className="space-y-5" noValidate>
        {serverError && (
          <div role="alert" className="rounded-xl border border-terracotta/20 bg-terracotta-soft px-4 py-3 text-sm text-terracotta">
            {serverError}
          </div>
        )}
        <Field label="Email" htmlFor="email" error={errors.email?.message}>
          <Input
            id="email"
            type="email"
            autoComplete="email"
            placeholder="nama@honeycake.com"
            leading={<Mail className="size-4" />}
            invalid={!!errors.email}
            {...register('email')}
          />
        </Field>
        <Field label="Password" htmlFor="password" error={errors.password?.message}>
          <div className="relative">
            <Input
              id="password"
              type={showPassword ? 'text' : 'password'}
              autoComplete="current-password"
              placeholder="••••••••"
              invalid={!!errors.password}
              className="pr-11"
              {...register('password')}
            />
            <button
              type="button"
              onClick={() => setShowPassword((v) => !v)}
              className="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-faint hover:text-wood"
              aria-label={showPassword ? 'Sembunyikan password' : 'Tampilkan password'}
            >
              {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
            </button>
          </div>
        </Field>
        <Button type="submit" size="lg" block loading={isSubmitting}>
          Masuk
        </Button>
      </form>
      <p className="mt-8 text-center text-sm text-ink-soft">
        Staff baru?{' '}
        <Link to="/register" className="font-semibold text-olive hover:text-olive-dark">
          Daftar akun
        </Link>
      </p>
    </AuthLayout>
  );
}
