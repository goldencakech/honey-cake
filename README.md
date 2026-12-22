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
7. **Kasir** (bungkus maupun makan di tempat) punya dua pilihan: **Pembayaran Online** membuka checkout Midtrans
   dan menampilkan QR/link untuk pelanggan, **Cash** dikonfirmasi manual. Selama pembayaran online menunggu, tunai
   dan pembatalan pesanan ditahan sampai kasir membatalkan pembayaran online tersebut.

### Midtrans Sandbox

Atur `MIDTRANS_SERVER_KEY` (Server Key sandbox, berawalan `SB-Mid-server-`) dan `MIDTRANS_IS_PRODUCTION=false`
di `server/.env`. Pilih metode E-Wallet atau M-Banking pada tagihan pelanggan untuk membuka checkout Snap; metode
Tunai tetap dibayar di kasir. Sesi online hanya ditutup setelah backend memverifikasi signature, jumlah, dan status
notifikasi; jangan menganggap redirect kembali dari browser sebagai bukti pembayaran. Client Key tidak diperlukan
untuk alur redirect ini, dan signature notifikasi diverifikasi dengan Server Key. Bila
tidak cocok, isi notifikasi diabaikan dan status pembayaran diambil langsung dari Midtrans.

URL notifikasi harus berupa HTTPS publik yang dapat diakses Midtrans. Saat pengembangan lokal, buka tunnel ke API:

```bash
cloudflared tunnel --url http://localhost:8000   # atau: ngrok http 8000
```

Lalu isi `server/.env` dan muat ulang konfigurasi:

```bash
MIDTRANS_NOTIFICATION_URL=https://<host-tunnel>/api/v1/payments/midtrans/notification
cd server && php artisan config:clear
```

Bila `MIDTRANS_NOTIFICATION_URL` terisi, backend mengirim header `X-Override-Notification` pada setiap transaksi
Snap sehingga URL ini dipakai menggantikan setelan dashboard. Bila kosong, Midtrans memakai Payment Notification URL
di dashboard (Settings → Payment → Notification URL); isi dengan URL yang sama. URL quick tunnel berubah setiap
kali `cloudflared` dijalankan ulang, jadi perbarui `.env` (dan dashboard) setiap kali.

Di dashboard sandbox, aktifkan minimal satu metode e-wallet/QRIS dan satu bank transfer/VA di Snap Preferences.
Untuk menguji, bayar transaksi lewat simulator Midtrans (`simulator.sandbox.midtrans.com`); sesi harus tertutup
otomatis. Cek cepat endpoint: `POST` kosong ke URL notifikasi harus membalas `401 INVALID_PAYMENT_SIGNATURE`.
Tombol "Test notification" di dashboard juga akan mendapat 401/404 karena order-nya fiktif; itu normal.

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

```bash
npm run perf
```

Mengukur waktu respons API di website (target di bawah 500 ms) dan menulis
[docs/laporan-performa-api.md](docs/laporan-performa-api.md). Tambahkan `-- --staff` untuk ikut mengukur endpoint staff.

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

## Deploy dengan Docker

`compose.yaml` menjalankan `api` (Laravel + PHP-FPM), `scheduler` (sesi kedaluwarsa), dan `web` (Nginx: customer
di port 8080, admin di port 8081, `/api/v1` diteruskan ke `api`). Data tetap di Firestore asli, jadi siapkan dulu
langkah 1–3 pada bagian [Memakai Firestore asli](#memakai-firestore-asli).

```bash
bash docker/setup.sh    # membuat .env (menanyakan JSON Firebase dan kunci Midtrans), build, start, lalu cek
sudo docker compose exec api php artisan honeycake:seed    # opsional, hanya untuk Firestore yang masih kosong
```

Nilai lain ada di `.env`; petunjuknya di [.env.example](.env.example).

- **Memperbarui**: `git pull && sudo docker compose up -d --build`. Setelah mengubah `.env`: `sudo docker compose up -d`.
- **Log**: `sudo docker compose logs -f api`.
- **HTTPS**: secara bawaan port hanya terbuka di `127.0.0.1`. Setelah kedua domain mengarah ke server (port 80/443),
  isi `CUSTOMER_DOMAIN`, `ADMIN_DOMAIN`, dan `COMPOSE_PROFILES=https` di `.env`; Caddy mengurus sertifikatnya.
- **Tanpa membuka port**: pakai Cloudflare Tunnel;
  isi `TUNNEL_TOKEN`, arahkan domain customer ke `http://web:80` dan domain admin ke `http://web:81`, lalu jalankan
  `sudo docker compose --profile tunnel up -d`.
- Setelah domain aktif, sesuaikan juga `CUSTOMER_APP_URL`, `ADMIN_APP_URL`, dan `MIDTRANS_NOTIFICATION_URL`.
- **Cek API**: dokumentasi Swagger ada di `/api/documentation` pada kedua domain dan terbuka untuk umum.

## Catatan implementasi

- **Real-time**: memakai cadangan resmi dari SDS 3.6 — polling REST 5 detik (TanStack Query `refetchInterval`).
  Kontrak API tidak berubah, sehingga Laravel Reverb + Echo dapat ditambahkan kemudian.
- **Gambar menu**: field `imageUrl` (mis. URL Cloudinary). Tanpa gambar, ditampilkan ilustrasi ikon bernuansa earthy.
- **UI staff** memakai komponen Tailwind sendiri (bukan Ant Design) agar gaya earthy konsisten di kedua aplikasi.
- Endpoint tambahan di luar tabel 3.3: `GET /sessions/{id}`, `POST /sessions/{id}/rotate-token`,
  `POST /sessions/{id}/force-close` (FR-014), `PATCH /orders/{id}/approve` (persetujuan pesanan pertama),
  `POST /sessions/{id}/payment` (kasir memulai atau mengambil ulang pembayaran Midtrans),
  `POST /sessions/{id}/payment/refresh` (periksa status & catat pelunasan), `POST /sessions/{id}/payment/cancel`
  (matikan transaksi Midtrans yang dimulai kasir).
- QR baru juga bisa dibuat saat sesi BILL_REQUESTED, sehingga pelanggan yang kehilangan tab dapat masuk lagi dan
  melanjutkan pembayaran. Layar kasir menampilkan link Midtrans yang masih menunggu pembayaran.
- Pembayaran E-Wallet/M-Banking memakai Midtrans Snap; `CASH` tetap dibayar langsung di kasir.
