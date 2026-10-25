import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import type { Menu } from '@honeycake/shared';
import { MenuCard } from '../components/MenuCard';

const menu: Menu = {
  id: 'm1',
  name: 'Honey Latte',
  categoryId: 'c1',
  price: 32000,
  description: 'Espresso dan madu',
  imageUrl: null,
  isAvailable: true,
  variants: [],
};

describe('MenuCard', () => {
  it('menampilkan nama, harga rupiah, dan tautan detail', () => {
    render(
      <MemoryRouter>
        <MenuCard menu={menu} />
      </MemoryRouter>,
    );

    expect(screen.getByText('Honey Latte')).toBeInTheDocument();
    expect(screen.getByText(/Rp\s?32\.000/)).toBeInTheDocument();
    expect(screen.getByRole('link')).toHaveAttribute('href', '/menu/m1');
    expect(screen.queryByText('Habis')).not.toBeInTheDocument();
  });

  it('menandai menu yang habis', () => {
    render(
      <MemoryRouter>
        <MenuCard menu={{ ...menu, isAvailable: false }} />
      </MemoryRouter>,
    );

    expect(screen.getByText('Habis')).toBeInTheDocument();
    expect(screen.getByRole('link')).toHaveAttribute('aria-disabled', 'true');
  });
});
