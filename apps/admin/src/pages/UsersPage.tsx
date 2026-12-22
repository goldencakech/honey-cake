import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { KeyRound, Pencil, Plus, UserCheck } from 'lucide-react';
import { ROLE_LABEL, errorMessage, formatDate, type Role, type User } from '@honeycake/shared';
import { Badge, Button, Card, EmptyState, Field, Input, Modal, PageLoader, Select, Switch, cn, toast } from '@honeycake/shared/ui';
import { PageHeader } from '../components/PageHeader';
import { api } from '../lib/api';
import { useAuthStore } from '../stores/auth';

const ROLES = Object.keys(ROLE_LABEL) as Role[];

export function UsersPage() {
  const me = useAuthStore((s) => s.user);
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<'inactive' | 'all'>('all');
  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<User | null>(null);
  const [resetting, setResetting] = useState<User | null>(null);
  const [roleDraft, setRoleDraft] = useState<Record<string, Role>>({});

  const users = useQuery({ queryKey: ['users'], queryFn: () => api.page<User>('/users', { limit: 100 }) });

  const update = useMutation({
    mutationFn: ({ id, changes }: { id: string; changes: Partial<Pick<User, 'role' | 'isActive'>> }) =>
      api.patch<User>(`/users/${id}`, changes),
    onSuccess: (u) => {
      toast.success(`${u.name} diperbarui`);
      queryClient.invalidateQueries({ queryKey: ['users'] });
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  const all = users.data?.items ?? [];
  const inactive = all.filter((u) => !u.isActive);
  const list = tab === 'inactive' ? inactive : all;

  return (
    <>
      <PageHeader
        title="Akun Staff"
        description="Buat dan edit akun staff, atur role, dan reset password."
        actions={
          <Button icon={<Plus className="size-4" />} onClick={() => setCreating(true)}>
            Tambah akun
          </Button>
        }
      />

      <div className="mb-5 inline-flex rounded-xl border border-sand bg-paper p-1">
        {(
          [
            ['all', `Semua (${all.length})`],
            ['inactive', `Nonaktif (${inactive.length})`],
          ] as const
        ).map(([key, label]) => (
          <button
            key={key}
            onClick={() => setTab(key)}
            className={cn(
              'h-9 cursor-pointer rounded-lg px-4 text-sm font-medium transition-colors',
              tab === key ? 'bg-wood text-cream' : 'text-ink-soft hover:text-wood',
            )}
          >
            {label}
          </button>
        ))}
      </div>

      {users.isLoading ? (
        <PageLoader />
      ) : list.length === 0 ? (
        <Card>
          <EmptyState icon={<UserCheck className="size-6" />} title="Tidak ada akun" description="Semua akun sudah aktif." />
        </Card>
      ) : (
        <div className="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
          {list.map((u) => {
            const role = roleDraft[u.id] ?? u.role ?? '';
            const self = u.id === me?.id;
            return (
              <Card key={u.id} className="flex flex-col gap-4 p-5">
                <div className="flex items-start gap-3">
                  <span
                    className={cn(
                      'flex size-11 shrink-0 items-center justify-center rounded-xl font-display text-lg font-semibold',
                      u.isActive ? 'bg-beige text-wood-dark' : 'bg-honey-soft text-wood',
                    )}
                  >
                    {u.name.charAt(0).toUpperCase()}
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="truncate font-semibold text-wood-deep">
                      {u.name} {self && <span className="text-xs font-normal text-ink-faint">(Anda)</span>}
                    </p>
                    <p className="truncate text-sm text-ink-soft">{u.email}</p>
                    <p className="mt-0.5 text-xs text-ink-faint">Dibuat {formatDate(u.createdAt)}</p>
                  </div>
                  <Badge tone={u.isActive ? 'olive' : 'honey'} dot>
                    {u.isActive ? 'Aktif' : 'Nonaktif'}
                  </Badge>
                </div>

                <div className="flex items-center gap-3 border-t border-beige pt-4">
                  <Select
                    aria-label={`Role ${u.name}`}
                    value={role}
                    disabled={self}
                    onChange={(e) => {
                      const next = e.target.value as Role;
                      setRoleDraft((d) => ({ ...d, [u.id]: next }));
                      if (u.isActive) update.mutate({ id: u.id, changes: { role: next } });
                    }}
                    className="h-10 flex-1"
                  >
                    <option value="" disabled>
                      Pilih role…
                    </option>
                    {ROLES.map((r) => (
                      <option key={r} value={r}>
                        {ROLE_LABEL[r]}
                      </option>
                    ))}
                  </Select>
                  {u.isActive ? (
                    <label className="flex items-center gap-2 text-sm text-ink-soft">
                      Aktif
                      <Switch
                        checked={u.isActive}
                        disabled={self}
                        onChange={(v) => update.mutate({ id: u.id, changes: { isActive: v } })}
                        label={`Status ${u.name}`}
                      />
                    </label>
                  ) : (
                    <Button
                      size="sm"
                      variant="olive"
                      disabled={!role}
                      loading={update.isPending && update.variables?.id === u.id}
                      onClick={() => update.mutate({ id: u.id, changes: { isActive: true, role: role as Role } })}
                    >
                      Aktifkan
                    </Button>
                  )}
                </div>
                <div className="flex gap-2">
                  <Button
                    size="sm"
                    variant="secondary"
                    className="flex-auto whitespace-nowrap"
                    icon={<Pencil className="size-4" />}
                    aria-label={`Edit akun ${u.name}`}
                    onClick={() => setEditing(u)}
                  >
                    Edit
                  </Button>
                  <Button
                    size="sm"
                    variant="secondary"
                    className="flex-auto whitespace-nowrap"
                    icon={<KeyRound className="size-4" />}
                    aria-label={`Reset password ${u.name}`}
                    onClick={() => setResetting(u)}
                  >
                    Reset password
                  </Button>
                </div>
              </Card>
            );
          })}
        </div>
      )}

      <CreateUserDialog open={creating} onClose={() => setCreating(false)} />
      {editing && <EditUserDialog user={editing} self={editing.id === me?.id} onClose={() => setEditing(null)} />}
      {resetting && <ResetPasswordDialog user={resetting} self={resetting.id === me?.id} onClose={() => setResetting(null)} />}
    </>
  );
}

const passwordSchema = z
  .string()
  .min(8, 'Minimal 8 karakter')
  .regex(/[A-Za-z]/, 'Harus mengandung huruf')
  .regex(/\d/, 'Harus mengandung angka');

const profileSchema = z.object({
  name: z.string().trim().min(2, 'Nama minimal 2 karakter').max(80, 'Nama maksimal 80 karakter'),
  email: z.string().trim().email('Format email tidak valid').max(120, 'Email maksimal 120 karakter'),
});

const createSchema = profileSchema.extend({
  password: passwordSchema,
  role: z.enum(['admin', 'waiter', 'cashier', 'kitchen']),
});

type CreateForm = z.infer<typeof createSchema>;

function CreateUserDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const queryClient = useQueryClient();
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<CreateForm>({ resolver: zodResolver(createSchema), defaultValues: { role: 'waiter' } });

  const create = useMutation({
    mutationFn: (values: CreateForm) => api.post<User>('/users', values),
    onSuccess: (u) => {
      toast.success(`Akun ${u.name} dibuat dan langsung aktif`);
      queryClient.invalidateQueries({ queryKey: ['users'] });
      reset();
      onClose();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  return (
    <Modal
      open={open}
      onClose={onClose}
      size="sm"
      title="Tambah akun staff"
      description="Akun yang dibuat Admin langsung aktif."
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Batal
          </Button>
          <Button loading={create.isPending} onClick={handleSubmit((v) => create.mutate(v))}>
            Buat akun
          </Button>
        </>
      }
    >
      <form className="space-y-4" onSubmit={handleSubmit((v) => create.mutate(v))} noValidate>
        <Field label="Nama" error={errors.name?.message}>
          <Input invalid={!!errors.name} {...register('name')} />
        </Field>
        <Field label="Email" error={errors.email?.message}>
          <Input type="email" invalid={!!errors.email} {...register('email')} />
        </Field>
        <Field label="Password awal" error={errors.password?.message}>
          <Input type="password" autoComplete="new-password" invalid={!!errors.password} {...register('password')} />
        </Field>
        <Field label="Role" error={errors.role?.message}>
          <Select {...register('role')}>
            {ROLES.map((r) => (
              <option key={r} value={r}>
                {ROLE_LABEL[r]}
              </option>
            ))}
          </Select>
        </Field>
      </form>
    </Modal>
  );
}

type ProfileForm = z.infer<typeof profileSchema>;

function EditUserDialog({ user, self, onClose }: { user: User; self: boolean; onClose: () => void }) {
  const queryClient = useQueryClient();
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ProfileForm>({ resolver: zodResolver(profileSchema), defaultValues: { name: user.name, email: user.email } });

  const save = useMutation({
    mutationFn: (values: ProfileForm) => api.patch<User>(`/users/${user.id}`, values),
    onSuccess: (u) => {
      toast.success(`${u.name} diperbarui`);
      if (self) useAuthStore.getState().setUser(u);
      queryClient.invalidateQueries({ queryKey: ['users'] });
      onClose();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  const submit = handleSubmit((v) => save.mutate(v));

  return (
    <Modal
      open
      onClose={onClose}
      size="sm"
      title={`Edit akun ${user.name}`}
      description="Kalau email diganti, login berikutnya memakai email baru. Password tetap sama."
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Batal
          </Button>
          <Button loading={save.isPending} onClick={submit}>
            Simpan
          </Button>
        </>
      }
    >
      <form className="space-y-4" onSubmit={submit} noValidate>
        <Field label="Nama" htmlFor="edit-name" error={errors.name?.message}>
          <Input id="edit-name" invalid={!!errors.name} {...register('name')} />
        </Field>
        <Field label="Email" htmlFor="edit-email" error={errors.email?.message}>
          <Input id="edit-email" type="email" invalid={!!errors.email} {...register('email')} />
        </Field>
        <button type="submit" hidden />
      </form>
    </Modal>
  );
}

const resetSchema = z
  .object({ password: passwordSchema, confirmation: z.string() })
  .refine((v) => v.password === v.confirmation, { message: 'Password tidak sama', path: ['confirmation'] });

type ResetForm = z.infer<typeof resetSchema>;

function ResetPasswordDialog({ user, self, onClose }: { user: User; self: boolean; onClose: () => void }) {
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ResetForm>({ resolver: zodResolver(resetSchema) });

  const resetPassword = useMutation({
    mutationFn: ({ password }: ResetForm) => api.post<User>(`/users/${user.id}/reset-password`, { password }),
    onSuccess: () => {
      toast.success(self ? 'Password diganti. Silakan masuk kembali.' : `Password ${user.name} diganti`);
      onClose();
      if (self) useAuthStore.getState().logout();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  const submit = handleSubmit((v) => resetPassword.mutate(v));

  return (
    <Modal
      open
      onClose={onClose}
      size="sm"
      title={`Reset password ${user.name}`}
      description={
        self
          ? 'Anda akan keluar dan perlu masuk lagi dengan password baru.'
          : 'Staff ini akan keluar dari semua perangkat. Sampaikan password barunya secara langsung.'
      }
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Batal
          </Button>
          <Button loading={resetPassword.isPending} onClick={submit}>
            Simpan password
          </Button>
        </>
      }
    >
      <form className="space-y-4" onSubmit={submit} noValidate>
        <Field label="Password baru" htmlFor="new-password" error={errors.password?.message} hint="Min. 8 karakter, berisi huruf & angka">
          <Input id="new-password" type="password" autoComplete="new-password" invalid={!!errors.password} {...register('password')} />
        </Field>
        <Field label="Ulangi password baru" htmlFor="confirm-password" error={errors.confirmation?.message}>
          <Input id="confirm-password" type="password" autoComplete="new-password" invalid={!!errors.confirmation} {...register('confirmation')} />
        </Field>
        <button type="submit" hidden />
      </form>
    </Modal>
  );
}
