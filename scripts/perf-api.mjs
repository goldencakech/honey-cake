/**
 * Mengukur waktu respons API dan menulis docs/laporan-performa-api.md.
 *
 *   npm run perf              endpoint publik
 *   npm run perf -- --staff   ditambah endpoint staff (email & password admin diminta di terminal)
 *
 * Hanya mengirim GET (dan satu login), jadi data tidak berubah. Password dan token tidak disimpan.
 * Alamat lain: PERF_BASE_URL=http://localhost:8000/api/v1 npm run perf
 */
import { execSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { createInterface } from 'node:readline';
import { fileURLToPath } from 'node:url';

const BASE = (process.env.PERF_BASE_URL ?? 'https://order.rolland.my.id/api/v1').replace(/\/$/, '');
const OUT = fileURLToPath(new URL('../docs/laporan-performa-api.md', import.meta.url));
const TARGET_MS = 500;
const SAMPLES = 40;
const LOAD = { users: 10, requests: 200 };
const staffMode = process.argv.includes('--staff');

async function askLogin() {
  const rl = createInterface({ input: process.stdin, output: process.stdout, terminal: true });
  const lines = rl[Symbol.asyncIterator]();
  process.stdout.write('Email admin: ');
  const email = (await lines.next()).value ?? '';
  process.stdout.write('Password (tidak ditampilkan): ');
  rl._writeToOutput = () => {}; // Ketikan password tidak ditampilkan.
  const password = (await lines.next()).value ?? '';
  rl.close();
  process.stdout.write('\n');
  return { email: email.trim(), password };
}

async function request(path, token) {
  const started = performance.now();
  try {
    const response = await fetch(BASE + path, {
      headers: { Accept: 'application/json', ...(token && { Authorization: `Bearer ${token}` }) },
      signal: AbortSignal.timeout(15_000),
    });
    const body = await response.text();
    return { ms: performance.now() - started, status: response.status, body };
  } catch (error) {
    return { ms: performance.now() - started, status: 0, body: String(error) };
  }
}

const percentile = (sorted, p) => sorted[Math.max(0, Math.ceil((p / 100) * sorted.length) - 1)];

function summarize(name, path, expected, results) {
  const ms = results.map((r) => r.ms).sort((a, b) => a - b);
  return {
    name,
    path,
    count: ms.length,
    avg: ms.reduce((a, b) => a + b, 0) / ms.length,
    p50: percentile(ms, 50),
    p95: percentile(ms, 95),
    max: ms.at(-1),
    slow: ms.filter((v) => v >= TARGET_MS).length,
    failed: results.filter((r) => r.status !== expected).length,
  };
}

async function measure({ name, path, label = path, expected = 200, token }) {
  const at = (i) => (typeof path === 'function' ? path(i) : path);
  await request(at(0), token); // Pemanasan: sambungan HTTPS pertama tidak dihitung.
  const results = [];
  for (let i = 1; i <= SAMPLES; i++) results.push(await request(at(i), token));
  const row = summarize(name, label, expected, results);
  console.log(`${name.padEnd(38)} p95 ${row.p95.toFixed(0)} ms, gagal ${row.failed}`);
  return row;
}

async function measureLoad(name, path) {
  const results = [];
  let next = 0;
  const started = performance.now();
  await Promise.all(
    Array.from({ length: LOAD.users }, async () => {
      while (next++ < LOAD.requests) results.push(await request(path));
    }),
  );
  const seconds = (performance.now() - started) / 1000;
  const row = { ...summarize(name, path, 200, results), rps: results.length / seconds };
  console.log(`${name.padEnd(38)} p95 ${row.p95.toFixed(0)} ms, ${row.rps.toFixed(0)} permintaan/detik, gagal ${row.failed}`);
  return row;
}

const passed = (row) => row.failed === 0 && row.p95 < TARGET_MS;
const ms = (value) => value.toFixed(0);
const line = (row, extra = []) =>
  `| ${[row.name, `\`${row.path}\``, row.count, ms(row.avg), ms(row.p50), ms(row.p95), ms(row.max), row.slow, row.failed, ...extra, passed(row) ? 'Lulus' : '**Tidak lulus**'].join(' | ')} |`;
const table = (rows, extraHead = [], extra = () => []) =>
  [
    `| ${['Pengujian', 'Endpoint', 'Jumlah', 'Rata-rata', 'Median', 'p95', 'Terlama', `≥ ${TARGET_MS} ms`, 'Gagal', ...extraHead, 'Hasil'].join(' | ')} |`,
    `| --- | --- |${' ---: |'.repeat(7 + extraHead.length)} --- |`,
    ...rows.map((row) => line(row, extra(row))),
  ].join('\n');

let staffToken = null;
if (staffMode) {
  const login = await askLogin();
  const response = await fetch(`${BASE}/auth/login`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify(login),
  });
  const body = await response.json();
  if (!response.ok) {
    console.error(`Login gagal: ${body.error?.message ?? response.status}`);
    process.exit(1);
  }
  staffToken = body.data.accessToken;
}

const first = await request('/menus?limit=1');
const menuId = first.status === 200 ? JSON.parse(first.body).data[0]?.id : null;
if (!menuId) {
  console.error(`API tidak bisa diukur: ${BASE}/menus menjawab ${first.status}.`);
  process.exit(1);
}

const publicTests = [
  { name: 'Health check + Firestore', path: '/health' },
  { name: 'Daftar kategori', path: '/categories' },
  { name: 'Daftar menu', path: '/menus?limit=50' },
  // Nilai limit selalu berbeda, sehingga jawaban diambil dari Firestore, bukan dari cache.
  { name: 'Daftar menu, tanpa cache', path: (i) => `/menus?limit=${50 + i}`, label: '/menus?limit=N' },
  { name: 'Cari menu + filter, tanpa cache', path: (i) => `/menus?q=latte&isAvailable=true&limit=${50 + i}`, label: '/menus?q=latte&isAvailable=true&limit=N' },
  { name: 'Detail menu', path: `/menus/${menuId}`, label: '/menus/{id}' },
  { name: 'Tanpa token ditolak (401)', path: '/sessions', expected: 401 },
];
const staffTests = [
  { name: 'Profil (cek JWT)', path: '/auth/me' },
  { name: 'Daftar meja', path: '/tables' },
  { name: 'Daftar pesanan', path: '/orders?limit=20' },
  { name: 'Tagihan menunggu', path: '/sessions?status=BILL_REQUESTED&withOrders=1' },
  { name: 'Daftar akun', path: '/users' },
  { name: 'Ringkasan dashboard', path: '/dashboard/summary' },
  { name: 'Grafik penjualan 7 hari', path: '/dashboard/sales?days=7' },
  { name: 'Laporan harian', path: '/reports/daily' },
].map((test) => ({ ...test, token: staffToken }));

const startedAt = new Date();
const publicRows = [];
for (const test of publicTests) publicRows.push(await measure(test));
const staffRows = [];
if (staffToken) for (const test of staffTests) staffRows.push(await measure(test));
const loadRows = [await measureLoad('Daftar menu', '/menus?limit=50'), await measureLoad('Daftar kategori', '/categories')];

const all = [...publicRows, ...staffRows, ...loadRows];
const total = all.reduce((sum, row) => sum + row.count, 0);
const slow = all.reduce((sum, row) => sum + row.slow, 0);
const failed = all.reduce((sum, row) => sum + row.failed, 0);
const slowest = all.reduce((a, b) => (b.p95 > a.p95 ? b : a));
const commit = execSync('git rev-parse --short HEAD', { encoding: 'utf8' }).trim();
const time = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Asia/Makassar' }).format(startedAt);

writeFileSync(
  OUT,
  `# Laporan Pengujian Performa API

Dibuat otomatis oleh \`scripts/perf-api.mjs\`. Angka di bawah adalah hasil pengukuran, bukan perkiraan.

## Ringkasan

- **Target:** waktu respons di bawah ${TARGET_MS} ms.
- **Hasil:** ${all.filter(passed).length} dari ${all.length} pengujian lulus.
- **Total permintaan:** ${total}, dengan ${total - slow} (${(((total - slow) / total) * 100).toFixed(1)}%) selesai di bawah ${TARGET_MS} ms dan ${failed} gagal.
- **p95 paling lambat:** ${ms(slowest.p95)} ms (${slowest.name}).

## Cara pengujian

| | |
| --- | --- |
| Waktu | ${time} WITA |
| Alamat | ${BASE} |
| Versi kode di komputer penguji | \`${commit}\` |
| Lokasi penguji | Komputer pengembang lewat internet, jadi waktu jaringan ikut terhitung |
| Alat | Node.js ${process.version} |

- Setiap endpoint dipanggil ${SAMPLES} kali berurutan, setelah satu panggilan pemanasan yang tidak dihitung.
- Uji beban memakai ${LOAD.users} pengguna bersamaan dengan total ${LOAD.requests} permintaan per endpoint.
- Waktu dihitung dari permintaan dikirim sampai seluruh jawaban diterima.
- **p95** berarti 95% permintaan selesai dalam waktu itu atau lebih cepat.
- **Lulus** bila p95 di bawah ${TARGET_MS} ms dan semua status HTTP sesuai harapan.

## Endpoint publik

Semua waktu dalam milidetik.

${table(publicRows)}
${staffRows.length ? `\n## Endpoint staff (dengan JWT)\n\n${table(staffRows)}\n` : ''}
## Uji beban ringan (${LOAD.users} pengguna bersamaan)

${table(loadRows, ['Permintaan/detik'], (row) => [row.rps.toFixed(0)])}

## Batasan

- Daftar menu disimpan di cache selama 60 detik. Baris "tanpa cache" menunjukkan waktu saat data diambil dari Firestore.
- Hanya permintaan baca (GET) yang diukur, supaya data asli tidak berubah. Membuat pesanan dan pembayaran tidak diukur.${staffRows.length ? '' : '\n- Endpoint staff belum diukur. Jalankan `npm run perf -- --staff` untuk menambahkannya.'}
- Hasil bergantung pada jaringan penguji dan kondisi server saat itu.

## Mengulang pengujian

\`\`\`bash
npm run perf
npm run perf -- --staff
\`\`\`
`,
);
console.log(`\nLaporan ditulis ke ${OUT}`);
