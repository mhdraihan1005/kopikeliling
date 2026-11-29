# KopiKuy ☕

Aplikasi web coffee shop "KopiKuy" (repo `kopikeliling`) untuk pemesanan kopi online, lengkap dengan pembayaran Midtrans, panel admin, ulasan produk, dan chatbot **AiCino** berbasis Google Gemini.

## Teknologi

| Bagian | Teknologi | Folder |
| --- | --- | --- |
| Frontend | Next.js 14 (App Router), TypeScript, Tailwind CSS, Framer Motion | `src/` |
| Backend API | Laravel 12 (PHP 8.2+), SQLite (default) | `backend/` |
| Pembayaran | Midtrans Snap + webhook | `backend/app/Http/Controllers/OrderController.php` |
| Chatbot | Google Gemini (`@google/generative-ai`) | `src/app/api/chat/route.ts` |

## Prasyarat

- Node.js 18 atau lebih baru, beserta npm
- PHP 8.2 atau lebih baru, dengan ekstensi `pdo_sqlite`, `mbstring`, `openssl`, `curl`
- Composer 2
- Akun sandbox Midtrans (gratis) dan API key Google Gemini

## Instalasi

### 1. Clone repo

```bash
git clone https://github.com/mhdraihan1005/kopikeliling.git
cd kopikeliling
```

### 2. Backend (Laravel)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate

# Buat database SQLite lalu jalankan migrasi + data awal
touch database/database.sqlite
php artisan migrate --seed

# Supaya gambar produk di storage bisa diakses dari /storage
php artisan storage:link

php artisan serve   # berjalan di http://127.0.0.1:8000
```

Isi kunci Midtrans di `backend/.env` sebelum mencoba checkout (lihat bagian [Midtrans](#midtrans)).

### 3. Frontend (Next.js)

Buka terminal baru di folder root repo:

```bash
npm install
cp .env.example .env.local
npm run dev         # berjalan di http://localhost:3000
```

Saat development, frontend otomatis memanggil backend di `http://<host>:8000`, jadi backend harus berjalan bersamaan. Untuk deploy, isi `NEXT_PUBLIC_API_URL`.

## Variabel lingkungan

### Frontend: `.env.local` (root repo)

| Variabel | Keterangan |
| --- | --- |
| `NEXT_PUBLIC_API_URL` | URL backend Laravel tanpa `/` di akhir. Kosongkan saat development (otomatis `http://<host>:8000`). |
| `GEMINI_API_KEY` | API key Google Gemini untuk chatbot AiCino. Hanya dipakai di server (route `/api/chat`). |
| `NEXT_PUBLIC_MIDTRANS_CLIENT_KEY` | Client key Midtrans, dipakai untuk memuat Snap.js di browser. |

### Backend: `backend/.env`

| Variabel | Keterangan |
| --- | --- |
| `MIDTRANS_SERVER_KEY` | Server key Midtrans. Rahasia, jangan dibagikan. |
| `MIDTRANS_IS_PRODUCTION` | `false` untuk sandbox, `true` untuk produksi. |
| `MIDTRANS_IS_SANITIZED` | Default `true`. |
| `MIDTRANS_IS_3DS` | Default `true` (3D Secure untuk kartu). |
| `DB_CONNECTION` | Default `sqlite`. Bisa diganti `mysql` beserta `DB_HOST`, `DB_DATABASE`, dll. |

## Midtrans

1. Daftar di [dashboard.sandbox.midtrans.com](https://dashboard.sandbox.midtrans.com).
2. Buka **Settings → Access Keys**, salin **Server Key** dan **Client Key**.
3. Isi `MIDTRANS_SERVER_KEY` di `backend/.env` dan `NEXT_PUBLIC_MIDTRANS_CLIENT_KEY` di `.env.local`, lalu restart kedua server.
4. Atur **Payment Notification URL** di **Settings → Payment** ke:

   ```
   https://<domain-backend>/api/webhook/midtrans
   ```

   Midtrans tidak bisa mengirim webhook ke `localhost`. Saat pengembangan lokal, pakai tunnel seperti [ngrok](https://ngrok.com) (`ngrok http 8000`) lalu gunakan URL dari ngrok.
5. Untuk uji bayar di sandbox, pakai [kartu/akun uji Midtrans](https://docs.midtrans.com/docs/testing-payment-on-sandbox).

Webhook diverifikasi dengan `signature_key` (SHA512 dari order id, status code, gross amount, dan server key), jadi server key di `.env` harus sama dengan yang ada di dashboard.

## Gemini (chatbot AiCino)

1. Buat API key di [Google AI Studio](https://aistudio.google.com/app/apikey).
2. Isi `GEMINI_API_KEY` di `.env.local`, lalu restart `npm run dev`.
3. Tanpa key ini, chatbot hanya membalas bahwa `GEMINI_API_KEY` belum diatur, sementara fitur lain tetap jalan. Model yang dipakai: `gemini-2.5-flash`.

## Akun demo

Dibuat otomatis oleh `php artisan migrate --seed`:

| Peran | Email | Password |
| --- | --- | --- |
| Admin | `admin@email.com` | `password123` |
| Customer | `customer@email.com` | `password123` |

Ganti atau hapus akun ini sebelum aplikasi dipasang di server publik.

## Menjalankan tes

```bash
# Tes backend (order, stok, webhook Midtrans)
cd backend
php artisan test

# Demo UI end-to-end (puppeteer-core + Google Chrome terpasang),
# frontend dan backend harus sudah berjalan
node tests/e2e/ui_demo.js

# Load test frontend (butuh paket autocannon: npm i -D autocannon)
node tests/load/load_test.js
```

## Struktur folder

```
.
├── src/                 # Frontend Next.js (halaman, komponen, route /api/chat)
├── public/              # Aset statis frontend
├── backend/             # API Laravel
│   ├── app/Http/Controllers/
│   ├── database/        # Migrasi dan seeder
│   ├── routes/api.php   # Daftar endpoint API
│   └── tests/
├── tests/
│   ├── e2e/             # Skrip uji UI
│   └── load/            # Load test dan hasilnya
└── docs/                # Proposal BisnisTIK KMIPN 2026, lampiran, grafik, manual book
```

## Script npm

| Perintah | Fungsi |
| --- | --- |
| `npm run dev` | Server pengembangan Next.js |
| `npm run build` | Build produksi |
| `npm run start` | Menjalankan hasil build |
| `npm run lint` | Pemeriksaan ESLint |
