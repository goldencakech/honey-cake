import { useMemo, useState, type ReactNode } from 'react';
import { Search, SearchX } from 'lucide-react';
import type { Menu } from '@honeycake/shared';
import { EmptyState, Input, LoadError, Skeleton, Switch, cn } from '@honeycake/shared/ui';
import { MenuCard } from '../components/MenuCard';
import { useCategories, useDebounced, useMenus } from '../lib/hooks';
import { useSessionStore } from '../stores/session';

export function MenuPage() {
  const [search, setSearch] = useState('');
  const [categoryId, setCategoryId] = useState<string>('');
  const [availableOnly, setAvailableOnly] = useState(false);
  const q = useDebounced(search.trim());
  const session = useSessionStore((s) => s.session);

  const categories = useCategories();
  const menus = useMenus({ q: q || undefined, categoryId: categoryId || undefined, isAvailable: availableOnly ? true : undefined });

  const categoryName = useMemo(
    () => Object.fromEntries((categories.data ?? []).map((c) => [c.id, c.name])),
    [categories.data],
  );

  // Tab "Semua" tanpa pencarian: kelompokkan per kategori sesuai urutan.
  const groups = useMemo(() => {
    const items = menus.data?.items ?? [];
    // Kategori gagal dimuat: menu tetap ditampilkan, hanya tanpa pengelompokan.
    if (q || categoryId || categories.isError) return [{ id: 'all', name: '', items }];
    return (categories.data ?? [])
      .map((c) => ({ id: c.id, name: c.name, items: items.filter((m) => m.categoryId === c.id) }))
      .filter((g) => g.items.length > 0);
  }, [menus.data, categories.data, categories.isError, q, categoryId]);

  // Gagal memuat (API mati/offline) tidak sama dengan hasil pencarian kosong.
  const failed = !menus.data && (menus.isError || menus.isPaused);
  const retry = () => {
    menus.refetch();
    if (!categories.data) categories.refetch();
  };
  const loading = menus.isLoading || (!q && !categoryId && categories.isLoading);

  return (
    <div>
      <section className="px-5 pb-2 pt-6">
        <p className="text-sm text-ink-soft">
          {session?.channel === 'TAKEAWAY' ? 'Pilih menu untuk dibungkus' : `Selamat datang di meja ${session?.tableNumber} 👋`}
        </p>
        <h1 className="mt-1 text-[1.7rem] font-semibold leading-tight">Mau menikmati apa hari ini?</h1>
      </section>

      <div className="sticky top-16 z-20 space-y-3 bg-cream/95 px-5 pb-3 pt-3 backdrop-blur-md">
        <Input
          type="search"
          placeholder="Cari kopi, kue, atau makanan…"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          leading={<Search className="size-4" />}
          aria-label="Cari menu"
          className="bg-paper"
        />
        <div className="-mx-5 flex gap-2 overflow-x-auto px-5 scrollbar-none">
          <CategoryPill active={!categoryId} onClick={() => setCategoryId('')}>
            Semua
          </CategoryPill>
          {categories.data?.map((c) => (
            <CategoryPill key={c.id} active={categoryId === c.id} onClick={() => setCategoryId(c.id)}>
              {c.name}
            </CategoryPill>
          ))}
        </div>
        <label className="flex items-center justify-between text-sm text-ink-soft">
          <span>Hanya yang tersedia</span>
          <Switch checked={availableOnly} onChange={setAvailableOnly} label="Hanya menu tersedia" />
        </label>
      </div>

      <div className="space-y-7 px-5 pt-2">
        {loading &&
          Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="h-30 w-full rounded-2xl" />)}

        {failed && (
          <LoadError title="Gagal memuat menu" error={menus.error} retrying={menus.isFetching} onRetry={retry} />
        )}

        {!loading && !failed && groups.every((g) => g.items.length === 0) && (
          <EmptyState
            icon={<SearchX className="size-6" />}
            title="Menu tidak ditemukan"
            description="Coba kata kunci lain atau pilih kategori berbeda."
          />
        )}

        {groups.map((group) => (
          <section key={group.id}>
            {group.name && (
              <h2 className="mb-3 flex items-center gap-3 text-lg font-semibold">
                {group.name}
                <span className="h-px flex-1 bg-beige" />
              </h2>
            )}
            <div className={cn('space-y-3', menus.isFetching && 'opacity-80')}>
              {group.items.map((menu: Menu) => (
                <MenuCard key={menu.id} menu={menu} categoryName={categoryName[menu.categoryId]} />
              ))}
            </div>
          </section>
        ))}
      </div>
    </div>
  );
}

function CategoryPill({ active, onClick, children }: { active: boolean; onClick: () => void; children: ReactNode }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className={cn(
        'h-10 shrink-0 cursor-pointer rounded-full border px-4 text-sm font-medium transition-colors',
        active ? 'border-wood bg-wood text-cream' : 'border-sand bg-paper text-wood-dark hover:border-wood-light/50',
      )}
    >
      {children}
    </button>
  );
}
