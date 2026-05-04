# Maintenance Guide - Web Staff Vite

Panduan ini berfokus pada maintainability profesional: konsistensi arsitektur, quality gate, dan prosedur perubahan aman.

## 1) Prinsip Arsitektur

- `views/` hanya menangani presentasi + orchestration ringan.
- `stores/` menangani state lintas halaman dan flow bisnis UI.
- `services/` adalah satu-satunya layer untuk HTTP call ke backend.
- `types/` menyimpan kontrak tipe yang dipakai lintas layer.
- `components/common/` berisi komponen reusable yang tidak terikat domain.

Aturan praktis:
- Jangan panggil `axios` langsung dari `views/`.
- Jangan letakkan logic transformasi respons API kompleks di komponen UI.
- Semua endpoint baru harus dibuatkan tipe input/output eksplisit.

## 2) Konvensi Penambahan Fitur

Contoh alur untuk fitur baru:

1. Tambah kontrak tipe di `src/types/index.ts` atau file tipe terkait.
2. Tambah method di `src/services/<domain>Service.ts`.
3. Jika state dibagi lintas komponen, buat/update store di `src/stores/`.
4. Implement UI di `src/views/` dan `src/components/`.
5. Daftarkan route di `src/router/index.ts` bila halaman baru.

## 3) Routing dan Auth Guard

- `src/router/index.ts` menggunakan route-level auth guard.
- Route protected harus berada di bawah layout utama dengan `meta.requiresAuth: true`.
- Hindari hardcode redirect tersebar di banyak komponen; pusatkan keputusan auth di router/store.

## 4) Standard Error Handling

- Gunakan interceptor di `src/services/api.ts` sebagai baseline.
- Mapping error user-facing dilakukan di store, bukan di komponen low-level.
- Untuk operasi kritis (auth, transaksi, denda), sediakan pesan fallback yang konsisten.

## 5) Quality Gate Minimal Sebelum Merge

Jalankan:

```bash
npm run typecheck
npm run check
```

Checklist:
- Tidak ada error type.
- Tidak ada endpoint baru tanpa typing.
- Tidak ada logic bisnis berat di komponen presentasional.

## 6) Debt yang Disarankan Diprioritaskan

1. Menambahkan test unit untuk service/store prioritas tinggi (auth, borrowing, fines).
2. Menyalakan kembali ketatnya compiler bertahap:
   - mulai dari `noUnusedLocals: true`
   - evaluasi bertahap `strictNullChecks: true`.
3. Menambahkan ESLint + Prettier dengan rule minimal untuk konsistensi tim.

## 7) Anti-Pattern yang Harus Dihindari

- Menyimpan shape data API mentah tanpa normalisasi saat dibutuhkan.
- Menambah route tanpa mempertimbangkan auth guard.
- Memperbanyak state global untuk data yang hanya dipakai satu halaman.
- Menambahkan util/constant di lokasi acak (gunakan folder sesuai domain).

## 8) Catatan Operasional

- Basis API menggunakan `VITE_API_URL`.
- Pastikan konfigurasi `.env` berbeda per environment (local/staging/production).
- Jika backend berubah kontrak, update `types` dan `services` dalam commit yang sama.
