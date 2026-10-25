import { beforeEach, describe, expect, it } from 'vitest';
import { cartCount, cartTotal, useCartStore, type NewCartItem } from '../stores/cart';

const cake: NewCartItem = {
  menuId: 'mnuCake',
  name: 'Honey Spiced Cake',
  basePrice: 35000,
  variants: [{ name: 'Ukuran', label: 'Large', extraPrice: 10000 }],
  quantity: 2,
  notes: 'Potong dua',
  imageUrl: null,
};

describe('cart store', () => {
  beforeEach(() => {
    localStorage.clear();
    useCartStore.setState({ bySession: {} });
  });

  it('menggabungkan item dengan menu, varian, dan catatan yang sama', () => {
    const { add } = useCartStore.getState();
    add('s1', cake);
    add('s1', { ...cake, quantity: 1 });

    const items = useCartStore.getState().bySession.s1;
    expect(items).toHaveLength(1);
    expect(items[0].quantity).toBe(3);
  });

  it('memisahkan item dengan varian berbeda dan menghitung total termasuk extra price', () => {
    const { add } = useCartStore.getState();
    add('s1', cake);
    add('s1', { ...cake, variants: [{ name: 'Ukuran', label: 'Regular', extraPrice: 0 }], quantity: 1 });

    const items = useCartStore.getState().bySession.s1;
    expect(items).toHaveLength(2);
    expect(cartCount(items)).toBe(3);
    expect(cartTotal(items)).toBe(2 * 45000 + 35000);
  });

  it('keranjang terpisah per sesi meja dan bisa dikosongkan', () => {
    const { add, clear } = useCartStore.getState();
    add('s1', cake);
    add('s2', { ...cake, quantity: 5 });

    clear('s1');
    expect(useCartStore.getState().bySession.s1).toBeUndefined();
    expect(useCartStore.getState().bySession.s2[0].quantity).toBe(5);
  });

  it('quantity 0 menghapus item dan dibatasi maksimum 50', () => {
    const { add, setQuantity } = useCartStore.getState();
    add('s1', cake);
    const key = useCartStore.getState().bySession.s1[0].key;

    setQuantity('s1', key, 99);
    expect(useCartStore.getState().bySession.s1[0].quantity).toBe(50);

    setQuantity('s1', key, 0);
    expect(useCartStore.getState().bySession.s1).toHaveLength(0);
  });
});
