<?php

namespace Tests\Feature;

class MenuSearchTest extends FeatureTestCase
{
    /** TC-SRC-01 */
    public function test_menu_search_filter_and_cursor_pagination(): void
    {
        $dessert = $this->category('Dessert');
        $drink = $this->category('Minuman');

        $this->menu(['name' => 'Honey Spiced Cake', 'categoryId' => $dessert['id']]);
        $this->menu(['name' => 'Burnt Cheesecake', 'categoryId' => $dessert['id']]);
        $this->menu(['name' => 'Carrot Cake', 'categoryId' => $dessert['id'], 'isAvailable' => false]);
        $this->menu(['name' => 'Honey Latte', 'categoryId' => $drink['id']]);
        $this->menu(['name' => 'Americano', 'categoryId' => $drink['id']]);

        // Kata kunci (prefix kata)
        $names = fn ($r) => array_column($r->json('data'), 'name');
        $this->assertSame(['Carrot Cake', 'Honey Spiced Cake'], $names($this->getJson('/api/v1/menus?q=cak')));
        $this->assertSame(['Honey Latte', 'Honey Spiced Cake'], $names($this->getJson('/api/v1/menus?q=HONEY')));
        // Prefix nama multi-kata
        $this->assertSame(['Honey Spiced Cake'], $names($this->getJson('/api/v1/menus?q=honey%20sp')));
        // Filter kategori + ketersediaan
        $this->assertSame(['Burnt Cheesecake', 'Honey Spiced Cake'], $names($this->getJson("/api/v1/menus?categoryId={$dessert['id']}&isAvailable=true")));
        $this->assertSame(['Carrot Cake'], $names($this->getJson('/api/v1/menus?isAvailable=false')));

        // Pagination kursor, terurut nama
        $page1 = $this->getJson('/api/v1/menus?limit=2')->assertOk();
        $this->assertSame(['Americano', 'Burnt Cheesecake'], $names($page1));
        $cursor = $page1->json('meta.nextCursor');
        $this->assertNotNull($cursor);

        $page2 = $this->getJson("/api/v1/menus?limit=2&cursor={$cursor}");
        $this->assertSame(['Carrot Cake', 'Honey Latte'], $names($page2));
        $page3 = $this->getJson('/api/v1/menus?limit=2&cursor='.$page2->json('meta.nextCursor'));
        $this->assertSame(['Honey Spiced Cake'], $names($page3));
        $this->assertNull($page3->json('meta.nextCursor'));
    }

    public function test_admin_crud_menu_with_soft_delete(): void
    {
        $admin = $this->staff('admin')['token'];
        $kitchen = $this->staff('kitchen')['token'];
        $cat = $this->category();

        $id = $this->as($admin)->postJson('/api/v1/menus', [
            'name' => 'Es Kopi Madu',
            'categoryId' => $cat['id'],
            'price' => 27000,
            'variants' => [['name' => 'Suhu', 'options' => [['label' => 'Iced', 'extraPrice' => 0]]]],
        ])->assertCreated()->assertJsonMissingPath('data.searchKeywords')->json('data.id');

        $this->as($admin)->putJson("/api/v1/menus/{$id}", ['price' => 29000])->assertOk()->assertJsonPath('data.price', 29000);
        $this->as($kitchen)->patchJson("/api/v1/menus/{$id}/availability", ['isAvailable' => false])
            ->assertOk()->assertJsonPath('data.isAvailable', false);

        $this->getJson('/api/v1/menus?q=madu')->assertJsonCount(1, 'data');
        $this->as($admin)->deleteJson("/api/v1/menus/{$id}")->assertNoContent();
        $this->getJson('/api/v1/menus?q=madu')->assertJsonCount(0, 'data');
        $this->assertError($this->getJson("/api/v1/menus/{$id}"), 404, 'NOT_FOUND');
    }
}
