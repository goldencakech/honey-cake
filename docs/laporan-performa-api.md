# Laporan Pengujian Performa API

Dibuat otomatis oleh `scripts/perf-api.mjs`. Angka di bawah adalah hasil pengukuran, bukan perkiraan.

## Ringkasan

- **Target:** waktu respons di bawah 500 ms.
- **Hasil:** 9 dari 9 pengujian lulus.
- **Total permintaan:** 680, dengan 680 (100.0%) selesai di bawah 500 ms dan 0 gagal.
- **p95 paling lambat:** 278 ms (Daftar kategori).

## Cara pengujian

| | |
| --- | --- |
| Waktu | 23 Desember 2026 pukul 03.18 WITA |
| Alamat | https://order.rolland.my.id/api/v1 |
| Versi kode di komputer penguji | `22ace03` |
| Lokasi penguji | Komputer pengembang lewat internet, jadi waktu jaringan ikut terhitung |
| Alat | Node.js v26.13.1 |

- Setiap endpoint dipanggil 40 kali berurutan, setelah satu panggilan pemanasan yang tidak dihitung.
- Uji beban memakai 10 pengguna bersamaan dengan total 200 permintaan per endpoint.
- Waktu dihitung dari permintaan dikirim sampai seluruh jawaban diterima.
- **p95** berarti 95% permintaan selesai dalam waktu itu atau lebih cepat.
- **Lulus** bila p95 di bawah 500 ms dan semua status HTTP sesuai harapan.

## Endpoint publik

Semua waktu dalam milidetik.

| Pengujian | Endpoint | Jumlah | Rata-rata | Median | p95 | Terlama | ≥ 500 ms | Gagal | Hasil |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| Health check + Firestore | `/health` | 40 | 178 | 177 | 188 | 197 | 0 | 0 | Lulus |
| Daftar kategori | `/categories` | 40 | 177 | 175 | 195 | 223 | 0 | 0 | Lulus |
| Daftar menu | `/menus?limit=50` | 40 | 30 | 30 | 32 | 32 | 0 | 0 | Lulus |
| Daftar menu, tanpa cache | `/menus?limit=N` | 40 | 206 | 205 | 213 | 220 | 0 | 0 | Lulus |
| Cari menu + filter, tanpa cache | `/menus?q=latte&isAvailable=true&limit=N` | 40 | 177 | 176 | 190 | 200 | 0 | 0 | Lulus |
| Detail menu | `/menus/{id}` | 40 | 169 | 171 | 181 | 186 | 0 | 0 | Lulus |
| Tanpa token ditolak (401) | `/sessions` | 40 | 29 | 29 | 31 | 35 | 0 | 0 | Lulus |

## Uji beban ringan (10 pengguna bersamaan)

| Pengujian | Endpoint | Jumlah | Rata-rata | Median | p95 | Terlama | ≥ 500 ms | Gagal | Permintaan/detik | Hasil |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| Daftar menu | `/menus?limit=50` | 200 | 42 | 40 | 59 | 65 | 0 | 0 | 237 | Lulus |
| Daftar kategori | `/categories` | 200 | 212 | 201 | 278 | 485 | 0 | 0 | 46 | Lulus |

## Batasan

- Daftar menu disimpan di cache selama 60 detik. Baris "tanpa cache" menunjukkan waktu saat data diambil dari Firestore.
- Hanya permintaan baca (GET) yang diukur, supaya data asli tidak berubah. Membuat pesanan dan pembayaran tidak diukur.
- Endpoint staff belum diukur. Jalankan `npm run perf -- --staff` untuk menambahkannya.
- Hasil bergantung pada jaringan penguji dan kondisi server saat itu.

## Mengulang pengujian

```bash
npm run perf
npm run perf -- --staff
```
