<?php

namespace App\Console\Commands;

use App\Repositories\CategoryRepository;
use App\Repositories\TableRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\MenuService;
use App\Support\Firestore\FirestoreClient;
use Illuminate\Console\Command;

/**
 * Database schema / struktur data utama HoneyCake.
 *
 * Aplikasi ini menggunakan Firestore (bukan migration SQL), sehingga schema
 * didefinisikan melalui bentuk dokumen yang dibuat saat seeding dan repository.
 *
 * Koleksi utama:
 * - users: { id, name, email, password, role, isActive, createdAt, ... }
 * - categories: { id, name, sortOrder, isDeleted, createdAt, ... }
 * - menus: { id, categoryId, name, price, description, imageUrl, variants, isAvailable, ... }
 * - tables: { id, tableNumber, capacity, isActive, isDeleted, currentSessionId, createdAt }
 * - sessions: { id, tableId, startedAt, endedAt, status, customerName, ... }
 * - orders: { id, sessionId, tableId, items, status, total, createdAt, ... }
 * - payments: { id, orderId, method, amount, status, createdAt, ... }
 *
 * Data awal: akun admin pertama + staff demo, kategori, menu, dan meja.
 * Password semua akun demo diambil dari SEED_PASSWORD di .env.
 */
class SeedHoneyCake extends Command
{
    protected $signature = 'honeycake:seed {--fresh : Hapus seluruh data emulator sebelum seeding}';

    protected $description = 'Mengisi Firestore dengan data awal HoneyCake';

    public const STAFF = [
        ['Admin HoneyCake', 'admin@honeycake.com', 'admin'],
        ['Ayu Waiter', 'waiter@honeycake.com', 'waiter'],
        ['Made Kitchen', 'kitchen@honeycake.com', 'kitchen'],
        ['Budi Kasir', 'kasir@honeycake.com', 'cashier'],
    ];

    private const SIZE = ['name' => 'Ukuran', 'options' => [['label' => 'Regular', 'extraPrice' => 0], ['label' => 'Large', 'extraPrice' => 8000]]];

    private const TEMP = ['name' => 'Suhu', 'options' => [['label' => 'Iced', 'extraPrice' => 0], ['label' => 'Hot', 'extraPrice' => 0]]];

    private const SUGAR = ['name' => 'Gula', 'options' => [['label' => 'Normal', 'extraPrice' => 0], ['label' => 'Less Sugar', 'extraPrice' => 0], ['label' => 'No Sugar', 'extraPrice' => 0]]];

    public function handle(
        FirestoreClient $db,
        UserRepository $users,
        AuthService $auth,
        CategoryRepository $categories,
        MenuService $menus,
        TableRepository $tables,
    ): int {
        if ($this->option('fresh')) {
            if (! $db->isEmulator()) {
                $this->error('--fresh hanya diizinkan pada Firestore Emulator.');

                return self::FAILURE;
            }
            $db->resetEmulator();
            $this->warn('Data emulator dikosongkan.');
        }

        $password = (string) env('SEED_PASSWORD', 'HoneyCake!2026');

        foreach (self::STAFF as [$name, $email, $role]) {
            if ($users->findByEmail($email)) {
                $this->line("• {$email} sudah ada, dilewati.");

                continue;
            }
            $auth->createActive($name, $email, $password, $role);
            $this->info("✓ Akun {$role}: {$email}");
        }

        if ($categories->all() !== []) {
            $this->line('• Kategori & menu sudah ada, dilewati.');
        } else {
            $this->seedMenus($categories, $menus);
        }

        if ($tables->allActive() === []) {
            foreach (range(1, 10) as $number) {
                $tables->create([
                    'tableNumber' => $number,
                    'capacity' => $number <= 4 ? 2 : ($number <= 8 ? 4 : 6),
                    'isActive' => true,
                    'isDeleted' => false,
                    'currentSessionId' => null,
                    'createdAt' => now(),
                ]);
            }
            $this->info('✓ 10 meja dibuat.');
        }

        $menus->flush();
        $this->newLine();
        $this->info('Selesai. Login staff memakai password dari SEED_PASSWORD (.env).');

        return self::SUCCESS;
    }

    private function seedMenus(CategoryRepository $categories, MenuService $menus): void
    {
        $catalog = [
            'Kopi' => [
                ['Honey Latte', 32000, 'Espresso, susu segar, dan madu hutan Bali.', [self::TEMP, self::SIZE, self::SUGAR]],
                ['Kopi Susu Gula Aren', 28000, 'Kopi susu klasik dengan gula aren cair.', [self::TEMP, self::SIZE, self::SUGAR]],
                ['Americano', 24000, 'Double shot espresso dengan air panas.', [self::TEMP, self::SIZE]],
                ['Cappuccino', 30000, 'Espresso dengan foam susu tebal dan taburan kayu manis.', [self::SIZE]],
            ],
            'Non-Kopi' => [
                ['Matcha Oat Latte', 34000, 'Matcha Uji dengan susu oat yang lembut.', [self::TEMP, self::SIZE, self::SUGAR]],
                ['Chocolate Hazelnut', 30000, 'Cokelat pekat dengan sirup hazelnut.', [self::TEMP, self::SIZE]],
                ['Lemon Honey Tea', 22000, 'Teh hitam, perasan lemon, dan madu.', [self::TEMP, self::SUGAR]],
            ],
            'Dessert' => [
                ['Honey Spiced Cake', 35000, 'Kue bolu lembut dengan lapisan madu dan rempah kayu manis.', [['name' => 'Ukuran', 'options' => [['label' => 'Regular', 'extraPrice' => 0], ['label' => 'Large', 'extraPrice' => 10000]]]]],
                ['Banana Walnut Bread', 27000, 'Roti pisang panggang dengan kenari, disajikan hangat.', []],
                ['Burnt Cheesecake', 38000, 'Basque cheesecake dengan bagian luar karamel.', []],
                ['Croissant Almond', 29000, 'Croissant mentega isi krim almond.', []],
            ],
            'Makanan' => [
                ['Nasi Goreng Kampung', 42000, 'Nasi goreng bumbu rempah, telur mata sapi, dan kerupuk.', [['name' => 'Level Pedas', 'options' => [['label' => 'Tidak Pedas', 'extraPrice' => 0], ['label' => 'Sedang', 'extraPrice' => 0], ['label' => 'Pedas', 'extraPrice' => 0]]]]],
                ['Chicken Rice Bowl', 45000, 'Ayam panggang madu, nasi, dan sayur tumis.', [['name' => 'Tambahan', 'options' => [['label' => 'Tanpa Tambahan', 'extraPrice' => 0], ['label' => 'Telur Onsen', 'extraPrice' => 6000]]]]],
                ['French Fries', 25000, 'Kentang goreng renyah dengan saus pilihan.', [['name' => 'Saus', 'options' => [['label' => 'Sambal', 'extraPrice' => 0], ['label' => 'Mayones', 'extraPrice' => 0], ['label' => 'Truffle Mayo', 'extraPrice' => 7000]]]]],
            ],
        ];

        $order = 1;
        foreach ($catalog as $categoryName => $items) {
            $category = $categories->create(['name' => $categoryName, 'sortOrder' => $order++, 'isDeleted' => false]);

            foreach ($items as [$name, $price, $description, $variants]) {
                $menus->create([
                    'name' => $name,
                    'categoryId' => $category['id'],
                    'price' => $price,
                    'description' => $description,
                    'imageUrl' => null,
                    'variants' => $variants,
                    'isAvailable' => true,
                ]);
            }
        }

        $this->info('✓ '.count($catalog).' kategori & '.array_sum(array_map('count', $catalog)).' menu dibuat.');
    }
}
