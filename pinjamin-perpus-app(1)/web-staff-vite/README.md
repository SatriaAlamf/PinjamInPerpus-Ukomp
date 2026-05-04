# PinjamIn Perpus - Web Staff (Vite)

Dashboard web untuk operasional pustaka (staff/admin), dibangun dengan Vue 3 + TypeScript + Pinia + Vue Router.

## Tujuan Folder Ini

- Menjadi frontend manajemen data pustaka untuk staff.
- Menyediakan alur autentikasi staff, manajemen buku, member, transaksi, denda, review, laporan, dan notifikasi.
- Menjaga konsistensi kontrak API dengan backend Laravel.

## Stack Utama

- Vue 3 + Composition API
- TypeScript
- Vite (rolldown-vite)
- Pinia (state management)
- Vue Router
- Axios
- Tailwind CSS
- Chart.js

## Struktur Proyek

```
src/
	components/
		common/      # Komponen UI reusable
		charts/      # Komponen chart
		layout/      # Main layout, header, sidebar
	router/        # Konfigurasi route + guard auth
	services/      # HTTP/API layer per domain
	stores/        # Pinia stores
	types/         # TypeScript shared types
	views/         # Halaman fitur
```

## Menjalankan Proyek

Prasyarat:
- Node.js 18+
- npm 9+

Instalasi:

```bash
npm install
```

Development server:

```bash
npm run dev
```

Build produksi:

```bash
npm run build
```

Preview build:

```bash
npm run preview
```

## Quality Gate (Maintenance)

Type check:

```bash
npm run typecheck
```

Build check (typecheck + build):

```bash
npm run check
```

## Environment

Gunakan file `.env`:

```env
VITE_API_URL=http://localhost:8000/api
```

Catatan:
- Pastikan URL API sesuai lingkungan backend aktif.
- Untuk perangkat mobile fisik yang mengakses backend via tunnel, endpoint backend tetap harus konsisten dengan konfigurasi sistem backend.

## Pedoman Maintenance

- Tambah endpoint baru di layer `services/` terlebih dahulu, lalu gunakan dari `stores/` atau `views/`.
- Hindari pemanggilan `axios` langsung di `views/`.
- Jaga kontrak tipe respons API tetap eksplisit (`ApiResponse<T>` / `PaginatedResponse<T>`).
- Saat menambah view baru, daftarkan route di `src/router/index.ts` dan evaluasi kebutuhan `requiresAuth`.
- Pastikan perubahan lolos `npm run typecheck` sebelum merge.

## Dokumentasi Lanjutan

Lihat panduan maintenance rinci di `MAINTENANCE_GUIDE.md`.
