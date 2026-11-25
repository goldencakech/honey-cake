# HoneyCake — Smart Self-Ordering Café

Implementasi dokumen **SRS/SDS v2** HoneyCake: pemesanan mandiri lewat QR Code meja dengan arsitektur
*decoupled* — **Laravel REST API** + **dua aplikasi React** + **Firebase Firestore**.
Tampilan memakai gaya **Warm & Earthy Minimalist** (cokelat kayu, beige, krem, hijau zaitun).

```
honeycake/
├── apps/customer/      React + Vite PWA, mobile-first (pelanggan)          :5173
├── apps/admin/         React + Vite, desktop-first (waiter/dapur/kasir/admin) :5174
├── packages/shared/    tema Tailwind earthy, komponen UI, tipe, API client
├── server/             Laravel 13 REST API (/api/v1), tanpa Eloquent       :8000
├── firestore.rules     deny all — hanya backend yang mengakses Firestore
└── firestore.indexes.json
```

## Prasyarat

- PHP 8.3+ dan Composer
- Node.js 20+ dan npm
- Java 11+ untuk Firestore Emulator (macOS: `brew install openjdk@21`; `scripts/with-java.sh` otomatis memakainya)

PHP **tidak** butuh ekstensi gRPC: backend mengakses Firestore lewat **REST API**
(`server/app/Support/Firestore`).

## Menjalankan secara lokal

```bash
npm install
```

```bash
cd server && composer install && cp .env.example .env && php artisan key:generate
```

Isi `JWT_SECRET` di `server/.env` (minimal 32 karakter):

```bash
php -r "echo bin2hex(random_bytes(32));"
```

Jalankan emulator, API, dan kedua aplikasi sekaligus:

```bash
npm run dev:emulator
```

Kalau `server/.env` sudah diarahkan ke Firestore asli (`FIRESTORE_EMULATOR_HOST` kosong dan `FIREBASE_CREDENTIALS` terisi), jalankan tanpa emulator:

```bash
npm run dev
```

Di terminal lain, isi data demo (akun staff, 4 kategori, 14 menu, 10 meja):

```bash
npm run seed
```

| Akun demo | Role |
| --- | --- |
| admin@honeycake.com | Admin |
| waiter@honeycake.com | Waiter |
| kitchen@honeycake.com | Dapur |
| kasir@honeycake.com | Kasir |

Password semua akun demo = nilai `SEED_PASSWORD` di `server/.env`.

### Alur demo

1. Buka http://localhost:5174, masuk sebagai waiter/admin → **Meja & QR** → *Buat sesi* → QR muncul.
2. Pindai QR dengan HP (atau buka URL di bawah QR). Untuk HP di Wi-Fi yang sama, ganti `localhost` dengan
   IP laptop di `apps/customer/.env` (`VITE_API_URL`), `server/.env` (`CUSTOMER_APP_URL`, `CORS_ALLOWED_ORIGINS`),
   lalu jalankan API dengan `php artisan serve --host=0.0.0.0`.
3. Pelanggan memesan, pesan susulan, memantau status (diperbarui otomatis tiap 5 detik).
4. **Papan Dapur**: Menunggu → Disiapkan → Siap Diantar → Diantar.
5. Pelanggan **Minta Tagihan** + pilih metode → pemesanan terkunci.
6. Untuk **E-Wallet/M-Banking**, pelanggan lanjut ke Midtrans Snap; notifikasi server terverifikasi menutup sesi otomatis.
   Untuk **Tunai**, kasir mengonfirmasi pembayaran dan menutup sesi. Keduanya mencatat payment + `daily_stats`
   dalam satu transaksi dan mengosongkan meja.

### Midtrans Sandbox

Atur `MIDTRANS_SERVER_KEY` dan `MIDTRANS_IS_PRODUCTION=false` di `server/.env`. Pilih metode E-Wallet atau
M-Banking pada tagihan pelanggan untuk membuka checkout Snap; metode Tunai tetap dibayar di kasir. Di dashboard
Midtrans, atur Payment Notification URL ke `https://<api-public>/api/v1/payments/midtrans/notification`.
URL notifikasi harus dapat diakses Midtrans (gunakan HTTPS atau tunnel saat pengembangan lokal). Sesi online
hanya ditutup setelah backend memverifikasi signature, jumlah, dan status notifikasi; jangan menganggap redirect
kembali dari browser sebagai bukti pembayaran. Client Key tidak diperlukan untuk alur redirect ini.

## Pengujian

```bash
npm run test:api
```

Menjalankan 37 test PHPUnit (TC-AUTH-01..04, TC-RBAC-01, TC-SES-01/02, TC-ORD-01..03, TC-PAY-01, TC-SRC-01,
serta evaluasi JWT: token dimodifikasi, `alg: none`, kedaluwarsa, logout, rate limit) terhadap
Firestore Emulator yang dijalankan otomatis. Bila emulator sudah berjalan: `cd server && php artisan test`.

```bash
npm test
```

Vitest + React Testing Library: store keranjang, kartu menu, dan form login.

## Memakai Firestore asli

1. Buat project Firebase, aktifkan Firestore (lokasi `asia-southeast2`).
2. Unduh JSON service account (jangan di-commit) lalu di `server/.env`:
   ```
   FIREBASE_PROJECT_ID=<project-id>
   FIRESTORE_EMULATOR_HOST=
   FIREBASE_CREDENTIALS=/path/ke/service-account.json
   ```
3. Deploy rules dan composite index:
   ```bash
   npx firebase deploy --only firestore:rules,firestore:indexes --project <project-id>
   ```
4. `php artisan honeycake:seed` (tanpa `--fresh`, yang hanya untuk emulator).
5. Jalankan scheduler untuk merapikan sesi kedaluwarsa: `php artisan schedule:work`.

## Catatan implementasi

- **Real-time**: memakai cadangan resmi dari SDS 3.6 — polling REST 5 detik (TanStack Query `refetchInterval`).
  Kontrak API tidak berubah, sehingga Laravel Reverb + Echo dapat ditambahkan kemudian.
- **Gambar menu**: field `imageUrl` (mis. URL Cloudinary). Tanpa gambar, ditampilkan ilustrasi ikon bernuansa earthy.
- **UI staff** memakai komponen Tailwind sendiri (bukan Ant Design) agar gaya earthy konsisten di kedua aplikasi.
- Endpoint tambahan di luar tabel 3.3: `GET /sessions/{id}`, `POST /sessions/{id}/rotate-token`,
  `POST /sessions/{id}/force-close` (FR-014), `PATCH /orders/{id}/approve` (persetujuan pesanan pertama),
  `POST /sessions/{id}/payment` (kasir membuat atau mengambil ulang link Midtrans).
- QR baru juga bisa dibuat saat sesi BILL_REQUESTED, sehingga pelanggan yang kehilangan tab dapat masuk lagi dan
  melanjutkan pembayaran. Layar kasir menampilkan link Midtrans yang masih menunggu pembayaran.
- Pembayaran E-Wallet/M-Banking memakai Midtrans Snap; `CASH` tetap dibayar langsung di kasir.
