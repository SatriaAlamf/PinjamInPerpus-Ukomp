# 21 — Bukti F4/F7: Pemeliharaan Eksemplar (Backend + Web)

**Tanggal:** 2026-01-27
**Backend:** `app/Services/Circulation/MaintenanceService.php`, `app/Http/Controllers/Api/CopyMaintenanceController.php`, 4 route
**Web:** `src/views/CopiesMaintenanceView.vue`, `src/services/copyService.ts` (+4 metode)
**Test:** `tests/Feature/CopyMaintenanceApiTest.php` (10 tes, 42 assertion)
**Suite backend:** 262 passed, 1 skipped, 899 assertions · typecheck & build web bersih

---

## 1. Alur kasus

`reported → assessed → in_progress → completed | unrepairable | cancelled`

| Aksi | Syarat | Efek |
|---|---|---|
| Buat kasus | eksemplar tidak `retired` dan tidak `on_loan` | kasus `reported`; bila unit `available`/`pending_label` → transisi `send_to_maintenance` (event `maintenance_opened`) |
| Nilai (`assess`) | dari `reported` | `severity`, `action`, `estimated_cost`, `pic_user_id` |
| Mulai (`start`) | dari `assessed` | `started_at` |
| Selesai layak | dari `in_progress` | kasus `completed`, unit → `available` lewat `complete_maintenance` (event `maintenance_completed`), kondisi akhir opsional |
| Selesai tidak layak + `retire` | dari `in_progress` | kasus `unrepairable`, unit → `retired` (alasan otomatis dari catatan) |
| Batal | kasus masih terbuka | kasus `cancelled`, alasan ≥5 karakter wajib |

Kasus untuk unit yang sudah `maintenance` (mis. hasil check-in rusak) **tidak** memicu transisi kedua — mencegah event ganda.

## 2. Endpoint

| Method | URL | Permission |
|---|---|---|
| GET | `/maintenance` | `copies.maintenance.view` |
| POST | `/maintenance` | `copies.maintenance.manage` |
| PUT | `/maintenance/{case}` | `copies.maintenance.manage` (`action`: assess/start/cancel) |
| POST | `/maintenance/{case}/complete` | `copies.maintenance.manage` |

## 3. Halaman web `/copies/maintenance`

- Filter status & tingkat kerusakan, pencarian kode/judul, pagination 20.
- Tombol **Kasus Baru** (permission manage): cari `copy_code` → tampil judul/status, deskripsi, tingkat, rencana tindakan, estimasi biaya.
- Aksi per baris sesuai status: **Nilai**, **Mulai**, **Selesaikan** (checkbox layak, kondisi akhir/biaya aktual), **Batal** (catatan wajib).
- Tab **Pemeliharaan** di `/copies` diaktifkan.

## 4. Uji MySQL (staging replica)

```
create → case=1 status=reported copy=maintenance
assess → assessed
start  → in_progress
complete(layak=true, condition=good, actual_cost=20000)
     → case=completed, copy=available, condition=good
```

## 5. Bug & catatan

1. Model `CopyMaintenance` awalnya memakai nama tabel default `copy_maintenances`; migration memakai `copy_maintenance` → ditambahkan `protected $table`. Ditemukan oleh feature test.
2. `orderByRaw("FIELD(...)")` tidak portabel (gagal di SQLite) → diganti `CASE WHEN`.
3. `created_by` NOT NULL membuat service gagal bila aktor null (sama seperti inspeksi); service kini mewajibkan `User`.
4. Pelaporan kondisi awal/akhir masih berupa path foto (`photo_before`/`photo_after`), unggah belum tersedia.
5. Belum ada penugasan `pic_user_id` di UI (API sudah menerima); menyusul bersama halaman staff.
