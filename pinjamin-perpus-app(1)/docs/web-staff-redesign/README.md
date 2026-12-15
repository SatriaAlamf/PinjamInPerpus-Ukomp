# Web Staff Redesign — Pasca Implementasi Book Copies

Folder ini berisi **audit** dan **rancangan ulang Web Staff** setelah arsitektur
**eksemplar (book copies)** selesai diimplementasikan. Tujuannya: rancangan yang
**langsung dapat dieksekusi** menjadi kode, tanpa migrasi database baru.

| Field | Nilai |
|---|---|
| Tanggal audit | 2026-11-25 |
| Branch | `feature/perubahan-kompleks-user` |
| Status book copies | implementasi ada di working tree (109 file diubah, 139 file baru), **belum di-commit** |
| Database | 48 tabel, 67 eksemplar, 69 event eksemplar, 2 lokasi |
| Permission | **80 slug** (bertambah 20 slug `copies.*`), test dikunci di 80 |
| Feature flag | `COPIES_STOCK_SOURCE=legacy`, `COPIES_ENFORCE_CHECKOUT=false` (default, `.env` belum diset) |
| Migrasi baru | **tidak diperlukan** untuk rancangan ini |

## Dokumen

| Dokumen | Isi |
|---|---|
| [01-AUDIT-CURRENT-WEB-STAFF.md](./01-AUDIT-CURRENT-WEB-STAFF.md) | Kondisi nyata backend + frontend saat ini, kemampuan yang sudah tersedia, gap `WG-01…WG-12`, dan asumsi dokumen lama yang sudah tidak valid |
| [02-REDESIGN-WEB-STAFF.md](./02-REDESIGN-WEB-STAFF.md) | **Rancangan utama**: informasi arsitektur navigasi, Unified Sirkulasi berbasis eksemplar, hub koleksi, konsol kesiapan rollout, notifikasi staff, dashboard, RBAC, kontrak API, kriteria penerimaan |
| [03-IMPLEMENTATION-PLAN.md](./03-IMPLEMENTATION-PLAN.md) | Fase `W0…W5` + tiket siap kerja (file, endpoint, test, DoD, rollback) |

## Ringkasan tiga kalimat

Backend sudah **siap** untuk operasional berbasis eksemplar (checkout batch
dengan `copy_code` + idempotensi, check-in dengan outcome/kondisi/foto, state
machine eksemplar, opname, pemeliharaan, rekonsiliasi, label, notifikasi staff),
tetapi **frontend masih terbelah**: 17 menu datar, `/transactions` dan
`/confirmations` terpisah, 9 halaman eksemplar tanpa hub, dan tidak ada layar
yang memberi tahu **kapan aman** mengaktifkan `stock_source=copies`.

Rancangan ini menyatukan pelayanan meja ke satu halaman **Sirkulasi** (5 mode,
eksemplar-first dengan `copy_code` sebagai jalur utama), menata navigasi menjadi
5 grup, dan menambahkan **Konsol Kesiapan** yang membaca endpoint yang sudah ada
(`/copies/statistics`, `/copies/reconciliation/summary`) untuk memutuskan
pengaktifan flag.

**Tidak ada** migrasi, tabel, atau slug permission baru dalam rancangan ini —
seluruhnya memakai kapasitas yang sudah ada.

## Hubungan dengan dokumen lama

Dokumen `docs/hybrid-library-service-redesign/` dibuat **sebelum** book copies ada
dan memakai model **stok judul** (tanpa eksemplar).

| Dokumen lama | Status sekarang |
|---|---|
| `RE-DESIGN-HYBRID-LIBRARY-AND-CIRCULATION.md` §14–§19, §23, §29 | **Digantikan** oleh folder ini (model stok → eksemplar) |
| `.../AUDIT-EXISTING-IMPLEMENTATION.md` | Tetap valid sebagai audit historis (F-01…F-25, F-08a) |
| `.../CIRCULATION-BUSINESS-RULES.md` | Sebagian valid (BR-01…BR-31), kecuali aturan stok/keranjang |
| `.../CIRCULATION-API-DESIGN.md` | **Digantikan**: endpoint checkout/checkin eksemplar sudah nyata ada |
| `.../PHASE-1-IMPLEMENTATION-TICKETS.md` | **Masih berlaku** untuk G-01 (overdue lazy), G-02 (kuota perpanjangan), G-05 (approve tanpa lock), audit mobile |
| `.../DECISIONS.md` | Keputusan D-01…D-14 tetap berlaku |

Dokumen lama **tidak dihapus** — tetap menjadi jejak keputusan.
