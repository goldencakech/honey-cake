import { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useFieldArray, useForm, type Control, type UseFormRegister, type FieldErrors } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { FolderCog, Pencil, Plus, Search, Trash2, X } from 'lucide-react';
import { errorMessage, formatRupiah, type Category, type Menu } from '@honeycake/shared';
import {
  Button,
  Card,
  EmptyState,
  Field,
  IconButton,
  Input,
  LoadError,
  MenuThumb,
  Modal,
  PageLoader,
  Select,
  Switch,
  Textarea,
  cn,
  toast,
} from '@honeycake/shared/ui';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { PageHeader } from '../components/PageHeader';
import { api } from '../lib/api';

function useDebounced<T>(value: T, delay = 300) {
  const [v, setV] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setV(value), delay);
    return () => clearTimeout(id);
  }, [value, delay]);
  return v;
}

export function MenusPage() {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [categoryId, setCategoryId] = useState('');
  const [availability, setAvailability] = useState('');
  const [editing, setEditing] = useState<Menu | 'new' | null>(null);
  const [deleting, setDeleting] = useState<Menu | null>(null);
  const [categoriesOpen, setCategoriesOpen] = useState(false);
  const q = useDebounced(search.trim());

  const categories = useQuery({ queryKey: ['categories'], queryFn: () => api.get<Category[]>('/categories') });
  const menus = useQuery({
    queryKey: ['menus', 'admin', q, categoryId, availability],
    queryFn: () => api.page<Menu>('/menus', { q, categoryId, isAvailable: availability, limit: 100 }),
    placeholderData: (prev) => prev,
  });

  const categoryName = useMemo(
    () => Object.fromEntries((categories.data ?? []).map((c) => [c.id, c.name])),
    [categories.data],
  );

  const invalidate = () => queryClient.invalidateQueries({ queryKey: ['menus'] });

  const toggle = useMutation({
    mutationFn: (menu: Menu) => api.patch<Menu>(`/menus/${menu.id}/availability`, { isAvailable: !menu.isAvailable }),
    onSuccess: (m) => {
      toast.success(`${m.name} ${m.isAvailable ? 'tersedia' : 'ditandai habis'}`);
      invalidate();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  const remove = useMutation({
    mutationFn: (menu: Menu) => api.del(`/menus/${menu.id}`),
    onSuccess: () => {
      toast.success('Menu dihapus');
      setDeleting(null);
      invalidate();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  const items = menus.data?.items ?? [];

  return (
    <>
      <PageHeader
        title="Manajemen Menu"
        description={`${items.length} menu ditampilkan`}
        actions={
          <>
            <Button variant="secondary" icon={<FolderCog className="size-4" />} onClick={() => setCategoriesOpen(true)}>
              Kategori
            </Button>
            <Button icon={<Plus className="size-4" />} onClick={() => setEditing('new')}>
              Tambah menu
            </Button>
          </>
        }
      />

      <Card className="mb-5 grid grid-cols-1 gap-3 p-4 sm:grid-cols-[1fr_200px_180px]">
        <Input
          type="search"
          placeholder="Cari nama menu…"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          leading={<Search className="size-4" />}
          aria-label="Cari menu"
        />
        <Select value={categoryId} onChange={(e) => setCategoryId(e.target.value)} aria-label="Filter kategori">
          <option value="">Semua kategori</option>
          {categories.data?.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </Select>
        <Select value={availability} onChange={(e) => setAvailability(e.target.value)} aria-label="Filter ketersediaan">
          <option value="">Semua status</option>
          <option value="true">Tersedia</option>
          <option value="false">Habis</option>
        </Select>
      </Card>

      {menus.isLoading ? (
        <PageLoader />
      ) : !menus.data && (menus.isError || menus.isPaused) ? (
        <Card>
          <LoadError title="Gagal memuat menu" error={menus.error} retrying={menus.isFetching} onRetry={() => menus.refetch()} />
        </Card>
      ) : items.length === 0 ? (
        <Card>
          <EmptyState title="Menu tidak ditemukan" description="Ubah kata kunci atau filter, atau tambahkan menu baru." />
        </Card>
      ) : (
        <>
          {/* Desktop: tabel */}
          <Card className="hidden overflow-hidden md:block">
            <table className="w-full text-sm">
              <thead className="border-b border-beige bg-cream/70 text-left text-xs uppercase tracking-[0.08em] text-ink-faint">
                <tr>
                  <th className="px-5 py-3 font-medium">Menu</th>
                  <th className="px-5 py-3 font-medium">Kategori</th>
                  <th className="px-5 py-3 text-right font-medium">Harga</th>
                  <th className="px-5 py-3 font-medium">Varian</th>
                  <th className="px-5 py-3 font-medium">Tersedia</th>
                  <th className="px-5 py-3" />
                </tr>
              </thead>
              <tbody className={cn('divide-y divide-beige/70', menus.isFetching && 'opacity-70')}>
                {items.map((menu) => (
                  <tr key={menu.id} className="transition-colors hover:bg-cream/50">
                    <td className="px-5 py-3">
                      <div className="flex items-center gap-3">
                        <MenuThumb
                          name={menu.name}
                          imageUrl={menu.imageUrl}
                          category={categoryName[menu.categoryId]}
                          className="size-11 shrink-0 rounded-lg"
                          iconClassName="size-5"
                        />
                        <div className="min-w-0">
                          <p className="font-medium text-wood-deep">{menu.name}</p>
                          <p className="max-w-xs truncate text-xs text-ink-faint">{menu.description}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-5 py-3 text-ink-soft">{categoryName[menu.categoryId] ?? '-'}</td>
                    <td className="px-5 py-3 text-right font-medium text-wood">{formatRupiah(menu.price)}</td>
                    <td className="px-5 py-3 text-xs text-ink-soft">{menu.variants.map((v) => v.name).join(', ') || '-'}</td>
                    <td className="px-5 py-3">
                      <Switch checked={menu.isAvailable} onChange={() => toggle.mutate(menu)} label={`Ketersediaan ${menu.name}`} />
                    </td>
                    <td className="px-5 py-3">
                      <div className="flex justify-end gap-1">
                        <IconButton label={`Ubah ${menu.name}`} onClick={() => setEditing(menu)} className="size-9">
                          <Pencil className="size-4" />
                        </IconButton>
                        <IconButton
                          label={`Hapus ${menu.name}`}
                          onClick={() => setDeleting(menu)}
                          className="size-9 text-ink-faint hover:bg-terracotta-soft hover:text-terracotta"
                        >
                          <Trash2 className="size-4" />
                        </IconButton>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </Card>

          {/* Mobile: kartu */}
          <div className="grid gap-3 md:hidden">
            {items.map((menu) => (
              <Card key={menu.id} className="flex gap-3 p-3">
                <MenuThumb name={menu.name} imageUrl={menu.imageUrl} className="size-20 shrink-0 rounded-xl" iconClassName="size-6" />
                <div className="min-w-0 flex-1">
                  <p className="font-display font-semibold text-wood-deep">{menu.name}</p>
                  <p className="text-xs text-ink-faint">{categoryName[menu.categoryId]}</p>
                  <p className="mt-1 text-sm font-medium text-wood">{formatRupiah(menu.price)}</p>
                  <div className="mt-2 flex items-center justify-between">
                    <Switch checked={menu.isAvailable} onChange={() => toggle.mutate(menu)} label={`Ketersediaan ${menu.name}`} />
                    <div className="flex">
                      <IconButton label="Ubah" onClick={() => setEditing(menu)} className="size-9">
                        <Pencil className="size-4" />
                      </IconButton>
                      <IconButton label="Hapus" onClick={() => setDeleting(menu)} className="size-9 text-terracotta">
                        <Trash2 className="size-4" />
                      </IconButton>
                    </div>
                  </div>
                </div>
              </Card>
            ))}
          </div>
        </>
      )}

      <MenuFormDialog menu={editing} categories={categories.data ?? []} onClose={() => setEditing(null)} onSaved={invalidate} />
      <CategoriesDialog open={categoriesOpen} onClose={() => setCategoriesOpen(false)} categories={categories.data ?? []} />
      <ConfirmDialog
        open={!!deleting}
        onClose={() => setDeleting(null)}
        title={`Hapus ${deleting?.name ?? ''}?`}
        description="Menu akan disembunyikan dari katalog (soft delete). Riwayat pesanan tetap tersimpan."
        confirmLabel="Hapus menu"
        tone="danger"
        loading={remove.isPending}
        onConfirm={() => deleting && remove.mutate(deleting)}
      />
    </>
  );
}

const menuSchema = z.object({
  name: z.string().trim().min(2, 'Nama minimal 2 karakter').max(100),
  categoryId: z.string().min(1, 'Pilih kategori'),
  price: z.coerce.number<number>().int('Harus bilangan bulat').min(0, 'Harga tidak valid').max(10_000_000),
  description: z.string().max(500).optional(),
  imageUrl: z.union([z.literal(''), z.string().url('URL tidak valid')]).optional(),
  isAvailable: z.boolean(),
  variants: z.array(
    z.object({
      name: z.string().trim().min(1, 'Nama varian wajib'),
      options: z
        .array(
          z.object({
            label: z.string().trim().min(1, 'Wajib'),
            extraPrice: z.coerce.number<number>().int().min(0, 'Min 0'),
          }),
        )
        .min(1, 'Minimal satu pilihan'),
    }),
  ),
});

export type MenuForm = z.infer<typeof menuSchema>;

function MenuFormDialog({
  menu,
  categories,
  onClose,
  onSaved,
}: {
  menu: Menu | 'new' | null;
  categories: Category[];
  onClose: () => void;
  onSaved: () => void;
}) {
  const isNew = menu === 'new';
  const current = menu && menu !== 'new' ? menu : null;

  const form = useForm<MenuForm>({ resolver: zodResolver(menuSchema) });
  const { register, control, handleSubmit, reset, formState } = form;
  const variants = useFieldArray({ control, name: 'variants' });

  useEffect(() => {
    if (!menu) return;
    reset({
      name: current?.name ?? '',
      categoryId: current?.categoryId ?? categories[0]?.id ?? '',
      price: current?.price ?? 0,
      description: current?.description ?? '',
      imageUrl: current?.imageUrl ?? '',
      isAvailable: current?.isAvailable ?? true,
      variants: current?.variants ?? [],
    });
  }, [menu, current, categories, reset]);

  const save = useMutation({
    mutationFn: (values: MenuForm) => {
      const body = { ...values, imageUrl: values.imageUrl || null, description: values.description || null };
      return isNew ? api.post<Menu>('/menus', body) : api.put<Menu>(`/menus/${current!.id}`, body);
    },
    onSuccess: (m) => {
      toast.success(isNew ? `${m.name} ditambahkan` : `${m.name} diperbarui`);
      onSaved();
      onClose();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  const errors = formState.errors;

  return (
    <Modal
      open={!!menu}
      onClose={onClose}
      size="lg"
      title={isNew ? 'Tambah menu' : `Ubah ${current?.name}`}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Batal
          </Button>
          <Button loading={save.isPending} onClick={handleSubmit((v) => save.mutate(v))}>
            Simpan menu
          </Button>
        </>
      }
    >
      <form className="grid gap-4 sm:grid-cols-2" onSubmit={handleSubmit((v) => save.mutate(v))} noValidate>
        <Field label="Nama menu" error={errors.name?.message} className="sm:col-span-2">
          <Input invalid={!!errors.name} {...register('name')} />
        </Field>
        <Field label="Kategori" error={errors.categoryId?.message}>
          <Select invalid={!!errors.categoryId} {...register('categoryId')}>
            {categories.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </Select>
        </Field>
        <Field label="Harga (Rp)" error={errors.price?.message}>
          <Input type="number" min={0} step={500} invalid={!!errors.price} {...register('price')} />
        </Field>
        <Field label="Deskripsi" className="sm:col-span-2" error={errors.description?.message}>
          <Textarea rows={3} {...register('description')} />
        </Field>
        <Field label="URL gambar (opsional)" hint="Unggah ke Cloudinary lalu tempel URL-nya." error={errors.imageUrl?.message} className="sm:col-span-2">
          <Input placeholder="https://res.cloudinary.com/…" invalid={!!errors.imageUrl} {...register('imageUrl')} />
        </Field>
        <label className="flex items-center justify-between rounded-xl bg-cream px-4 py-3 text-sm text-wood-dark sm:col-span-2">
          Tersedia untuk dipesan
          <input type="checkbox" className="size-5 accent-[var(--color-olive)]" {...register('isAvailable')} />
        </label>

        <div className="sm:col-span-2">
          <div className="mb-3 flex items-center justify-between">
            <p className="text-sm font-semibold text-wood-dark">Varian</p>
            <Button
              size="sm"
              variant="secondary"
              icon={<Plus className="size-4" />}
              onClick={() => variants.append({ name: '', options: [{ label: '', extraPrice: 0 }] })}
            >
              Tambah varian
            </Button>
          </div>
          {variants.fields.length === 0 && (
            <p className="rounded-xl border border-dashed border-sand px-4 py-5 text-center text-sm text-ink-faint">
              Belum ada varian (mis. Ukuran, Suhu, Level Pedas).
            </p>
          )}
          <div className="space-y-3">
            {variants.fields.map((field, index) => (
              <VariantEditor
                key={field.id}
                index={index}
                control={control}
                register={register}
                errors={errors}
                onRemove={() => variants.remove(index)}
              />
            ))}
          </div>
        </div>
      </form>
    </Modal>
  );
}

function VariantEditor({
  index,
  control,
  register,
  errors,
  onRemove,
}: {
  index: number;
  control: Control<MenuForm>;
  register: UseFormRegister<MenuForm>;
  errors: FieldErrors<MenuForm>;
  onRemove: () => void;
}) {
  const options = useFieldArray({ control, name: `variants.${index}.options` });
  const err = errors.variants?.[index];

  return (
    <div className="rounded-2xl border border-beige bg-cream/50 p-4">
      <div className="flex items-start gap-2">
        <Field className="flex-1" error={err?.name?.message}>
          <Input placeholder="Nama varian, mis. Ukuran" invalid={!!err?.name} {...register(`variants.${index}.name`)} />
        </Field>
        <IconButton label="Hapus varian" onClick={onRemove} className="text-ink-faint hover:text-terracotta">
          <Trash2 className="size-4" />
        </IconButton>
      </div>
      <div className="mt-3 space-y-2 pl-1">
        {options.fields.map((opt, j) => (
          <div key={opt.id} className="flex items-center gap-2">
            <Input
              placeholder="Pilihan"
              className="h-10 flex-1"
              invalid={!!err?.options?.[j]?.label}
              {...register(`variants.${index}.options.${j}.label`)}
            />
            <div className="relative w-36">
              <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-xs text-ink-faint">+Rp</span>
              <Input type="number" min={0} step={500} className="h-10 pl-11" {...register(`variants.${index}.options.${j}.extraPrice`)} />
            </div>
            <IconButton
              label="Hapus pilihan"
              disabled={options.fields.length <= 1}
              onClick={() => options.remove(j)}
              className="size-10 text-ink-faint"
            >
              <X className="size-4" />
            </IconButton>
          </div>
        ))}
        <button
          type="button"
          onClick={() => options.append({ label: '', extraPrice: 0 })}
          className="cursor-pointer text-sm font-medium text-olive hover:text-olive-dark"
        >
          + Tambah pilihan
        </button>
      </div>
    </div>
  );
}

function CategoriesDialog({ open, onClose, categories }: { open: boolean; onClose: () => void; categories: Category[] }) {
  const queryClient = useQueryClient();
  const [name, setName] = useState('');
  const [editing, setEditing] = useState<{ id: string; name: string } | null>(null);
  const [deleting, setDeleting] = useState<Category | null>(null);

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['categories'] });
    queryClient.invalidateQueries({ queryKey: ['menus'] });
  };

  const create = useMutation({
    mutationFn: () => api.post('/categories', { name }),
    onSuccess: () => {
      setName('');
      toast.success('Kategori ditambahkan');
      refresh();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  const rename = useMutation({
    mutationFn: (c: { id: string; name: string }) => api.put(`/categories/${c.id}`, { name: c.name }),
    onSuccess: () => {
      setEditing(null);
      refresh();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  const remove = useMutation({
    mutationFn: (c: Category) => api.del(`/categories/${c.id}`),
    onSuccess: () => {
      setDeleting(null);
      toast.success('Kategori dihapus');
      refresh();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  return (
    <Modal open={open} onClose={onClose} title="Kategori menu" description="Urutan kategori mengikuti urutan pada katalog pelanggan.">
      <form
        className="flex gap-2"
        onSubmit={(e) => {
          e.preventDefault();
          if (name.trim().length >= 2) create.mutate();
        }}
      >
        <Input placeholder="Nama kategori baru" value={name} onChange={(e) => setName(e.target.value)} />
        <Button type="submit" loading={create.isPending} disabled={name.trim().length < 2}>
          Tambah
        </Button>
      </form>
      <ul className="mt-4 divide-y divide-beige">
        {categories.map((c) => (
          <li key={c.id} className="flex items-center gap-2 py-2.5">
            {editing?.id === c.id ? (
              <>
                <Input value={editing.name} onChange={(e) => setEditing({ ...editing, name: e.target.value })} className="h-10" autoFocus />
                <Button size="sm" loading={rename.isPending} onClick={() => rename.mutate(editing)}>
                  Simpan
                </Button>
              </>
            ) : (
              <>
                <span className="flex-1 text-sm text-ink">{c.name}</span>
                <IconButton label={`Ubah ${c.name}`} onClick={() => setEditing({ id: c.id, name: c.name })} className="size-9">
                  <Pencil className="size-4" />
                </IconButton>
                <IconButton label={`Hapus ${c.name}`} onClick={() => setDeleting(c)} className="size-9 text-ink-faint hover:text-terracotta">
                  <Trash2 className="size-4" />
                </IconButton>
              </>
            )}
          </li>
        ))}
      </ul>
      <ConfirmDialog
        open={!!deleting}
        onClose={() => setDeleting(null)}
        title={`Hapus kategori ${deleting?.name ?? ''}?`}
        description="Menu dalam kategori ini tidak ikut terhapus, tetapi tidak lagi dikelompokkan."
        confirmLabel="Hapus"
        tone="danger"
        loading={remove.isPending}
        onConfirm={() => deleting && remove.mutate(deleting)}
      />
    </Modal>
  );
}
