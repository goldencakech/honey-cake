# Rencana: Pesanan Kasir — Bungkus & Online (GoFood/GrabFood/ShopeeFood)

## Konteks
HoneyCake café POS. Backend Laravel (PHP) di atas Firestore di server/, aplikasi React di apps/admin (kasir/admin, login) dan apps/customer (tanpa login, pemesanan via QR meja /t/:token), tipe bersama di packages/shared/src/types.ts.
Branch saat ini (basis 5f8e54e) sudah menambahkan OrderChannel DINE_IN|TAKEAWAY, meja nullable, endpoint publik POST /sessions/takeaway dengan pickupCode + persetujuan staf, shift kasir, dan impor CSV GoFood/GrabFood (DeliverySalesService) yang TIDAK dihitung ke totalSales.

## Kebutuhan dosen
Transaksi tidak boleh mewajibkan meja; pesanan bungkus dan pesanan aplikasi online food (GoFood, GrabFood, ShopeeFood) harus ada dan harus muncul di laporan transaksi.

## Perubahan
1. QR hanya untuk makan di tempat (dine-in). Alur /t/:token tetap seperti sekarang.
2. Bungkus dibuat kasir: di apps/admin CashierPage tambahkan aksi "Pesanan Baru" dengan tipe Bungkus. Kasir memilih menu + qty, opsional nama pelanggan; pesanan langsung masuk dapur (tanpa persetujuan karena dibuat staf), menampilkan kode ambil (pickupCode), dan dibayar di kasir (tunai atau metode lain yang sudah ada). Tambahkan endpoint terautentikasi untuk kasir/admin (mis. POST /cashier/orders).
3. Pesanan online: tambah OrderChannel 'ONLINE' dengan field platform: 'GOFOOD'|'GRABFOOD'|'SHOPEEFOOD', externalOrderId (wajib, unik per platform), commission/deductions (opsional). Kasir memasukkannya lewat form "Pesanan Baru" yang sama dengan tipe Online: platform, ID pesanan eksternal, dan item menu. Pesanan masuk dapur dan ditandai lunas dengan metode pembayaran PLATFORM (uang diselesaikan oleh platform).
4. Laporan: pesanan bungkus dan online dicatat di payments, daily_stats, rekap menu terjual, dan laporan transaksi harian seperti dine-in, diberi label channel/platform (Meja X / Bungkus / GoFood / GrabFood / ShopeeFood). Tampilkan rincian per channel dan per platform (gross, komisi, net). Total penjualan mencakup semua channel. Rekonsiliasi kas shift (expectedCash) hanya menghitung pembayaran tunai, sehingga pembayaran PLATFORM tidak mengganggu, tetapi tetap tampil di ringkasan shift. Impor CSV tetap berfungsi, tambahkan SHOPEEFOOD, dan hindari hitung ganda: jika order_id baris CSV cocok dengan externalOrderId pesanan ONLINE yang sudah ada, lakukan rekonsiliasi/perbarui komisi alih-alih menambah penjualan.
5. Aplikasi pelanggan: hapus tombol publik "Pesan bungkus" dari ClosedPage (ClosedPage cukup memberi tahu untuk memindai QR meja atau memesan di kasir). Nonaktifkan/hapus route publik POST /sessions/takeaway, atau simpan di balik flag config yang default-nya mati. Perbarui tes terkait.
6. Tes: tambah/sesuaikan feature test PHPUnit (bungkus oleh kasir, pesanan online per platform termasuk penolakan externalOrderId duplikat, total laporan lintas channel, kas shift tidak menghitung PLATFORM, rekonsiliasi CSV tanpa hitung ganda) serta tes frontend/typecheck. Pertahankan gaya kode yang ada dan teks UI berbahasa Indonesia.

## Verifikasi
- Backend: bash scripts/with-java.sh npx firebase emulators:exec --only firestore --project demo-honeycake-test "cd server && php artisan test"
- Frontend: npx tsc -b di apps/admin dan apps/customer; npm test; npm run build
- Jangan push. Commit lokal di branch feat/kasir-bungkus-online.
