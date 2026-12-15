# 20 — Bukti F4/F7: Pemeriksaan Koleksi (Backend + Web)

**Tanggal:** 2026-01-27
**Backend:** `app/Services/Circulation/InspectionService.php`, `app/Http/Controllers/Api/CopyInspectionController.php`, 6 route
**Web:** `src/views/CopiesInspectionsView.vue`, `src/views/CopyInspectionRunView.vue`, `src/services/copyService.ts` (+7 metode)
**Test:** `tests/Feature/CopyInspectionApiTest.php` (11 tes, 54 assertion)
**Suite backend:** 252 passed, 1 skipped, 857 assertions · `npm run typecheck`/`build` bersih

---

## 1. Aturan yang diterapkan

| Aturan | Implementasi |
|---|---|
| Kode sesi `INS-YYYY-NNNN` | dibuat di dalam transaksi dengan `lockForUpdate`, urut per tahun |
| Cakupan `all / category / location / custom` | `COPY_OUT_OF_SCOPE` (422) bila eksemplar di luar cakupan |
| Sesi harus berjalan untuk scan | `SESSION_NOT_ACTIVE` (409) |
| Satu unit satu baris per sesi | `updateOrCreate(session, copy)` → scan ulang memperbarui |
| Hasil kanonik | `found / not_found / skipped / damaged` |
| Kondisi opsional saat scan | bila `condition_observed` diisi → `CopyStatusService::changeCondition` (alasan otomatis "hasil inspeksi {kode}") |
| Tidak mengubah `circulation_status` (BE-11) | tidak ada pemanggilan transisi sirkulasi |
| Selesai | status `completed` atau `completed_with_gaps` bila ada `not_found`/`damaged` |
| `last_inspected_at` | diperbarui hanya untuk unit `found`/`damaged` |
| Deteksi 2 sesi | `not_found` pada sesi ini **dan** sesi selesai sebelumnya → `needs_investigation = true` + `investigation_opened_at` |

## 2. Endpoint

| Method | URL | Permission |
|---|---|---|
| GET | `/inspection-sessions` | `copies.inspection.view` |
| POST | `/inspection-sessions` | `copies.inspection.manage` (admin-only, D-08) |
| GET | `/inspection-sessions/{id}` | `copies.inspection.view` |
| POST | `/inspection-sessions/{id}/start` | `copies.inspection.run` |
| POST | `/inspection-sessions/{id}/scan` | `copies.inspection.run` |
| POST | `/inspection-sessions/{id}/complete` | `copies.inspection.run` |

## 3. Halaman web

**`/copies/inspections`** — daftar sesi: kode, nama, cakupan (lokasi/kategori), jadwal, status berwarna, jumlah unit; tombol **Buat Sesi** hanya untuk pemegang `copies.inspection.manage`; modal pembuatan dengan cakupan kategori/lokasi.

**`/copies/inspections/:id`** — layar jalankan: kartu progres (ditemukan/tidak ditemukan/rusak/dilewati/total), form scan (kode + hasil + kondisi opsional + catatan, Enter langsung mencatat, fokus kembali otomatis), tabel hasil, tombol Mulai/Selesaikan, modal penutup dengan catatan.

Tab **Pemeriksaan** di `/copies` diaktifkan (difilter permission).

## 4. Uji MySQL (staging replica)

```
create → INS-2026-0001 (draft), start → in_progress
scan found / not_found / damaged(fair) → 3 baris
complete → status=completed_with_gaps
summary: found=1, not_found=1, damaged=1
copy_condition=fair (perubahan kondisi tercatat)
```

## 5. Catatan & batasan

1. `inspection_sessions.created_by` NOT NULL — service kini mewajibkan `User` (bug ditemukan saat smoke MySQL; unit test tidak menangkapnya karena selalu ada aktor).
2. Cakupan `custom` diperlakukan sebagai "bebas" karena belum ada tabel daftar unit kustom.
3. `not_found` tidak otomatis mengubah status unit (BE-11); investigasi bersifat flag.
4. Deteksi 2 sesi memakai sesi selesai terakhir secara global, bukan per cakupan.
5. Halaman web belum diuji di browser terhadap API nyata.
6. Bukti foto inspeksi masih path/URL; unggah belum tersedia.
