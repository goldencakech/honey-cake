import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Hourglass } from 'lucide-react';
import { ApiError, errorMessage } from '@honeycake/shared';
import { Button, Field, Input } from '@honeycake/shared/ui';
import { api } from '../lib/api';
import { AuthLayout } from './AuthLayout';

const schema = z
  .object({
    name: z.string().trim().min(2, 'Nama minimal 2 karakter').max(80),
    email: z.string().trim().email('Format email tidak valid'),
    password: z
      .string()
      .min(8, 'Password minimal 8 karakter')
      .regex(/[A-Za-z]/, 'Harus mengandung huruf')
      .regex(/\d/, 'Harus mengandung angka'),
    password_confirmation: z.string(),
  })
  .refine((v) => v.password === v.password_confirmation, {
    message: 'Konfirmasi password tidak sama',
    path: ['password_confirmation'],
  });

type RegisterForm = z.infer<typeof schema>;

export function RegisterPage() {
  const [done, setDone] = useState(false);
  const [serverError, setServerError] = useState<string | null>(null);
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<RegisterForm>({ resolver: zodResolver(schema) });

  const onSubmit = async (values: RegisterForm) => {
    setServerError(null);
    try {
      await api.post('/auth/register', values);
      setDone(true);
    } catch (error) {
      if (error instanceof ApiError && error.code === 'EMAIL_TAKEN') {
        setError('email', { message: 'Email sudah terdaftar' });
      } else {
        setServerError(errorMessage(error));
      }
    }
  };

  if (done) {
    return (
      <AuthLayout title="Akun berhasil dibuat" subtitle="Satu langkah lagi sebelum Anda bisa masuk.">
        <div className="rounded-2xl border border-sand bg-paper p-6 text-center shadow-soft">
          <div className="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl bg-honey-soft text-wood">
            <Hourglass className="size-6" />
          </div>
          <p className="font-display text-lg font-semibold text-wood-deep">Menunggu aktivasi Admin</p>
          <p className="mt-2 text-sm text-ink-soft">
            Admin akan mengaktifkan akun dan menetapkan role Anda (Waiter, Dapur, atau Kasir).
          </p>
        </div>
        <Link to="/login" className="mt-6 block">
          <Button variant="secondary" block>
            Kembali ke halaman masuk
          </Button>
        </Link>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout title="Daftar akun staff" subtitle="Akun baru aktif setelah disetujui Admin.">
      <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
        {serverError && (
          <div role="alert" className="rounded-xl bg-terracotta-soft px-4 py-3 text-sm text-terracotta">
            {serverError}
          </div>
        )}
        <Field label="Nama lengkap" htmlFor="name" error={errors.name?.message}>
          <Input id="name" autoComplete="name" invalid={!!errors.name} {...register('name')} />
        </Field>
        <Field label="Email" htmlFor="email" error={errors.email?.message}>
          <Input id="email" type="email" autoComplete="email" invalid={!!errors.email} {...register('email')} />
        </Field>
        <Field label="Password" htmlFor="password" error={errors.password?.message} hint="Min. 8 karakter, berisi huruf & angka">
          <Input id="password" type="password" autoComplete="new-password" invalid={!!errors.password} {...register('password')} />
        </Field>
        <Field label="Konfirmasi password" htmlFor="password_confirmation" error={errors.password_confirmation?.message}>
          <Input
            id="password_confirmation"
            type="password"
            autoComplete="new-password"
            invalid={!!errors.password_confirmation}
            {...register('password_confirmation')}
          />
        </Field>
        <Button type="submit" size="lg" block loading={isSubmitting} className="!mt-6">
          Daftar
        </Button>
      </form>
      <p className="mt-8 text-center text-sm text-ink-soft">
        Sudah punya akun?{' '}
        <Link to="/login" className="font-semibold text-olive hover:text-olive-dark">
          Masuk
        </Link>
      </p>
    </AuthLayout>
  );
}
