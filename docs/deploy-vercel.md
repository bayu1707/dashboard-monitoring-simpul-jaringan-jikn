# Deploy ke Vercel

Dashboard dipasang sebagai **dua proyek Vercel** dari repository yang sama:

| Proyek | Root Directory | Isi |
|---|---|---|
| API (Laravel) | `backend` | `backend/api/index.php` dijalankan runtime `vercel-php@0.8.0` (PHP 8.4), lihat `backend/vercel.json`. |
| Dashboard (Nuxt) | `frontend` | Framework Nuxt terdeteksi otomatis. |

## Proyek API (`backend`)

- Framework Preset: **Other**. Biarkan Build/Install/Output Command kosong.
- Settings → Build and Deployment → Root Directory: aktifkan **Include files outside of the Root Directory in the Build Step**. Skrip `composer run vercel` menyalin `../public/data` ke `backend/dashboard-data` saat build; tanpa opsi ini build gagal dengan pesan yang jelas.
- Environment Variables:
  - `SIKN_API_KEY`: key API SIKN (rahasia, diisi pemilik key).
  - `FRONTEND_ORIGINS`: alamat dashboard, mis. `https://nama-dashboard.vercel.app` (pisahkan dengan koma bila lebih dari satu).
  - Opsional: `APP_KEY` (`php artisan key:generate --show`), `SIKN_API_CACHE_TTL` (bawaan 600 detik).
- `backend/api/index.php` sudah mengisi nilai bawaan untuk Vercel bila belum diatur: `APP_ENV=production`, `APP_DEBUG=false`, cache/log/view di `/tmp`, `SIKN_API_PUBLIC=true`.

## Proyek Dashboard (`frontend`)

- Framework Preset: **Nuxt.js**. Node.js 24.x.
- Environment Variables:
  - `NUXT_PUBLIC_API_BASE`: alamat API + `/api/v1`, mis. `https://nama-api.vercel.app/api/v1`.
  - `NUXT_PUBLIC_DEFAULT_DATA=sikn` agar tampilan bawaan memakai data asli SIKN (`pilot` = data simulasi).

## Catatan

- Cache API SIKN disimpan di `/tmp` tiap instance Vercel, jadi permintaan pertama setelah instance baru menyala lebih lambat (±2–4 detik).
- Firewall SIKN menolak klien HTTP tanpa identitas; backend mengirim User-Agent `DashboardSimpulJIKN/1.0`. Bila server Vercel ditolak (pesan "Firewall SIKN menolak permintaan"), minta pengelola SIKN mengizinkan akses server-ke-server.
- Paket Vercel Hobby hanya untuk penggunaan pribadi non-komersial. Untuk layanan resmi ANRI gunakan paket berbayar atau server ANRI (PHP-FPM multi-worker).
