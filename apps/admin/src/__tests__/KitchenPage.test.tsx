import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import type { Order, Role } from '@honeycake/shared';
import { KitchenPage } from '../pages/KitchenPage';
import { api } from '../lib/api';
import { useAuthStore } from '../stores/auth';

vi.mock('../lib/api', () => ({ api: { page: vi.fn(), patch: vi.fn(), get: vi.fn() } }));

function order(overrides: Partial<Order>): Order {
  return {
    id: 'o1',
    sessionId: 's1',
    tableNumber: null,
    channel: 'TAKEAWAY',
    pickupCode: 'AB12CD',
    orderItems: [{ menuId: 'm1', name: 'Honey Cake', unitPrice: 24000, quantity: 1, lineTotal: 24000, notes: null, selectedVariants: [] }],
    subtotal: 24000,
    orderStatus: 'READY',
    statusHistory: [],
    createdAt: new Date().toISOString(),
    ...overrides,
  };
}

const TAKEAWAY = order({});
const ONLINE = order({ id: 'o2', sessionId: 's2', channel: 'ONLINE', platform: 'GRABFOOD', externalOrderId: 'GR-9', pickupCode: null });
const DINE_IN = order({ id: 'o3', sessionId: 's3', channel: 'DINE_IN', tableNumber: 4, pickupCode: null });

function renderKitchen(role: Role) {
  useAuthStore.setState({ token: 't', user: { id: 'u1', name: 'Staf', email: 'staf@example.test', role } as never });
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <KitchenPage />
    </QueryClientProvider>,
  );
}

describe('KitchenPage serah terima bungkus/online', () => {
  beforeEach(() => {
    vi.mocked(api.page).mockReset();
    vi.mocked(api.patch).mockReset().mockResolvedValue({});
  });

  it('dapur menyerahkan bungkus & online lewat endpoint handover; dine-in tetap untuk pelayan', async () => {
    let items = [TAKEAWAY, ONLINE, DINE_IN];
    vi.mocked(api.page).mockImplementation(async () => ({ items, nextCursor: null }) as never);
    renderKitchen('kitchen');

    expect(await screen.findByRole('button', { name: 'Sudah diambil' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Diserahkan ke driver' })).toBeInTheDocument();
    // Dine-in READY hanya "Sudah diantar" oleh pelayan.
    expect(screen.queryByRole('button', { name: 'Sudah diantar' })).not.toBeInTheDocument();

    items = [ONLINE, DINE_IN];
    await userEvent.click(screen.getByRole('button', { name: 'Sudah diambil' }));
    let dialog = await screen.findByRole('dialog');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Sudah diambil' }));
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/orders/o1/handover', { pickupCode: 'AB12CD' }));
    // Setelah serah terima papan dimuat ulang dan kartu bungkus hilang.
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Sudah diambil' })).not.toBeInTheDocument());

    await userEvent.click(screen.getByRole('button', { name: 'Diserahkan ke driver' }));
    dialog = await screen.findByRole('dialog');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Diserahkan ke driver' }));
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/orders/o2/handover', {}));
    expect(api.patch).not.toHaveBeenCalledWith(expect.stringContaining('/status'), expect.anything());
  });

  it('papan hanya meminta pesanan aktif (DELIVERED tidak tampil)', async () => {
    vi.mocked(api.page).mockResolvedValue({ items: [], nextCursor: null });
    renderKitchen('waiter');

    await waitFor(() => expect(api.page).toHaveBeenCalledWith('/orders', { status: 'PENDING,PREPARING,READY', limit: 100 }));
  });

  it('pelayan tetap menandai dine-in diantar lewat status', async () => {
    vi.mocked(api.page).mockResolvedValue({ items: [DINE_IN], nextCursor: null });
    renderKitchen('waiter');

    await userEvent.click(await screen.findByRole('button', { name: 'Sudah diantar' }));
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/orders/o3/status', { status: 'DELIVERED' }));
  });
});
