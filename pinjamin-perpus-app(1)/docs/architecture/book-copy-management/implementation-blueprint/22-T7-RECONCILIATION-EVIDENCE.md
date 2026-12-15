# 22 — Bukti T7: Rekonsiliasi Stok & Halaman Aktivitas

**Tanggal:** 2026-01-27
**Backend:** `ReconciliationService`, `CopyReconciliationController`, endpoint `/copies/activity`
**Web:** `CopiesReconcileView.vue`, `CopiesActivityView.vue`
**Test:** `tests/Feature/CopyReconciliationTest.php` (6 tes, 22 assertion)
**Suite backend:** 268 passed, 1 skipped, 921 assertions · typecheck & build web bersih

---

## 1. Deteksi drift

`GET /copies/reconciliation?q=&type=over|under` mengembalikan baris drift dengan:

| Kolom | Arti |
|---|---|
| `stock` | cache `books.stock` |
| `copies_total` | semua salinan (termasuk retired/lost) |
| `copies_active` | salinan non-`retired`/`lost` — pembanding yang dipakai |
| `copies_retired`, `copies_lost` | untuk penjelasan selisih |

Dokumen §8.6 memakai `COUNT(c.id)` apa adanya; implementasi membandingkan dengan salinan **aktif** karena cache stok memang tidak menghitung unit retired/lost (observer F2). Perbedaan ini dicatat agar tim ops tahu mengapa selisih retired tidak muncul sebagai drift.

Ringkasan (`meta.summary`): `books`, `drifted`, `over`, `under`, `stock_total`, `copies_active`. Perhitungan `over`/`under` memakai `paginator->total()` dari query ber-`HAVING` — bukan menjumlah potongan halaman.

## 2. Aksi koreksi

`POST /copies/reconciliation/apply` body `{book_id, action, reason}` · permission `copies.reconcile.apply` (admin).

| Aksi | Perilaku | Batas |
|---|---|---|
| `sync_cache` | `books.stock = COUNT(salinan aktif)`, tidak menyentuh salinan (BE-14) | ditolak `NO_DRIFT` bila sudah sama |
| `register_missing` | membuat `stok − salinan aktif` unit **`pending_label`** lewat `CopyRegistrationService` (BE-15) | ditolak `NO_MISSING_UNITS` bila tidak ada kekurangan; maks 100/permintaan |

- Wajib `reason` ≥10 karakter (`REASON_REQUIRED`).
- Setiap koreksi menulis `transaction_audit_logs` dengan `action='book.stock_reconciled'`, `before`/`after` stok & salinan aktif, channel `web`.
- Semua langkah di dalam satu transaksi dengan `lockForUpdate` pada baris `books`.

## 3. Aktivitas eksemplar

`GET /copies/activity` (permission `copies.history.view`) — feed `book_copy_events` terbaru dengan filter `event_type` dan pencarian kode/judul, 30/halaman, eager-load `bookCopy.book` + `actor`.

## 4. Halaman web

| Route | Isi |
|---|---|
| `/copies/reconcile` | 4 kartu ringkasan, filter drift, tabel selisih, modal koreksi (pilih aksi + alasan, tampil stok/sebelum) |
| `/copies/activity` | timeline event dengan label Indonesia, status before→after, aktor, waktu |

Tab **Rekonsiliasi** dan **Aktivitas** di `/copies` kini aktif.

## 5. Uji MySQL (staging replica)

```
summary_drifted=1 over=1
sync 99->5
register affected=2 stock=7 active=7
summary_after_drifted=0
```

Staging replica kini berisi 2 salinan tambahan (pending label) dan stok konsisten; sudah dicatat agar tidak dianggap data produksi.

## 6. Catatan

1. `SUM(CASE ...)` pada subquery ringkasan tidak memberi hasil yang benar di SQLite; diganti dua query `HAVING` + `total()`.
2. Belum ada command CLI `copies:reconcile` (§10 roadmap) — kandidat berikutnya agar opname bisa dijalankan tanpa membuka web.
3. T7 tidak mengubah status salinan selain membuat unit `pending_label`; verifikasi label tetap lewat alur label F3/F4.
