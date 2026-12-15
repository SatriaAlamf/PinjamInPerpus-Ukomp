# 17 — PERFORMANCE & SCALABILITY

Status: **DESIGN ONLY.** Semua angka adalah estimasi desain, bukan hasil benchmark.

---

## 1. Baseline Kondisi Aktual

| Aspek | Nilai | Bukti |
|---|---|---|
| Data buku | 15 baris | inspeksi DB |
| Data peminjaman | 0 baris | idem |
| Jumlah route | ~210 deklarasi | `routes/api.php` (452 baris) |
| Pola query katalog | subquery `COUNT(*)` per baris | `Book::scopeAvailable()` baris 137-147 |
| Cache | tidak dipakai untuk katalog | — |
| Index pada `borrowings` | hanya PK + FK | migration `2024_01_02_000004` |
| Transaksi DB | tidak dipakai di alur pinjam | `BorrowingController` |

Dengan 15 buku, semuanya cepat. **Masalah akan muncul saat koleksi tumbuh.**

---

## 2. Titik Rawan Kinerja

| # | Titik | Masalah | Dampak saat 10.000 eksemplar |
|---|---|---|---|
| P-01 | `Book::getAvailableStockAttribute()` | Memanggil `borrowings()->count()` per buku | N+1 → 100 query untuk 100 buku |
| P-02 | `Book::scopeAvailable()` | Subquery berkorelasi | Full scan `borrowings` per baris |
| P-03 | `getBorrowedCountAttribute()` | Query agregat per akses | Sama dengan P-01 |
| P-04 | `getAverageRatingAttribute()` | Query `avg()` per buku | N+1 |
| P-05 | `getFavoriteCountAttribute()` | Query `count()` per buku | N+1 |
| P-06 | Katalog tanpa paginasi konsisten | Beberapa endpoint mengembalikan semua | Payload besar |
| P-07 | `borrowings` tanpa index komposit | Query "pinjaman aktif per member" full scan | Lambat saat 100k baris |
| P-08 | Dashboard agregat | Beberapa `COUNT(*)` terpisah | 8–12 query per muat |

---

## 3. Strategi Cache Turunan

### 3.1 Prinsip

```
book_copies  = sumber kebenaran
books.stock  = cache (dipelihara observer)
```

### 3.2 Yang di-cache

| Nilai | Kolom | Pemelihara |
|---|---|---|
| `stock` | `books.stock` | `BookCopyObserver` |
| `borrowed_count` | **bukan cache** — accessor menghitung `book_copies` | accessor `Book::getBorrowedCountAttribute()` |
| `available_stock` | **bukan cache** — accessor menghitung `book_copies` | accessor `Book::getAvailableStockAttribute()` |

> Catatan koreksi: `borrowed_count` **tidak** dihitung sebagai `stock - available` karena `stock` mencakup `maintenance`/`lost`/`pending_label`. Keduanya dihitung langsung dari `circulation_status`. Bila profiling menunjukkan biaya terlalu tinggi, tambahkan kolom cache `available_copies` di `books` pada iterasi berikutnya (bukan sekarang).

### 3.3 Rekalkulasi

```php
class BookCopyObserver
{
    public function created(BookCopy $copy): void
    {
        $this->refresh($copy->book_id);
    }

    public function updated(BookCopy $copy): void
    {
        if ($copy->wasChanged(['circulation_status', 'book_id'])) {
            $this->refresh($copy->book_id);
            if ($copy->wasChanged('book_id')) {
                $this->refresh($copy->getOriginal('book_id'));
            }
        }
    }

    public function deleted(BookCopy $copy): void
    {
        $this->refresh($copy->book_id);
    }

    private function refresh(int $bookId): void
    {
        $stats = BookCopy::where('book_id', $bookId)
            ->selectRaw("
                COUNT(*) AS total,
                SUM(circulation_status != 'retired') AS stock,
                SUM(circulation_status = 'available') AS available,
                SUM(circulation_status IN ('on_loan','reserved')) AS borrowed
            ")
            ->first();

        Book::whereKey($bookId)->update([
            'stock' => (int) $stats->stock,
        ]);

        // borrowed_count / available_stock adalah accessor (§3.2), tidak ditulis ke DB.
    }
}
```

> **Jangan** memakai `$copy->book->increment('stock')`. Increment relatif akan drift bila ada operasi yang terlewat. Selalu **hitung ulang absolut**.

### 3.4 Biaya

| Operasi | Tambahan query |
|---|---|
| Buat 1 eksemplar | +1 `UPDATE books` |
| Pinjam | +1 `UPDATE books` |
| Kembali | +1 `UPDATE books` |
| Bulk 500 eksemplar | +1 `UPDATE books` (batch di akhir, bukan per baris) |

Untuk bulk: matikan observer sementara, hitung sekali di akhir.

```php
BookCopy::withoutEvents(function () use ($copies) {
    // insert massal
});
app(BookStockService::class)->recalculate($bookId);
```

---

## 4. Query Katalog Target

### 4.1 Sebelum (bermasalah)

```php
// Book::scopeAvailable()
$query->whereRaw('stock > (
    SELECT COUNT(*) FROM borrowings
    WHERE borrowings.book_id = books.id
    AND borrowings.status IN ("active","overdue","pending")
)');
```

### 4.2 Sesudah (satu query agregat)

```php
$books = Book::query()
    ->select('books.*')
    ->selectSub(
        BookCopy::selectRaw("COUNT(*)")
            ->whereColumn('book_copies.book_id', 'books.id')
            ->where('circulation_status', 'available'),
        'available_copies'
    )
    ->selectSub(
        BookCopy::selectRaw("COUNT(*)")
            ->whereColumn('book_copies.book_id', 'books.id')
            ->where('circulation_status', '!=', 'retired'),
        'total_copies'
    )
    ->paginate(20);
```

Tetap subquery, tapi **hanya 2** dan memakai index `idx_book_copies_book_status`.

### 4.3 Alternatif: baca cache

```php
$books = Book::query()
    ->select('books.*')
    ->paginate(20);
```

dengan `available_stock` dari accessor. **Tidak disarankan** karena accessor memicu query per baris (P-01). Gunakan §4.2.

Bila nanti dibutuhkan, tambahkan kolom cache `books.available_copies` yang dipelihara observer yang sama, lalu baca kolom itu. Jangan mengandalkan `stock - borrowed_count`.

**Rekomendasi:** §4.2 untuk semua halaman. §4.3 hanya setelah ada kolom cache nyata dan hasil profiling membuktikan perlu.

---

## 5. Index yang Wajib Ada

| Tabel | Index | Query yang dilayani |
|---|---|---|
| `book_copies` | `uq_book_copies_code` | Scan QR |
| `book_copies` | `uq_book_copies_ulid` | Lookup API |
| `book_copies` | `idx_book_copies_book_status (book_id, circulation_status)` | Katalog, ketersediaan |
| `book_copies` | `idx_book_copies_status` | Laporan per status |
| `book_copies` | `idx_book_copies_reserved_until` | Scheduler kedaluwarsa |
| `book_copies` | `idx_book_copies_label` | Daftar belum berlabel |
| `book_copies` | `idx_book_copies_investigation` | Daftar investigasi |
| `borrowings` | `idx_borrowings_copy_status (book_copy_id, status)` | Cari pinjaman aktif per eksemplar |
| `borrowings` | `uq_borrowings_active_copy (active_copy_id)` | Invarian double-loan (ADR-012) |
| `borrowings` | `idx_borrowings_member_status (member_id, status)` | Kuota member |
| `borrowings` | `idx_borrowings_batch (loan_batch_id)` | Multi-item |
| `book_copy_events` | `idx_copy_events_copy_time (book_copy_id, created_at)` | Riwayat |
| `copy_inspections` | `uq_copy_inspections_session_copy` | Idempotensi scan |
| `fine_cases` | `idx_fine_cases_copy (book_copy_id)` | Denda per eksemplar |

### 5.1 Index yang dihapus

| Index | Alasan |
|---|---|
| `books_isbn_unique` | ISBN tidak lagi unik (C-01) |
| — | Tidak ada lain |

---

## 6. Paginasi

| Endpoint | Default | Maks | Jenis |
|---|---|---|---|
| `GET /staff/book-copies` | 15 | 100 | server-side |
| `GET /staff/inspections` | 15 | 50 | server-side |
| `GET /staff/maintenance` | 15 | 50 | server-side |
| `GET /staff/book-copies/{id}/events` | 20 | 100 | server-side |
| `GET /books` (katalog) | 20 | 50 | server-side |

**Aturan:** jangan mengembalikan seluruh koleksi tanpa paginasi. `DataTable` di web sudah mendukung paginasi klien, tapi untuk dataset besar harus server-side.

> Kondisi aktual: `DataTable.vue` melakukan paginasi **klien** atas `data`. Untuk `/staff/book-copies` yang bisa 10.000 baris, ini tidak layak. Halaman baru harus memakai paginasi server (kirim `page` & `per_page`, baca `pagination.last_page`).

---

## 7. Estimasi Beban

### 7.1 Asumsi

| Parameter | Nilai |
|---|---|
| Koleksi | 10.000 eksemplar |
| Judul | 3.000 |
| Anggota aktif | 2.000 |
| Peminjaman/bulan | 1.500 |
| Staff aktif | 5 |
| Puncak bersamaan | 10 request/detik |

### 7.2 Perkiraan ukuran tabel (3 tahun)

| Tabel | Baris | Ukuran est. |
|---|---|---|
| `book_copies` | 10.000 | ~5 MB |
| `book_copy_events` | 300.000 | ~60 MB |
| `borrowings` | 54.000 | ~20 MB |
| `copy_inspections` | 100.000 | ~15 MB |
| `copy_maintenance` | 2.000 | < 1 MB |
| `audit_logs` | 100.000 | ~40 MB |
| **Total tambahan** | | **~140 MB** |

Masih kecil untuk MySQL. Tidak perlu sharding, partisi, atau arsip dalam 3 tahun pertama.

### 7.3 Query per operasi

| Operasi | Query | Target |
|---|---|---|
| Scan QR (resolve) | 1–2 | < 20 ms |
| Checkout 1 eksemplar | 6–8 | < 80 ms |
| Checkout 3 eksemplar | 12–16 | < 150 ms |
| Checkin | 8–10 | < 100 ms |
| Daftar eksemplar (15) | 3 | < 60 ms |
| Detail eksemplar + 20 event | 3 | < 50 ms |
| Selesaikan inspeksi (120 target) | 5–8 | < 300 ms |

---

## 8. Optimasi Spesifik

### 8.1 Scan

| Optimasi | Detail |
|---|---|
| Index unik pada `copy_code` | Lookup O(log n) |
| Eager-load minimal | `book:id,title,author`, `location:id,code,name` |
| Jangan load `events` di endpoint resolve | Terpisah |
| Cache `copy_code → id` di Redis (opsional) | TTL 5 menit |

### 8.2 Inspeksi

| Optimasi | Detail |
|---|---|
| Hitung target sekali di awal sesi | Simpan di `inspection_sessions.metadata.target_total` |
| Progres dihitung dari `COUNT` berkondisi | Bukan load semua baris |
| Scan memakai `upsert` | Satu query |

### 8.3 Riwayat

| Optimasi | Detail |
|---|---|
| Paginasi wajib | 20/halaman |
| Index `(book_copy_id, created_at)` | Range scan |
| Jangan `COUNT(*)` untuk total bila > 1000 | Gunakan `simplePaginate` |

### 8.4 Laporan

| Optimasi | Detail |
|---|---|
| Agregat di DB, bukan PHP | `GROUP BY` |
| Rentang tanggal wajib | Cegah full scan |
| Cache hasil laporan harian | TTL 1 jam |

---

## 9. Skalabilitas

### 9.1 Batas praktis desain ini

| Dimensi | Nyaman sampai | Bottleneck pertama |
|---|---|---|
| Eksemplar | 100.000 | Query agregat katalog |
| Peminjaman/tahun | 100.000 | Ukuran `book_copy_events` |
| Pengguna bersamaan | 50 | Koneksi MySQL |
| Inspeksi/sesi | 5.000 eksemplar | Waktu scan manusia, bukan sistem |

### 9.2 Bila melewati batas

| Gejala | Solusi |
|---|---|
| Katalog lambat | Cache `available_copies` di kolom, bukan subquery |
| `book_copy_events` besar | Partisi per tahun / arsip ke tabel `_archive` |
| Dashboard lambat | Materialized summary harian di tabel `daily_stats` |
| Koneksi habis | Connection pooling (ProxySQL) |
| Banyak scan bersamaan | Tetap aman — lock hanya per baris eksemplar |

**Tidak disarankan** untuk fase ini: read replica, sharding, Redis cluster, microservice.

### 9.3 Yang tidak perlu dilakukan sekarang

| Item | Alasan |
|---|---|
| Redis untuk cache stok | Kolom `books.stock` sudah cukup |
| Queue untuk transisi status | Transisi harus sinkron agar konsisten |
| Partisi tabel | Data masih kecil |
| CDN untuk cover | Di luar cakupan |
| Denormalisasi lebih jauh | `book_id` di `borrowings` sudah cukup |

---

## 10. Monitoring yang Dibutuhkan

| Metrik | Ambang peringatan |
|---|---|
| Waktu respons `POST /staff/scan/checkout` p95 | > 500 ms |
| Waktu respons `GET /staff/book-copies` p95 | > 300 ms |
| Query > 100 ms per request | > 5 per menit |
| Deadlock MySQL | > 0 |
| Selisih cache `books.stock` vs hitung ulang | > 0 |
| Pertumbuhan `book_copy_events` | > 50.000/bulan |

Rekonsiliasi cache dijalankan harian; selisih > 0 memicu peringatan.

---

## 11. Ringkasan Perubahan Kinerja

| Perubahan | Efek |
|---|---|
| `books.stock` menjadi cache | Katalog tidak lagi menghitung `borrowings` |
| Index `(book_id, circulation_status)` | Lookup ketersediaan O(log n) |
| `scopeAvailable` diganti agregat | Subquery berkorelasi dihapus |
| Paginasi server di halaman baru | Payload konstan |
| Observer menghitung absolut | Tidak ada drift |
| `withoutEvents` untuk bulk | 1 update, bukan 500 |

**Target akhir:** katalog 20 buku < 60 ms pada 10.000 eksemplar; scan < 20 ms; checkout < 150 ms.
