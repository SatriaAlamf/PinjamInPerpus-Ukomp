# 06 — INSPECTION, MAINTENANCE & AUDIT

> Bagian dari blueprint konsolidasi. **ANALYSIS & DESIGN ONLY** — tidak ada tabel, command, atau proses yang dijalankan.

Dokumen ini adalah **sumber otoritatif** untuk domain inspeksi, kondisi fisik, maintenance, perpindahan lokasi, dan audit trail eksemplar. Bila dokumen lain menyebut aturan yang sama secara ringkas, dokumen ini yang mengikat untuk domain tersebut.

---

## 1. Ruang Lingkup & Definisi

| Istilah | Definisi | Rumah data |
|---|---|---|
| **Inspeksi rutin (stock opname)** | Verifikasi fisik terjadwal: eksemplar apa yang ada di rak, di mana, dan dalam kondisi apa. Menghasilkan temuan per eksemplar, **bukan** perubahan status otomatis. | `inspection_sessions` + `copy_inspections` |
| **Pemeriksaan pengembalian** | Pemeriksaan kondisi satu eksemplar pada saat check-in. Satu pengembalian = satu pemeriksaan. Bukan sesi stock opname. | `borrowings.condition_out` / `condition_in`, `book_copy_events.metadata.inspection` + `.photos[]`, `copy_maintenance` bila perlu perbaikan (ADR-011) |
| **Maintenance** | Kasus perawatan fisik: lapor → nilai → kerjakan → selesai/gagal. Mengubah `circulation_status` ke `maintenance` dan, bila perlu, `condition`. | `copy_maintenance` |
| **Audit trail** | Jejak peristiwa yang tidak boleh diubah: domain event eksemplar (dilihat staff) dan log keamanan lintas entitas (investigasi/kepatuhan). | `book_copy_events`, `audit_logs` |
| **Perpindahan lokasi** | Perubahan `book_copies.location_id` dari satu rak/lokasi ke lokasi lain, dengan alasan dan catatan `from`/`to`. | `book_copies.location_id` + event `location_changed` |

Batas penting:

- **`inspection_sessions` hanya untuk stock opname.** Pemeriksaan pengembalian sengaja tidak punya tabel sendiri; menyimpannya di sesi inspeksi akan mencampur dua proses berbeda (ADR-011).
- **`lost` bukan kondisi fisik.** Kehilangan adalah nilai `circulation_status`, bukan nilai `condition` (ADR-002).
- **Maintenance bukan denda.** Biaya perbaikan adalah biaya operasional internal; denda ke member hanya lahir dari `fine_cases` dan diputuskan staff (BR-CIRC-07).
- **Inspeksi tidak pernah menjadi hukuman.** Temuan `not_found` tidak mengubah status, tidak menagih denda, dan tidak memblokir member.

**BUKAN bagian dokumen ini:**

- Alur peminjaman, perpanjangan, dan perhitungan denda keterlambatan — lihat `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` dan `04-BACKEND-AND-API-SPECIFICATION.md` §10.1.
- Kontrak endpoint lengkap dan format request/response — lihat `04-BACKEND-AND-API-SPECIFICATION.md` §7.3.
- Tata letak layar dan komponen visual — lihat `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4.5.
- Pencetakan label dan siklus `label_status` — hanya disinggung bila berinteraksi dengan inspeksi/maintenance.
- Migrasi data lama, urutan migration, dan rollback — lihat `03-DATABASE-AND-MIGRATION-DESIGN.md` dan `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md`.

---

## 2. Kondisi Fisik Eksemplar

### 2.1 Tiga dimensi ortogonal (ringkas)

Rujukan lengkap: `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3 (model domain eksemplar) dan ADR-002.

| Dimensi | Kolom | Nilai | Sifat |
|---|---|---|---|
| **Status sirkulasi** | `book_copies.circulation_status` | `pending_label, available, reserved, on_loan, maintenance, lost, retired` | Eksklusif — satu nilai saja |
| **Kondisi fisik** | `book_copies.condition` | `excellent, good, fair, poor, damaged` | Ortogonal — bisa `poor` sambil `on_loan` |
| **Status label** | `book_copies.label_status` | `pending, printed, applied, damaged` | Siklus sendiri |

Konsekuensi yang mengikat:

- Eksemplar bisa `on_loan` + `condition = poor`. Dua fakta berbeda, dua kolom berbeda.
- `lost` **bukan** kondisi fisik. Buku hilang bisa dalam kondisi apa pun (tidak diketahui).
- `overdue` **bukan** status eksemplar. Overdue adalah properti `borrowings`, dihitung dari `due_date` (BR-CIRC-05, ADR-005).
- Inspeksi boleh mencatat `condition_observed` tanpa mengubah `circulation_status`.
- `condition = damaged` memaksa `circulation_status = maintenance` (CD-03).

### 2.2 Nilai enum kondisi + arti operasional

| Nilai | Label UI | Arti operasional | Boleh `available`? | `BaseBadge` variant |
|---|---|---|---|---|
| `excellent` | Sangat Baik | Seperti baru; tidak ada cacat berarti | ya | `success` |
| `good` | Baik | Aus wajar; sampul/halaman utuh | ya | `success` |
| `fair` | Cukup | Lecet, coretan ringan, jilid masih kuat | ya | `info` |
| `poor` | Buruk | Sobek/halaman hilang sebagian; perlu perbaikan | **tidak** — harus `maintenance` | `warning` |
| `damaged` | Rusak | Tidak layak dipinjam; sampul/halaman hilang | **tidak** — wajib `maintenance` | `danger` |

Sumber label/variant: `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4.5 dan `CopyConditionBadge.vue` (lihat `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4.5). Nilai enum **wajib** identik dengan `03-DATABASE-AND-MIGRATION-DESIGN.md` §3 dan ADR-002.

Pemetaan data lama (`borrowings.book_condition`):

| `book_condition` lama | `condition` baru |
|---|---|
| `good` | `good` |
| `fair` | `fair` |
| `poor` | `poor` |
| `damaged` | `damaged` |
| `lost` | `NULL` (tidak diketahui) — dialihkan ke `outcome = 'lost'` (ADR-011) |

### 2.3 State machine kondisi

```mermaid
stateDiagram-v2
    [*] --> excellent: registrasi baru
    [*] --> good: registrasi hibah
    [*] --> poor: registrasi buku lama

    excellent --> good: aus wajar
    good --> fair: lecet / coretan ringan
    fair --> poor: sobek / halaman hilang sebagian
    poor --> damaged: tidak layak dipinjam
    damaged --> fair: setelah perbaikan
    fair --> good: setelah perbaikan ringan
    good --> excellent: [tidak lazim] penilaian ulang

    damaged --> [*]: retired
```

| # | Aturan | Alasan |
|---|---|---|
| CD-01 | Kondisi **hanya** berubah lewat aksi eksplisit dengan aktor + alasan | BR-AUDIT-01 |
| CD-02 | Penurunan kondisi ≥ 2 tingkat **wajib** foto bukti | Mencegah sengketa denda |
| CD-03 | `condition = damaged` memaksa `circulation_status = maintenance` | Fisik tidak layak edar |
| CD-06 | Eksemplar baru dengan kondisi `poor`/`damaged` **tidak** boleh langsung `available`; arahkan ke `maintenance` (T-02b) | Mencegah buku rusak masuk sirkulasi |
| CD-04 | `condition` tidak pernah diubah otomatis oleh scheduler | Hindari data fiktif |
| CD-05 | Kondisi saat keluar dicatat di `borrowings.condition_out`; saat kembali di `borrowings.condition_in` | Dasar penentuan denda kerusakan |

Catatan implementasi:

- CD-03 tidak bisa dijamin CHECK constraint yang rapuh; ditegakkan `BookCopyService` + `BookCopyObserver` (lihat `03-DATABASE-AND-MIGRATION-DESIGN.md` §10).
- CD-04 berarti `inspections:flag-missing` hanya boleh menulis `needs_investigation`, **bukan** `condition`.
- CD-06 menutup jalan buntu `pending_label` + kondisi buruk (HI-9): jalur keluarnya `pending_label → maintenance` (T-02b), lalu `maintenance → available` setelah perbaikan (T-11).

### 2.4 Perbandingan kondisi saat pinjam vs kembali (`condition_in` / `condition_out`)

Kolom pada `borrowings` (lihat `03-DATABASE-AND-MIGRATION-DESIGN.md` §3):

```sql
ALTER TABLE borrowings
    ADD COLUMN book_copy_id   BIGINT UNSIGNED NULL AFTER book_id,
    ADD COLUMN loan_batch_id  CHAR(26) NULL AFTER book_copy_id,
    ADD COLUMN condition_out  ENUM('excellent','good','fair','poor','damaged') NULL,
    ADD COLUMN condition_in   ENUM('excellent','good','fair','poor','damaged') NULL;
```

Aturan:

1. Saat checkout, staff mencatat `condition_out` (default = kondisi eksemplar saat itu).
2. Saat return, `condition_in` dibandingkan dengan `condition_out`.
3. `condition_in` **tidak pernah** bernilai `lost`; kehilangan memakai `outcome = 'lost'` dan `condition_in = NULL` (ADR-011).
4. `borrowings.book_condition` (legacy) tetap ada untuk kompatibilitas; nilainya diturunkan dari `condition_in`, kecuali `lost` yang dipetakan ke `outcome`.

Perbandingan dan usulan denda:

```
condition_out = good, condition_in = good    → tidak ada denda
condition_out = good, condition_in = fair    → usul denda ringan (staff putuskan)
condition_out = good, condition_in = poor    → usul denda sedang (wajib foto)
condition_out = good, condition_in = damaged → usul denda berat + maintenance
condition_out = NULL (data lama)             → TIDAK ada usul otomatis (E-27 rule)
```

> **[ASUMSI]** Label "E-27 rule" pada sumber lama kemungkinan salah rujuk: E-27 adalah perpanjangan saat buku sudah dikembalikan. Aturan yang dimaksud adalah `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §4.4 + ADR-011 (tidak menagih denda kerusakan otomatis bila `condition_out` tidak ada).

### 2.5 Aturan penurunan kondisi (1 tingkat tanpa foto, ≥ 2 tingkat wajib foto)

| Perubahan | Foto | `reason` | Efek |
|---|---|---|---|
| Naik tingkat (perbaikan/penilaian ulang) | tidak wajib | wajib | `condition_changed`; bila dari `maintenance` dan kondisi minimal `fair` → boleh `available` (T-11) |
| Turun 1 tingkat | **tidak wajib** | wajib (min 10 karakter) | `condition_changed` |
| Turun ≥ 2 tingkat | **wajib min 1 foto** (CD-02) | wajib | `condition_changed`; bila `damaged` → `maintenance` (CD-03) |
| Tanpa foto saat turun ≥ 2 | — | — | ditolak `422 PHOTOS_REQUIRED` |

Validasi endpoint `PUT /api/staff/book-copies/{id}/condition`:

- `condition` required, harus salah satu nilai enum.
- `reason` required, min 10 karakter, max 255.
- Penurunan ≥ 2 tingkat → `photos` wajib min 1.
- `photos[]` maks 5, masing-masing ≤ 2 MB, mime `image/jpeg,image/png`.
- Efek: `book_copies.condition`, event `condition_changed`; bila `damaged` → `circulation_status = maintenance` (CD-03).
- Penurunan ≥ 2 tingkat juga menulis `audit_logs` (lihat §8.1).

Kontrak endpoint: `04-BACKEND-AND-API-SPECIFICATION.md` §7.3. Komponen UI: `ConditionForm.vue` (`05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4.5).

### 2.6 Membedakan kerusakan lama vs baru

Kunci: **kondisi tercatat saat peminjaman diserahkan**.

1. Saat checkout, staff mencatat `condition_out` (default = kondisi eksemplar saat itu).
2. Saat return, `condition_in` dibandingkan.
3. Bila `condition_in` lebih buruk dari `condition_out` **dan** ada bukti foto → usulan denda kerusakan.
4. Bila tidak ada `condition_out` (data lama) → **tidak** boleh menagih denda kerusakan otomatis. Harus keputusan staff dengan catatan alasan.

> Ini menjawab requirement "Jangan otomatis mengenakan denda kerusakan hanya berdasarkan perubahan kondisi" (BR-CIRC-07).

Aturan keras tambahan:

- Denda kerusakan **selalu manual**; field nominal kosong secara default. Tidak ada perhitungan otomatis dari selisih kondisi.
- Foto hanya membuktikan kondisi saat kembali, bukan siapa yang menyebabkan. Karena itu denda tetap keputusan staff, bukan konsekuensi otomatis.
- `condition_out` NULL tidak boleh diisi retroaktif dari `condition_in` — itu akan menciptakan bukti palsu.

---

## 3. Inspeksi Rutin (Stock Opname)

### 3.1 Tujuan & frekuensi

Tujuan:

1. Memverifikasi eksemplar yang **seharusnya ada** di rak benar-benar ada.
2. Menemukan salah rak (`location_observed_id` berbeda dari `location_id`).
3. Menemukan eksemplar yang perlu investigasi karena tidak ditemukan berulang.
4. Memperbarui `last_inspected_at` dan `condition_observed` tanpa mengubah status sirkulasi.
5. Menghasilkan daftar tindak lanjut (maintenance, investigasi, koreksi lokasi).

Frekuensi tidak dikunci oleh kode. `inspection_sessions.scheduled_date` hanya tanggal rencana. Usulan jadwal ada di §9.1; keputusan akhir **[PERLU KEPUTUSAN PEMILIK]**.

### 3.2 Peran & penanggung jawab

| Aksi | Admin | Petugas/Staff | Member |
|---|---|---|---|
| Buat sesi inspeksi | ✅ | ❌ | ❌ |
| Batalkan sesi | ✅ | ❌ | ❌ |
| Mulai/eksekusi sesi | ✅ | ✅ | ❌ |
| Scan per eksemplar | ✅ | ✅ | ❌ |
| Selesaikan sesi | ✅ | ✅ | ❌ |
| Tandai hilang setelah verifikasi | ✅ | ❌ | ❌ |
| Tandai ditemukan | ✅ | ❌ | ❌ |

Policy: `InspectionPolicy` (`create` = admin; `execute`, `complete` = staff; `cancel` = admin). Ini menyelesaikan HI-2: menyelesaikan sesi **bukan** admin-only karena tidak mengubah status eksemplar. Lihat `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3 dan `04-BACKEND-AND-API-SPECIFICATION.md` §7.3.

### 3.3 Siklus sesi: buat → jalankan → tutup (`inspection_sessions` status)

```mermaid
stateDiagram-v2
    [*] --> draft: dibuat (belum dijadwalkan)
    draft --> scheduled: dijadwalkan + ditugaskan
    scheduled --> in_progress: staff membuka sesi
    in_progress --> completed: semua target diperiksa
    in_progress --> completed_with_gaps: masih ada yang belum diperiksa
    draft --> cancelled: dibatalkan admin
    scheduled --> cancelled: dibatalkan admin
    in_progress --> cancelled: dibatalkan admin
    completed --> [*]
    completed_with_gaps --> [*]
    cancelled --> [*]
```

DDL `inspection_sessions` (verbatim):

```sql
CREATE TABLE inspection_sessions (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code              VARCHAR(24)  NOT NULL,
    name              VARCHAR(150) NOT NULL,
    scope_type        ENUM('all','category','location','custom') NOT NULL DEFAULT 'all',
    scope_category_id BIGINT UNSIGNED NULL,
    scope_location_id BIGINT UNSIGNED NULL,
    scheduled_date    DATE         NOT NULL,
    started_at        TIMESTAMP    NULL,
    completed_at      TIMESTAMP    NULL,
    status            ENUM('draft','scheduled','in_progress','completed',
                           'completed_with_gaps','cancelled')
                      NOT NULL DEFAULT 'draft',
    assigned_to       BIGINT UNSIGNED NULL,
    created_by        BIGINT UNSIGNED NOT NULL,
    notes             TEXT         NULL,
    created_at        TIMESTAMP    NULL,
    updated_at        TIMESTAMP    NULL,

    UNIQUE KEY uq_inspection_sessions_code (code),
    KEY idx_inspection_sessions_status (status),
    KEY idx_inspection_sessions_date (scheduled_date),
    KEY idx_inspection_sessions_assignee (assigned_to),

    CONSTRAINT fk_inspection_sessions_category FOREIGN KEY (scope_category_id)
        REFERENCES categories (id) ON DELETE SET NULL,
    CONSTRAINT fk_inspection_sessions_location FOREIGN KEY (scope_location_id)
        REFERENCES locations (id) ON DELETE SET NULL,
    CONSTRAINT fk_inspection_sessions_assignee FOREIGN KEY (assigned_to)
        REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_inspection_sessions_creator FOREIGN KEY (created_by)
        REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Aturan siklus:

| Langkah | Endpoint | Status hasil | Efek |
|---|---|---|---|
| Buat sesi | `POST /api/staff/inspections` | `scheduled` (atau `draft` bila belum dijadwalkan) | `created_by`, `assigned_to`, `code` unik (`INS-YYYY-NNNN`) |
| Mulai | `POST /api/staff/inspections/{id}/start` | `in_progress` | `started_at` |
| Scan | `POST /api/staff/inspections/{id}/scan` | tetap `in_progress` | upsert `copy_inspections` |
| Selesaikan | `POST /api/staff/inspections/{id}/complete` | `completed` atau `completed_with_gaps` | `completed_at`; **tidak** mengubah status eksemplar |
| Batalkan | aksi admin | `cancelled` | tidak mengubah status eksemplar |

Error:

- Scan/complete saat sesi belum `in_progress` → `409 INSPECTION_NOT_IN_PROGRESS`.
- Scan pada sesi yang sudah selesai → `409 INSPECTION_ALREADY_COMPLETED`.
- `code` dibuat server, unik; format contoh `INS-2026-0001`.

### 3.4 Cakupan lokasi & daftar eksemplar yang harus ada

`scope_type`:

| Nilai | Arti | Kolom terisi |
|---|---|---|
| `all` | Semua eksemplar aktif | — |
| `category` | Satu kategori | `scope_category_id` |
| `location` | Satu lokasi rak | `scope_location_id` |
| `custom` | Daftar eksplisit (belum ada tabel penghubung) | **[GAP]** — lihat §13 |

Daftar target = eksemplar yang **seharusnya ada di rak**:

- `circulation_status = 'available'`
- `label_status = 'applied'`

Eksemplar `on_loan`, `reserved`, `maintenance`, `lost`, `retired` **tidak** masuk daftar "belum discan". UI menampilkan kelompok terpisah: "Tidak di rak (dipinjam)", "Tidak di rak (direservasi)", "Tidak di rak (perawatan)" (`02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §6; `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4.5).

Query patokan (verbatim, `03-DATABASE-AND-MIGRATION-DESIGN.md` §8.3):

```sql
SELECT c.*
FROM book_copies c
LEFT JOIN copy_inspections i
       ON i.book_copy_id = c.id
      AND i.inspection_session_id = ?
WHERE c.circulation_status = 'available'
  AND c.label_status = 'applied'
  AND i.id IS NULL;
```

Catatan:

- Bila cakupan `location`, tambahkan `AND c.location_id = ?` pada query di atas.
- Bila cakupan `category`, tambahkan join ke `books` dan filter `books.category_id = ?`.
- Eksemplar yang lokasinya `NULL` tidak bisa masuk cakupan lokasi; hanya masuk `all`/`category`.

### 3.5 Alur scan per eksemplar (ditemukan / tidak ditemukan / kondisi berubah)

DDL `copy_inspections` (verbatim):

```sql
CREATE TABLE copy_inspections (
    id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inspection_session_id BIGINT UNSIGNED NOT NULL,
    book_copy_id          BIGINT UNSIGNED NOT NULL,
    result                ENUM('found','not_found','skipped','damaged') NOT NULL,
    condition_observed    ENUM('excellent','good','fair','poor','damaged') NULL,
    location_observed_id  BIGINT UNSIGNED NULL,
    notes                 VARCHAR(255) NULL,
    photos                JSON         NULL,   -- path relatif, mis. ["copies/12/inspection-*.jpg"]
    inspected_by          BIGINT UNSIGNED NULL,
    inspected_at          TIMESTAMP    NOT NULL,
    created_at            TIMESTAMP    NULL,
    updated_at            TIMESTAMP    NULL,   -- diisi saat upsert scan ulang

    UNIQUE KEY uq_copy_inspections_session_copy (inspection_session_id, book_copy_id),
    KEY idx_copy_inspections_copy (book_copy_id, inspected_at),
    KEY idx_copy_inspections_result (result),

    CONSTRAINT fk_copy_inspections_session FOREIGN KEY (inspection_session_id)
        REFERENCES inspection_sessions (id) ON DELETE CASCADE,
    CONSTRAINT fk_copy_inspections_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE RESTRICT,
    CONSTRAINT fk_copy_inspections_location FOREIGN KEY (location_observed_id)
        REFERENCES locations (id) ON DELETE SET NULL,
    CONSTRAINT fk_copy_inspections_inspector FOREIGN KEY (inspected_by)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

`UNIQUE (session, copy)` menjamin idempotensi scan: scan ganda tidak menghasilkan dua baris (mendukung E-14). Scan ulang **memperbarui baris yang sama**, termasuk `photos` dan `updated_at` (HI-5).

Payload scan:

```json
{
  "copy_code": "PIP-EX-0007-0003",
  "result": "found",
  "condition_observed": "fair",
  "location_observed_id": 3,
  "photos": ["storage/copies/12/inspection-20261120-101500-a1b2c3.jpg"],
  "notes": null
}
```

Alur per hasil:

| `result` | Kapan | Efek |
|---|---|---|
| `found` | Eksemplar ada di rak | `condition_observed` dicatat; `location_observed_id` diisi; `last_inspected_at` diperbarui |
| `not_found` | Eksemplar **`available`** tidak ada di rak | Temuan dicatat; **tidak** mengubah `circulation_status`; menjadi bahan investigasi (§3.7) |
| `skipped` | Eksemplar sengaja dilewati (mis. sedang dipinjam, di meja, akses terkunci) | Dicatat; tidak dihitung sebagai ditemukan/tidak ditemukan |
| `damaged` | Ditemukan dalam kondisi rusak | `condition_observed` wajib; boleh memicu maintenance |

Validasi (HI-10):

- `result = not_found` **hanya** untuk eksemplar `available`. Bila eksemplar `on_loan`, `reserved`, `maintenance`, `lost`, atau `retired` → `409 INVALID_INSPECTION_RESULT`; gunakan `result = skipped` atau biarkan sistem mengelompokkannya sebagai "tidak di rak (status lain)".
- `condition_observed` wajib bila `result ∈ (found, damaged)`.
- `photos` opsional; disimpan di `copy_inspections.photos` (JSON array path relatif).
- `notes` max 255.

Aturan UI (`05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4.5):

| Aturan | Detail |
|---|---|
| I-1 | Eksemplar `on_loan`/`reserved`/`maintenance` **tidak** muncul di daftar "belum discan" |
| I-2 | Tombol "Selesaikan" memunculkan konfirmasi berisi jumlah belum discan |
| I-3 | Tidak ada tombol yang mengubah status eksemplar menjadi `lost` |
| I-4 | Eksemplar dengan lokasi berbeda ditandai ⚠ "Salah rak" |
| I-5 | Scan ulang eksemplar yang sama → update baris, bukan duplikat |

### 3.6 Hasil sesi & ringkasan penutupan

Respons `GET /api/staff/inspections/{id}`:

```json
{
  "id": 4, "code": "INS-2026-0004", "status": "in_progress",
  "progress": {
    "target_total": 120,
    "scanned": 87,
    "found": 84,
    "not_found": 3,
    "pending": 33
  },
  "by_status": {
    "on_loan": 12, "reserved": 2, "maintenance": 1, "available_not_scanned": 33
  }
}
```

Penutupan:

- `pending = 0` → status `completed`.
- `pending > 0` → status `completed_with_gaps`, dan daftar `not_inspected` disimpan.
- **Tidak** mengubah status eksemplar apa pun (E-20, BR-INSP-03).
- Ringkasan penutupan wajib menampilkan: diperiksa, tidak ditemukan, belum diperiksa, dan peringatan bahwa sesi akan ditandai "Selesai dengan celah".

### 3.7 Aturan "tidak pernah otomatis hilang" (2 sesi berturut + verifikasi admin)

Aturan keras:

1. Satu temuan `not_found` **tidak** mengubah status. Eksemplar tetap `available`.
2. Dua sesi inspeksi **berturut-turut** dengan `result = not_found` → sistem menandai `needs_investigation = TRUE` + `investigation_opened_at`. **Bukan** `lost`.
3. `lost` hanya boleh ditetapkan admin lewat `POST /api/staff/book-copies/{id}/mark-lost` dengan `reason` + `confirmed_by_inspection_ids`.
4. Eksemplar `on_loan` yang tidak ditemukan di rak **tidak boleh** diubah menjadi `lost` (BR-INSP-03; `409 INVALID_INSPECTION_RESULT` pada scan).

Flag investigasi (ADR-007) pada `book_copies`:

```
needs_investigation      BOOLEAN DEFAULT FALSE
investigation_opened_at  TIMESTAMP NULL
```

Command `inspections:flag-missing` mengisi flag otomatis (harian 03:00 WIB). Tidak ada tabel `copy_investigations`; riwayat lengkap tetap ada di `book_copy_events` + `copy_inspections`.

Query patokan (verbatim, `03-DATABASE-AND-MIGRATION-DESIGN.md` §8.4):

```sql
SELECT c.id, c.copy_code
FROM book_copies c
WHERE c.circulation_status = 'available'
  AND (
    SELECT COUNT(*) FROM copy_inspections i
    WHERE i.book_copy_id = c.id
      AND i.result = 'not_found'
      AND i.inspection_session_id IN (
        SELECT id FROM inspection_sessions
        WHERE status IN ('completed','completed_with_gaps')
        ORDER BY completed_at DESC LIMIT 2
      )
  ) = 2;
```

Tindak lanjut investigasi:

| Temuan | Tindakan |
|---|---|
| Salah rak | Pindahkan lokasi (`PUT .../location`) + event `location_changed`; flag dibersihkan |
| Sedang dipinjam | Tidak ada tindakan; `not_found` seharusnya tidak terjadi karena guard API |
| Di meja / lemari / ruang baca | Kembalikan ke rak; catat event/inspeksi ulang |
| Tidak ditemukan setelah verifikasi fisik | Admin `mark-lost` + alasan + tanggal |
| Ditemukan kembali | Admin `mark-found` → `available` (atau `maintenance` bila kondisi buruk) |

### 3.8 Edge case E-19, E-20

**E-19 — Buku dipindahkan rak**

- Aksi: staff ubah `location_id`; wajib catat `from`/`to`.
- Data: event `location_changed`; histori lokasi lengkap.
- Dampak inspeksi: `copy_inspections.location_observed_id` boleh berbeda dari `location_id` lama; setelah dipindahkan, target inspeksi berikutnya mengikuti lokasi baru.

**E-20 — Inspeksi belum selesai saat sesi ditutup**

- Sistem: status sesi `completed_with_gaps`, daftar `not_inspected` disimpan.
- Larangan: tidak boleh menghasilkan status `lost`.
- Konsekuensi: eksemplar yang belum diperiksa tetap `available`; tidak dianggap hilang; bisa masuk sesi berikutnya.

---

## 4. Pemeriksaan Saat Pengembalian

### 4.1 Pemeriksaan standar (< 30 detik)

Dilakukan bila tidak ada indikasi masalah.

| Item | Input | Nilai |
|---|---|---|
| Sampul | radio | baik / lecet / sobek / hilang |
| Halaman | radio | lengkap / ada coretan / ada sobek / ada halaman hilang |
| Kelengkapan | checkbox | lampiran/CD/peta ada |
| Bau/kelembapan | checkbox | normal / apek |
| Hasil | otomatis | `excellent` / `good` / `fair` |

Aturan: **hasil terburuk menang**. Satu item "Hilang" → `damaged`.

### 4.2 Eskalasi pemeriksaan mendalam

Dipicu bila:

- hasil standar = `poor` atau ada item "hilang"/"sobek",
- kondisi tercatat saat pinjam berbeda tingkat ≥ 2,
- member melaporkan kerusakan,
- eksemplar pernah maintenance dalam 90 hari terakhir.

Wajib: foto minimal 2 (keseluruhan + titik kerusakan), kategori kerusakan, deskripsi, estimasi biaya.

Komponen `ConditionForm.vue` memicu event `escalate` saat `condition ∈ (poor, damaged)` atau penurunan ≥ 2 tingkat. Dialog eskalasi menampilkan:

- minimal 2 foto (keseluruhan + titik rusak),
- kategori kerusakan (`Sampul | Halaman | Jilid | Lainnya`),
- deskripsi kerusakan (wajib),
- estimasi biaya perbaikan,
- usul denda (diisi staff, **tidak** otomatis).

> **Aturan keras (BR-CIRC-07):** denda kerusakan **tidak** dihitung otomatis dari selisih kondisi. Field denda selalu manual dan kosong secara default.

### 4.3 Matriks penilaian `ConditionForm`

| Sampul | Halaman | Kelengkapan | Bau | Hasil |
|---|---|---|---|---|
| Baik | Lengkap | Lengkap | Normal | `excellent` |
| Baik | Lengkap | Lengkap | Apek | `good` |
| Lecet | Lengkap | Lengkap | Normal | `good` |
| Lecet | Coretan | Lengkap | — | `fair` |
| Sobek | Sobek | — | — | `poor` |
| Sobek | Halaman hilang | — | — | `poor` |
| Hilang | — | — | — | `damaged` |

Struktur nilai form:

```ts
interface ConditionFormValue {
  cover: 'good' | 'worn' | 'torn' | 'missing'
  pages: 'complete' | 'marked' | 'torn' | 'missing'
  completeness: boolean
  damp: boolean
  condition: CopyCondition
  notes: string
  photos: string[]
}
```

Prop/emit:

| Prop | Tipe | Keterangan |
|---|---|---|
| `conditionOut` | `CopyCondition \| null` | Kondisi saat dipinjam |
| `modelValue` | `ConditionFormValue` | Hasil pemeriksaan kembali |
| `disabled` | `boolean` | |
| `outcome` | `'returned' \| 'lost'` | **Wajib** untuk mode pengembalian (ME-9) |

| Emit | Payload |
|---|---|
| `update:modelValue` | `ConditionFormValue` |
| `update:outcome` | `'returned' \| 'lost'` |
| `escalate` | dipicu saat `condition` ∈ (`poor`, `damaged`) |

Aksesibilitas: form memakai `<fieldset>` + `<legend>` per kelompok (A-6), dan status tidak dibedakan hanya dengan warna (A-2).

### 4.4 Kasus `condition_out` NULL

Bila peminjaman lama tidak punya `condition_out`:

- UI menampilkan: "Kondisi awal tidak tercatat. Peminjaman ini dibuat sebelum sistem mencatat kondisi saat pinjam. Denda kerusakan tidak dapat diusulkan otomatis."
- Bila staff menagih denda, isi manual beserta alasannya.
- Tidak ada usul otomatis, tidak ada pembanding, tidak ada backfill retroaktif.

Alasan: data lama tidak boleh direkayasa agar denda terlihat sah.

### 4.5 Foto wajib: kapan, berapa, penamaan file, retensi

| Kapan | Jumlah minimum | Disimpan di |
|---|---|---|
| Turun 1 tingkat | 0 (opsional) | `book_copy_events.metadata.photos[]` |
| Turun ≥ 2 tingkat | 1 (CD-02) | `book_copy_events.metadata.photos[]` |
| Pemeriksaan mendalam | 2 (keseluruhan + titik rusak) | `book_copy_events.metadata.photos[]` |
| Inspeksi `damaged` | 1 (opsional, dianjurkan) | `copy_inspections.photos` (JSON) |
| Maintenance — sebelum | 1 | `copy_maintenance.photo_before` |
| Maintenance — sesudah | 1 | `copy_maintenance.photo_after` |

Lokasi penyimpanan:

| Foto | Path | Kolom |
|---|---|---|
| Foto kondisi sebelum perbaikan | `storage/copies/{copy_id}/before-*.jpg` | `copy_maintenance.photo_before` |
| Foto kondisi sesudah perbaikan | `storage/copies/{copy_id}/after-*.jpg` | `copy_maintenance.photo_after` |
| Foto bukti kerusakan saat kembali | `storage/copies/{copy_id}/return-*.jpg` | `book_copy_events.metadata.photos[]` |
| Foto inspeksi | `storage/copies/{copy_id}/inspection-*.jpg` | `copy_inspections.photos` (JSON) |

Penamaan file:

```
copies/{book_copy_id}/{context}-{YYYYMMDDHHMMSS}-{random6}.jpg
```

Contoh: `copies/12/return-20261115143022-a7f3c1.jpg`

Aturan media (M-1..M-6):

| # | Aturan |
|---|---|
| M-1 | Path disimpan relatif, bukan URL absolut |
| M-2 | Format: JPEG, maks 2 MB per foto |
| M-3 | Resize maks 1600 px sisi terpanjang |
| M-4 | Foto **tidak** dihapus saat eksemplar di-retire (bukti audit) |
| M-5 | Retensi: **OPEN QUESTION (GAP-08)** — desain awal: simpan 3 tahun |
| M-6 | Foto tidak pernah dikirim ke mobile member |

Retensi default: `copy_photo_retention_days = 1095` (3 tahun), dapat diubah lewat `settings` (§9.3 / `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §7.6). Bila disk penuh: transaksi tanpa foto wajib tetap jalan; transaksi dengan foto wajib ditolak `422 PHOTOS_REQUIRED` (bukan partial write).

---

## 5. Maintenance

### 5.1 Jenis tindakan

`copy_maintenance.action`:

| Nilai | Arti operasional | Contoh |
|---|---|---|
| `repair_internal` | Perbaikan dikerjakan sendiri oleh staff | Lem jilid, press sampul, bersihkan noda |
| `repair_external` | Perbaikan diserahkan ke vendor | Jahit ulang, laminasi, restorasi |
| `replace` | Eksemplar diganti unit baru (judul sama) | Halaman hilang permanen; unit baru didaftarkan |
| `retire` | Dikeluarkan dari koleksi | Rusak berat, tidak ekonomis diperbaiki |

Pemetaan istilah operasional:

| Istilah lapangan | Nilai yang dipakai | Catatan |
|---|---|---|
| Repair | `repair_internal` / `repair_external` | Pilih berdasarkan siapa yang mengerjakan |
| Rebind (jilid ulang) | `repair_internal` atau `repair_external` | **[ASUMSI]** tidak ada enum khusus; jelaskan di `description` |
| Clean (bersihkan) | `repair_internal` | **[ASUMSI]** sama |
| Replace label | **Bukan** aksi maintenance | Termasuk domain label (`label_status`, event `label_reprinted`); lihat `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §9.7 |
| Lainnya | `repair_internal` + deskripsi | Bila butuh jenis baru, tambah nilai enum lewat migration |

`severity`: `minor` (ringan), `moderate` (sedang), `severe` (berat).

`source`: `inspection`, `return`, `report`, `manual`.

### 5.2 Alur: lapor → jadwalkan → kerjakan → selesai → kembali ke rak

```
[Staff] temukan kerusakan (saat return / inspeksi / laporan member)
   -> buat copy_maintenance
        severity: minor | moderate | severe
        status: reported
   -> eksemplar status -> maintenance
   -> penentuan tindakan: repair_internal | repair_external | replace | retire
   -> biaya, PIC, estimasi selesai
   -> selesai: status completed, foto sesudah, eksemplar -> available (aksi eksplisit)
   -> gagal: status unrepairable -> eksemplar -> retired atau lost
```

Status `copy_maintenance`:

| Status | Arti | Transisi berikutnya |
|---|---|---|
| `reported` | Kasus dibuka | `assessed`, `cancelled` |
| `assessed` | Sudah dinilai, tindakan ditentukan | `in_progress`, `cancelled` |
| `in_progress` | Sedang dikerjakan | `completed`, `unrepairable` |
| `completed` | Selesai; `completed_at` diisi | — |
| `unrepairable` | Tidak dapat diperbaiki | Eksemplar → `retired` atau `lost` |
| `cancelled` | Kasus batal | — |

Aturan:

- Membuka kasus **wajib** membuat eksemplar `maintenance` (bila belum).
- Menutup kasus dengan `restore_to_available = true` mengembalikan eksemplar ke `available` **hanya** bila `condition ∈ (excellent, good, fair)` (T-11).
- `action = retire` **admin only**.
- `unrepairable` tidak otomatis `retired`; admin memutuskan `retired` atau `lost`.
- Setiap transisi menulis `book_copy_events` (`maintenance_opened`, `maintenance_closed`, `retired`).

Kontrak endpoint: `04-BACKEND-AND-API-SPECIFICATION.md` §7.3. Layar: `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4.5.

### 5.3 Efek terhadap `circulation_status` dan `condition`

| Kejadian | `circulation_status` | `condition` | Event |
|---|---|---|---|
| Kasus dibuka dari `available` | `available` → `maintenance` | tetap | `maintenance_opened` |
| Kasus dibuka dari return `poor`/`damaged` | `on_loan` → `maintenance` | `condition_in` | `returned` + `maintenance_opened` |
| Kasus dibuka dari `pending_label` kondisi buruk | `pending_label` → `maintenance` | tetap | `maintenance_opened` (T-02b) |
| Kasus selesai, kondisi minimal `fair` | `maintenance` → `available` | boleh naik (mis. `poor` → `fair`) | `maintenance_closed` |
| Kasus selesai, kondisi masih `poor`/`damaged` | tetap `maintenance` | tetap | — (belum boleh `available`) |
| Kasus `unrepairable` | `maintenance` → `retired` atau `lost` | tetap | `retired` |
| `condition = damaged` di luar maintenance | dipaksa `maintenance` | `damaged` | `condition_changed` |

Larangan:

- `maintenance → on_loan` langsung (harus lewat `available`).
- `reserved → maintenance` langsung (batalkan reservasi dulu; T-05 lalu T-10).
- `condition` diubah otomatis oleh scheduler (CD-04).

### 5.4 Biaya & pencatatan

| Kolom | Isi |
|---|---|
| `estimated_cost` | Estimasi biaya (rupiah, `INT UNSIGNED`) |
| `actual_cost` | Biaya aktual setelah selesai |
| `vendor` | Nama vendor bila `repair_external` |
| `pic_user_id` | Penanggung jawab internal |
| `photo_before` / `photo_after` | Bukti visual |

Aturan:

- Biaya maintenance **bukan** `fine_cases`; tidak menagih member.
- Kerugian eksemplar `lost` di rak dicatat sebagai laporan internal, bukan denda (lihat §6.6).
- Laporan biaya perawatan: R-6 (`02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §7.4.2).
- Tidak ada integrasi akuntansi/aset (di luar cakupan, `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §7.10).

### 5.5 `copy_maintenance` — struktur data

DDL (verbatim):

```sql
CREATE TABLE copy_maintenance (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_copy_id   BIGINT UNSIGNED NOT NULL,
    source         ENUM('inspection','return','report','manual') NOT NULL DEFAULT 'manual',
    inspection_id  BIGINT UNSIGNED NULL,
    borrowing_id   BIGINT UNSIGNED NULL,
    severity       ENUM('minor','moderate','severe') NOT NULL DEFAULT 'minor',
    status         ENUM('reported','assessed','in_progress','completed',
                        'unrepairable','cancelled')
                   NOT NULL DEFAULT 'reported',
    action         ENUM('repair_internal','repair_external','replace','retire') NULL,
    description    TEXT         NULL,
    estimated_cost INT UNSIGNED NULL,
    actual_cost    INT UNSIGNED NULL,
    vendor         VARCHAR(150) NULL,
    pic_user_id    BIGINT UNSIGNED NULL,
    started_at     TIMESTAMP    NULL,
    completed_at   TIMESTAMP    NULL,
    photo_before   VARCHAR(255) NULL,
    photo_after    VARCHAR(255) NULL,
    created_by     BIGINT UNSIGNED NOT NULL,
    created_at     TIMESTAMP    NULL,
    updated_at     TIMESTAMP    NULL,

    KEY idx_copy_maintenance_copy (book_copy_id, status),
    KEY idx_copy_maintenance_status (status),
    KEY idx_copy_maintenance_pic (pic_user_id),

    CONSTRAINT fk_copy_maintenance_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE RESTRICT,
    CONSTRAINT fk_copy_maintenance_inspection FOREIGN KEY (inspection_id)
        REFERENCES copy_inspections (id) ON DELETE SET NULL,
    CONSTRAINT fk_copy_maintenance_borrowing FOREIGN KEY (borrowing_id)
        REFERENCES borrowings (id) ON DELETE SET NULL,
    CONSTRAINT fk_copy_maintenance_pic FOREIGN KEY (pic_user_id)
        REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_copy_maintenance_creator FOREIGN KEY (created_by)
        REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Kamus data ringkas:

| Kolom | Tipe | Null | Deskripsi |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | PK |
| `book_copy_id` | BIGINT UNSIGNED | tidak | FK `book_copies` |
| `source` | ENUM | tidak | `inspection/return/report/manual` |
| `inspection_id` | BIGINT UNSIGNED | ya | FK `copy_inspections` |
| `borrowing_id` | BIGINT UNSIGNED | ya | FK `borrowings` |
| `severity` | ENUM | tidak | `minor/moderate/severe` |
| `status` | ENUM | tidak | `reported/assessed/in_progress/completed/unrepairable/cancelled` |
| `action` | ENUM | ya | `repair_internal/repair_external/replace/retire` |
| `description` | TEXT | ya | |
| `estimated_cost` / `actual_cost` | INT UNSIGNED | ya | Rupiah |
| `vendor` | VARCHAR(150) | ya | |
| `pic_user_id` | BIGINT UNSIGNED | ya | FK `users` |
| `started_at` / `completed_at` | TIMESTAMP | ya | |
| `photo_before` / `photo_after` | VARCHAR(255) | ya | Path storage |
| `created_by` | BIGINT UNSIGNED | tidak | FK `users` |

---

## 6. Buku Rusak, Hilang, dan Tidak Layak Pakai

### 6.1 Rusak ringan / sedang / berat — tindakan

| Tingkat | `severity` | Contoh | Kondisi | Tindakan | Status sirkulasi |
|---|---|---|---|---|---|
| Ringan | `minor` | Lecet sampul, coretan, sudut terlipat | `fair` / `good` | `repair_internal` (opsional), catat | tetap `available` bila masih layak |
| Sedang | `moderate` | Sobek 5 cm, jilid longgar, halaman lepas sebagian | `poor` | Buka `copy_maintenance`, `repair_internal`/`repair_external` | `maintenance` |
| Berat | `severe` | Sampul hilang, banyak halaman hilang, basah parah | `damaged` | `repair_external`, `replace`, atau `retire` | `maintenance` → `available`/`retired` |

Aturan:

- `condition = damaged` **selalu** memaksa `maintenance` (CD-03).
- Eksemplar `poor` tidak boleh `available` (T-02/T-11).
- Kerusakan ditemukan saat return: lihat E-06 — `condition_out = good`, hasil `poor` → usul denda kerusakan (tidak auto-commit), eksemplar `maintenance`, `fine_case` damage bila staff konfirmasi.
- Kerusakan ditemukan saat inspeksi: `result = damaged` + `condition_observed`; buka maintenance.

### 6.2 Hilang saat dipinjam (alur lengkap + `outcome = lost` per ADR-011)

```
Member lapor / staff temukan saat return
  -> staff pilih outcome = "Hilang" pada layar pengembalian
  -> borrowing -> returned (condition_in = NULL)
  -> eksemplar -> lost
  -> fine_case type=lost (replacement_price)
  -> member diblokir sampai lunas
```

Detail:

- `outcome = 'lost'` pada `POST /api/staff/scan/checkin`.
- `condition_in` **wajib NULL**; `lost` bukan nilai kondisi (ADR-011).
- `borrowing.status = returned`, `return_date` diisi.
- `book_copies.circulation_status = lost`; `condition` tidak diubah (tidak diketahui).
- `fine_case` type `lost` otomatis; nominal dari prioritas: `book_copies.replacement_price` → `books.replacement_price` → `settings.fine_lost`.
- `books.stock` **tidak berubah** karena eksemplar `lost` masih dihitung sebagai unit koleksi yang tidak tersedia (definisi resmi `03-DATABASE-AND-MIGRATION-DESIGN.md` §5). Tidak ada `decrement('stock')`.
- Member diblokir lewat `members.is_blocked_by_fine = true` sampai lunas.
- Event `lost_reported`.
- Stok tersedia turun **karena eksemplar keluar dari hitungan `available`**, bukan karena `decrement` (E-07).

### 6.3 Hilang di rak (alur lengkap + `needs_investigation`)

```
Inspeksi: not_found (2 sesi berturut-turut)
  -> sistem membuat "copy_investigation" (tugas verifikasi), BUKAN status lost
  -> staff cek: salah rak? sedang dipinjam? di meja? di lemari?
  -> jika terkonfirmasi hilang -> aksi admin: mark lost + alasan + tanggal
  -> jika ditemukan -> clear flag, catat event
```

Detail:

- Inspeksi pertama `not_found` → **tidak ada perubahan status** (E-08).
- Dua sesi berturut → `needs_investigation = TRUE`, `investigation_opened_at` diisi.
- `circulation_status` tetap `available` selama investigasi.
- Admin `POST /api/staff/book-copies/{id}/mark-lost` dengan `reason` + `confirmed_by_inspection_ids` → `circulation_status = lost`, `lost_reported_at`, event `lost_confirmed`.
- **Tidak ada denda** untuk hilang di rak; tidak ada member yang bertanggung jawab (`02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §7.2.8).
- Kerugian dicatat sebagai laporan internal (R-9), bukan `fine_cases`.

> **[PERLU KEPUTUSAN PEMILIK] — kontradiksi stok.** `03-DATABASE-AND-MIGRATION-DESIGN.md` §5 menyatakan `books.stock` **tidak berubah** saat eksemplar `lost` (masih dihitung sebagai unit koleksi). `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §7.2.8 menyatakan `books.stock` **berkurang** untuk eksemplar hilang di rak. Keduanya tidak bisa benar bersamaan. Definisi resmi `stock = COUNT(book_copies WHERE circulation_status != 'retired')` berarti `lost` **tetap dihitung**. Rekomendasi: pertahankan definisi resmi; perbaiki §2.8 menjadi "tidak tersedia, tetapi tetap tercatat sebagai unit koleksi". Perlu keputusan sebelum implementasi.

### 6.4 Ditemukan kembali

- Awal: `lost`.
- Aksi admin `POST /api/staff/book-copies/{id}/mark-found`.
- Hasil: `available` (bila kondisi layak) atau `maintenance` (bila kondisi buruk) — T-14/T-15.
- `needs_investigation = FALSE`, `investigation_opened_at = NULL`.
- Event `found` (+ `maintenance_opened` bila masuk maintenance).
- Denda kehilangan yang sudah dibayar **tidak** otomatis direfund; keputusan manual.
- Notifikasi ke member terkait: opsional.
- `lost_reported_at` dipertahankan sebagai histori; jangan dihapus.

### 6.5 `retired` / tidak layak pakai

- `circulation_status = retired` adalah terminal. Kode tidak pernah dipakai ulang (BR-COPY-08).
- Wajib `retired_at` + `retired_reason` (min 10 karakter).
- `books.stock` −1 via observer (retired tidak dihitung).
- `book_copies` **tidak boleh** hard delete bila punya histori. Hard delete hanya bila: 0 `borrowings`, ≤ 1 event (`created`), dan dibuat < 24 jam lalu → selain itu `409 COPY_HAS_HISTORY` (E-18, ME-5).
- Scan eksemplar `retired` → tampilkan "Eksemplar sudah dikeluarkan dari koleksi" + tanggal + alasan; tidak ada transisi (E-22).
- `retired → apa pun` dilarang (T-17 terminal).
- Retire dari `on_loan`/`reserved` ditolak `409 INVALID_TRANSITION`; selesaikan dulu peminjaman/reservasi.
- Retire **admin only**.
- Foto tidak dihapus saat retire (M-4).

### 6.6 Denda & penggantian

Rujukan tabel denda dan rumus: `04-BACKEND-AND-API-SPECIFICATION.md` §10.1. Jangan menduplikasi tabel denda di sini.

Aturan yang mengikat domain ini:

| Kejadian | Denda | Catatan |
|---|---|---|
| Kembali dengan kondisi turun 1 tingkat | Usul denda ringan; staff memutuskan | Manual, tidak auto |
| Kembali dengan kondisi `poor` | Denda kerusakan **manual** | Wajib foto |
| Kembali dengan kondisi `damaged` | Denda kerusakan **manual** + maintenance | Wajib foto |
| Hilang saat dipinjam (`outcome = lost`) | Denda kehilangan **otomatis** (`replacement_price`) | `condition_in = NULL` |
| Hilang di rak | **Tidak ada denda** | Tidak ada penanggung jawab |
| `condition_out` NULL | **Tidak ada usul otomatis** | Staff isi manual + alasan |
| Ditemukan kembali setelah denda hilang dibayar | Tidak auto-refund | Keputusan manual |

---

## 7. Perpindahan Lokasi

### 7.1 Struktur `locations`

DDL (verbatim):

```sql
CREATE TABLE locations (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code          VARCHAR(20)  NOT NULL,           -- 'A-01-03'
    name          VARCHAR(100) NOT NULL,           -- 'Rak Fiksi Lantai 1'
    parent_id     BIGINT UNSIGNED NULL,            -- hierarki opsional (lantai → rak)
    floor         VARCHAR(20)  NULL,
    zone          VARCHAR(20)  NULL,
    shelf         VARCHAR(20)  NULL,
    description   VARCHAR(255) NULL,
    is_active     BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at    TIMESTAMP    NULL,
    updated_at    TIMESTAMP    NULL,
    UNIQUE KEY uq_locations_code (code),
    KEY idx_locations_parent (parent_id),
    KEY idx_locations_active (is_active),
    CONSTRAINT fk_locations_parent FOREIGN KEY (parent_id)
        REFERENCES locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Catatan:

- `code` adalah yang dicetak/ditampilkan (`A-01-03`). Format baku **OPEN QUESTION (GAP-07)**; desain hanya mensyaratkan `VARCHAR(20)` + unique.
- Hierarki opsional (`parent_id`) supaya tidak memaksa struktur yang belum disepakati.
- `is_active = false` untuk menonaktifkan lokasi tanpa menghapus.
- Hapus lokasi hanya bila 0 eksemplar; selain itu nonaktifkan (`05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4.5).

### 7.2 Aturan pindah rak / pindah cabang

Pindah rak:

- Endpoint `PUT /api/staff/book-copies/{id}/location`.
- Payload: `{ "location_id": 5, "reason": "Relokasi rak fiksi" }`.
- `location_id` wajib exists + `is_active = true`.
- `reason` wajib, min 10 karakter, max 255.
- Efek: `book_copies.location_id` berubah; event `location_changed` dengan `metadata: {"from_location_id":3,"to_location_id":5}`.
- Wajib mencatat `from`/`to` (E-19).
- Lokasi boleh `NULL` (belum ditentukan); pindah ke `NULL` juga harus beralasan.

Pindah cabang:

- Model `locations` hanya punya hierarki `parent_id`; **tidak ada** kolom `branch_id`/`library_id`.
- Pindah cabang saat ini direpresentasikan sebagai pindah ke lokasi lain di hierarki berbeda. **[ASUMSI]** Bila perpustakaan multi-cabang nyata, tambahkan entitas cabang atau level atas `locations`; jangan menambah kolom di `book_copies`.
- Pindah cabang tidak mengubah `copy_code` (imutabel, BR-COPY-08).
- Pindah cabang wajib tercatat di `book_copy_events` + laporan; pertimbangkan `audit_logs` bila menyangkut aset bernilai.

### 7.3 Dampak ke inspeksi & laporan

| Area | Dampak |
|---|---|
| Target inspeksi | Dihitung dari `book_copies.location_id` saat sesi dijalankan; pindah rak setelah sesi dibuat mengubah target |
| Deteksi salah rak | `copy_inspections.location_observed_id` dibandingkan dengan `book_copies.location_id`; beda → ⚠ "Salah rak" (I-4) |
| `last_inspected_at` | Tidak di-reset saat pindah; tetap histori inspeksi terakhir |
| Laporan per lokasi | `LocationsView` menampilkan jumlah eksemplar per lokasi (`05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4.5) |
| Laporan kehilangan | Tetap dihitung dari `circulation_status`, bukan lokasi |
| Sesi `completed_with_gaps` | Eksemplar yang pindah keluar cakupan dianggap belum diperiksa; tidak dianggap hilang |

### 7.4 Audit perpindahan

- Event `book_copy_events.event_type = 'location_changed'`.
- `metadata` wajib memuat `from_location_id` dan `to_location_id`.
- `reason` wajib.
- `actor_id` + `actor_role` diisi.
- `audit_logs` **tidak wajib** untuk pindah rak rutin (lihat `04-BACKEND-AND-API-SPECIFICATION.md` §9.5: `copy.location_changed` → `book_copy_events`, `reason` wajib). Tambahkan `audit_logs` bila pindah menyangkut mutasi aset antar-cabang.
- Riwayat lokasi lengkap = rangkaian event `location_changed`; tidak ada tabel histori lokasi terpisah.

---

## 8. Audit Trail

### 8.1 Apa yang dicatat

| Aksi | Tabel | Wajib `reason` | Before/after |
|---|---|---|---|
| Semua transisi status eksemplar | `book_copy_events` | tidak (kecuali manual) | `from_status`/`to_status` |
| `copy.created` | `book_copy_events` | tidak | `NULL` → `pending_label` |
| `copy.status_changed` | `book_copy_events` | tidak (kecuali manual) | status |
| `copy.condition_changed` | `book_copy_events` | ya | `from_condition`/`to_condition` |
| `copy.condition_changed` turun ≥ 2 tingkat | **keduanya** | ya | kondisi + `audit_logs.before/after` |
| `copy.location_changed` | `book_copy_events` | ya | `metadata.from_location_id`/`to_location_id` |
| Retire | `book_copy_events` + `audit_logs` | ya | status + `retired_at`/`retired_reason` |
| Tandai hilang | `book_copy_events` + `audit_logs` | ya | status + `lost_reported_at` |
| Tandai ditemukan | `book_copy_events` + `audit_logs` | ya | status |
| Hapus eksemplar | `audit_logs` | ya | snapshot baris |
| `label.reprinted` | `book_copy_events` | ya | jumlah, aktor |
| `label.mismatch` | **keduanya** | ya | identitas dipertanyakan |
| `inspection.completed` | `audit_logs` | tidak | ringkasan sesi |
| `maintenance.closed` | `audit_logs` | tidak | status + biaya |
| `settings.changed` | `audit_logs` | tidak | key/value |
| `isbn.changed` | `audit_logs` | ya | nilai lama/baru |
| Cetak ulang label > 3× | `audit_logs` | ya | `print_count` |

Kolom audit untuk setiap baris: `actor_id`, `actor_role`, `action`, `entity_type`, `entity_id`, `before`, `after`, `reason`, `ip_address`, `user_agent`, `created_at`.

### 8.2 `book_copy_events` — semua `event_type` + contoh timeline eksemplar

DDL (verbatim):

```sql
CREATE TABLE book_copy_events (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_copy_id  BIGINT UNSIGNED NOT NULL,
    event_type    VARCHAR(40)  NOT NULL,
    from_status   VARCHAR(20)  NULL,
    to_status     VARCHAR(20)  NULL,
    from_condition VARCHAR(20) NULL,
    to_condition  VARCHAR(20)  NULL,
    actor_id      BIGINT UNSIGNED NULL,
    actor_role    VARCHAR(20)  NULL,
    reason        VARCHAR(255) NULL,
    metadata      JSON         NULL,
    ip_address    VARCHAR(45)  NULL,
    created_at    TIMESTAMP    NULL,                   -- sengaja tanpa updated_at

    KEY idx_copy_events_copy_time (book_copy_id, created_at),
    KEY idx_copy_events_type (event_type),
    KEY idx_copy_events_actor (actor_id),
    KEY idx_copy_events_created (created_at),

    CONSTRAINT fk_copy_events_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE RESTRICT,
    CONSTRAINT fk_copy_events_actor FOREIGN KEY (actor_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Aturan:

- **Append-only.** Tidak ada `UPDATE`/`DELETE` dari aplikasi.
- `event_type` divalidasi di level aplikasi (PHP enum `BookCopyEventType`), bukan DB enum — supaya penambahan tipe tidak butuh migration.
- `metadata` menyimpan detail spesifik: `{"from_location_id":3,"to_location_id":7}`, `{"inspection":{...},"photos":[...]}`.

Semua `event_type`:

| `event_type` | Kapan | `from_status` → `to_status` |
|---|---|---|
| `created` | registrasi | `NULL` → `pending_label` |
| `label_printed` | batch cetak | — |
| `label_applied` | stiker ditempel | — |
| `label_reprinted` | cetak ulang | — |
| `status_changed` | transisi status tanpa event khusus | mis. `pending_label` → `available` |
| `reserved` | reservasi | `available` → `reserved` |
| `reservation_expired` | scheduler | `reserved` → `available` |
| `reservation_cancelled` | staff | `reserved` → `available` |
| `checked_out` | konfirmasi pinjam | `reserved` → `on_loan` |
| `returned` | pengembalian | `on_loan` → `available` |
| `condition_changed` | ubah kondisi | — |
| `location_changed` | pindah rak | — |
| `maintenance_opened` | mulai perbaikan | → `maintenance` |
| `maintenance_closed` | selesai perbaikan | `maintenance` → `available` |
| `lost_reported` | lapor hilang | → `lost` |
| `lost_confirmed` | verifikasi admin | `available` → `lost` |
| `found` | ditemukan | `lost` → `available` |
| `retired` | keluar koleksi | `*` → `retired` |
| `qr_unreadable` | QR tidak terbaca | — (tidak ubah status) |
| `manual_identification` | input kode manual | — |
| `label_mismatch` | QR tertukar | — |

Kolom wajib: `book_copy_id`, `event_type`, `from_status`, `to_status`, `from_condition`, `to_condition`, `actor_id`, `reason`, `metadata` (JSON), `created_at`.

Contoh timeline satu eksemplar:

```
Hari 0    Registrasi       copy_code=PIP-EX-0001-0001, condition=excellent,
                           circulation=available, label=pending
Hari 0    Cetak label      label=printed
Hari 1    Tempel label     label=applied → circulation=available (final)
Hari 30   Dipinjam         circulation=on_loan, borrowing=active
Hari 37   Kembali          condition_in=fair, circulation=available
Hari 120  Inspeksi         ditemukan, condition=fair, lokasi=A-01-03
Hari 200  Dipinjam lagi    circulation=on_loan
Hari 207  Kembali rusak    condition_in=poor, circulation=maintenance
Hari 210  Perbaikan        copy_maintenance status=completed, condition=fair
Hari 210  Kembali edar     circulation=available (aksi eksplisit)
Hari 500  Inspeksi gagal 2× → investigasi → hilang
Hari 515  Verifikasi admin circulation=lost, lost_reported_at
Hari 700  Ditemukan        circulation=available
Hari 900  Retire           circulation=retired, retired_reason="rusak berat"
```

Setiap baris di atas menghasilkan **satu baris `book_copy_events`**. Tidak ada perubahan status tanpa event.

### 8.3 `audit_logs` — DDL, isi minimal, append-only

DDL (verbatim):

```sql
CREATE TABLE audit_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id    BIGINT UNSIGNED NULL,
    actor_role  VARCHAR(20)  NULL,
    action      VARCHAR(60)  NOT NULL,          -- 'copy.retired', 'book.isbn_changed'
    entity_type VARCHAR(60)  NOT NULL,          -- 'book_copy', 'book', 'borrowing'
    entity_id   BIGINT UNSIGNED NOT NULL,
    before      JSON         NULL,
    after       JSON         NULL,
    reason      VARCHAR(255) NULL,
    ip_address  VARCHAR(45)  NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  TIMESTAMP    NULL,

    KEY idx_audit_logs_entity (entity_type, entity_id),
    KEY idx_audit_logs_actor (actor_id),
    KEY idx_audit_logs_action (action),
    KEY idx_audit_logs_created (created_at),

    CONSTRAINT fk_audit_logs_actor FOREIGN KEY (actor_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Kamus data ringkas:

| Kolom | Tipe | Null | Deskripsi |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | PK |
| `actor_id` | BIGINT UNSIGNED | ya | FK `users`; NULL = sistem |
| `actor_role` | VARCHAR(20) | ya | Snapshot role |
| `action` | VARCHAR(60) | tidak | `copy.retired`, `copy.lost_confirmed`, dst. |
| `entity_type` | VARCHAR(60) | tidak | `book_copy`, `book`, `borrowing` |
| `entity_id` | BIGINT UNSIGNED | tidak | |
| `before` / `after` | JSON | ya | Diff |
| `reason` | VARCHAR(255) | ya | |
| `ip_address` / `user_agent` | VARCHAR | ya | |
| `created_at` | TIMESTAMP | ya | Tanpa `updated_at` |

Isi minimal setiap baris: `actor_id`, `actor_role`, `action`, `entity_type`, `entity_id`, `before`, `after`, `reason`, `ip_address`, `user_agent`, `created_at`.

Pembagian tanggung jawab:

| Tabel | Isi | Kapan dipakai |
|---|---|---|
| `book_copy_events` | Domain event eksemplar | Riwayat yang **dilihat staff** di UI |
| `audit_logs` | Jejak keamanan & perubahan data sensitif | Investigasi, kepatuhan |

Keduanya ditulis untuk transisi besar (retire, lost, override). Untuk perubahan rutin (pinjam/kembali), cukup `book_copy_events`.

Append-only:

- Tidak ada endpoint untuk mengubah/menghapus `book_copy_events` atau `audit_logs`. Bahkan admin tidak bisa.
- Pembersihan hanya lewat retensi terjadwal (bila diperlukan).
- Model `book_copy_events` memakai `$timestamps = false`; `created_at` diisi eksplisit.

### 8.4 Yang TIDAK boleh masuk log

| Data | Alasan |
|---|---|
| `password`, `token`, `Authorization` header | Kredensial |
| `members.identity_number` | Data pribadi |
| Isi foto (biner) | Besar; simpan path saja |
| Payload QR member lengkap | Bisa memuat data pribadi |
| Nama peminjam di endpoint mobile | BR-AUDIT-03 / DP-1 |
| `copy_code` di endpoint member | Member tidak perlu identitas unit |

Aturan tambahan:

- `before`/`after` pada `audit_logs` tidak boleh memuat password/token.
- Ekspor laporan yang memuat nama member harus tercatat di `audit_logs` (DP-3).
- Foto tidak pernah disajikan tanpa token (DP-4).

### 8.5 Retensi

| Data | Retensi | Sumber |
|---|---|---|
| `book_copy_events` | **permanen** | `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §11.4 |
| `audit_logs` (tabel) | **2 tahun** | `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §11.4 |
| Kanal log `audit` | 90 hari | `04-BACKEND-AND-API-SPECIFICATION.md` §9.1 |
| Kanal log `copy` | 30 hari | idem |
| Log aplikasi (`stack`) | 14–30 hari | idem |
| Foto kondisi / maintenance / inspeksi | 3 tahun (`copy_photo_retention_days = 1095`) | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §7.5.3; **GAP-08** |
| Foto setelah retire | tidak dihapus otomatis | M-4 |

Catatan: "kanal log 90 hari" dan "tabel `audit_logs` 2 tahun" adalah dua hal berbeda — jangan disamakan. Tabel adalah sumber audit; kanal log hanya observability.

---

## 9. Jadwal & Penanggung Jawab

### 9.1 Jadwal inspeksi (harian/mingguan/bulanan/tahunan)

Tidak ada jadwal yang dipaksakan kode. Usulan operasional:

| Frekuensi | Cakupan | Tujuan | PIC | Catatan |
|---|---|---|---|---|
| Harian | Rak yang baru menerima pengembalian | Rapikan + cek kondisi cepat | Staff sirkulasi | Bukan sesi formal; bisa tanpa `inspection_sessions` |
| Mingguan | Rak berisiko (fiksi populer, referensi) | Deteksi salah rak | Staff koleksi | Sesi kecil, `scope_type = location` |
| Bulanan | Satu kategori / zona bergilir | Sampling kondisi | Staff koleksi | `scope_type = category` |
| Kuartalan | Seluruh koleksi | Stock opname penuh | Admin + staff | `scope_type = all`; paling umum |
| Tahunan | Seluruh koleksi + review retire | Audit koleksi | Admin | Gabung dengan laporan tahunan |

**[PERLU KEPUTUSAN PEMILIK]** frekuensi final dan apakah stock opname penuh cukup 1×/tahun.

Jadwal teknis yang sudah ditetapkan:

| Command | Jadwal (WIB) | Fungsi |
|---|---|---|
| `inspections:flag-missing` | 03:00 harian | Menandai `needs_investigation` setelah 2 sesi `not_found` |
| `books:recalculate-stock` | 02:00 harian | Rekonsiliasi cache `books.stock` |
| `copies:expire-reservations` | tiap 15 menit | Melepas reservasi kedaluwarsa |
| `borrowings:mark-overdue` | 00:05 harian | Menyelaraskan enum `overdue` (sumber kebenaran tetap `due_date`) |

### 9.2 Matriks RACI (admin / petugas / member / sistem)

R = Responsible, A = Accountable, C = Consulted, I = Informed.

| Aktivitas | Admin | Petugas/Staff | Member | Sistem |
|---|---|---|---|---|
| Buat sesi inspeksi | A/R | I | — | — |
| Jadwalkan & tugaskan | A/R | I | — | — |
| Jalankan sesi (scan) | C | A/R | — | I |
| Selesaikan sesi | I | A/R | — | R (hitung progres) |
| Tandai `not_found` | I | A/R | — | — |
| Flag `needs_investigation` (2 sesi) | I | I | — | A/R |
| Verifikasi fisik investigasi | A | R | — | — |
| Tandai `lost` (rak) | A/R | C | — | I |
| Tandai `found` | A/R | C | — | I |
| Buka kasus maintenance | I | A/R | I (lapor) | — |
| Tutup kasus maintenance | I | A/R | — | I |
| Retire eksemplar | A/R | C | — | I |
| Ubah kondisi | I | A/R | — | I |
| Pindah lokasi | I | A/R | — | I |
| Lihat audit trail | A/R | C (hanya `book_copy_events`) | — | — |
| Ubah setting retensi/foto | A/R | — | — | — |

### 9.3 Command & scheduler terkait

Rujukan kontrak & penjadwalan: `04-BACKEND-AND-API-SPECIFICATION.md` §10.7.

| Command | Frekuensi | Idempoten | `--dry-run` | Modul terdampak |
|---|---|---|---|---|
| `copies:expire-reservations` | 15 menit | ya | ya | `book_copies`, notifikasi |
| `books:recalculate-stock` | harian 02:00 | ya | ya | `books.stock` |
| `inspections:flag-missing` | harian 03:00 | ya | ya | `book_copies.needs_investigation` |
| `borrowings:mark-overdue` | harian 00:05 | ya | ya | `borrowings.status` (pola existing) |

Semua wajib: `->withoutOverlapping()`, `->onOneServer()`, `->timezone('Asia/Jakarta')`.

Prasyarat: cron `* * * * * php artisan schedule:run` aktif. Bila scheduler mati: investigasi tidak pernah ditandai, cache stok drift tidak terdeteksi. Health check `GET /api/health/copy` mengembalikan `last_scheduler_run` dan menandai `stale` bila > 10 menit.

Setting terkait:

| Key | Default | Fungsi |
|---|---|---|
| `copy_inspection_missing_threshold` | 2 | Jumlah sesi `not_found` sebelum investigasi |
| `copy_photo_retention_days` | 1095 | Retensi foto |
| `book_copy_enabled` | false | Feature flag |

---

## 10. Laporan & Monitoring

### 10.1 Laporan inspeksi, kondisi, maintenance, kehilangan

Laporan wajib (R-1..R-9, `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §7.4.2):

| # | Laporan | Sumber | Kolom kunci |
|---|---|---|---|
| R-2 | Eksemplar per kondisi | `book_copies` | `condition`, jumlah, lokasi |
| R-4 | Hasil inspeksi per sesi | `copy_inspections` | sesi, inspected, found, not_found, damaged, skipped |
| R-5 | Eksemplar tidak ditemukan (kumulatif) | `copy_inspections` + `needs_investigation` | `copy_code`, sesi terakhir, `investigation_opened_at` |
| R-6 | Riwayat perawatan + biaya | `copy_maintenance` | `copy_code`, severity, status, `estimated_cost`, `actual_cost`, vendor |
| R-9 | Eksemplar hilang & nilai kerugian | `book_copies` + `replacement_price` | `copy_code`, `lost_reported_at`, nilai |

Query R-4 (verbatim):

```sql
SELECT
    s.code AS session_code,
    s.name AS session_name,
    s.status,
    COUNT(i.id)                                    AS inspected,
    SUM(i.result = 'found')                        AS found,
    SUM(i.result = 'not_found')                    AS not_found,
    SUM(i.result = 'damaged')                      AS damaged,
    SUM(i.result = 'skipped')                      AS skipped
FROM inspection_sessions s
LEFT JOIN copy_inspections i ON i.inspection_session_id = s.id
WHERE s.id = ?
GROUP BY s.id;
```

Query kondisi per lokasi (usulan desain — **[ASUMSI]**, belum final):

```sql
SELECT l.code AS location_code, c.condition, COUNT(*) AS total
FROM book_copies c
LEFT JOIN locations l ON l.id = c.location_id
WHERE c.circulation_status != 'retired'
GROUP BY l.code, c.condition
ORDER BY l.code, c.condition;
```

Query kehilangan (usulan desain — **[ASUMSI]**, belum final):

```sql
SELECT c.copy_code, c.lost_reported_at,
       COALESCE(c.replacement_price, b.replacement_price, 0) AS loss_value
FROM book_copies c
JOIN books b ON b.id = c.book_id
WHERE c.circulation_status = 'lost'
ORDER BY c.lost_reported_at DESC;
```

Ekspor: XLSX (`maatwebsite/excel` atau `xlsx` klien), PDF klien (`jspdf`), CSV (`fputcsv`). Lihat `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §7.4.5.

### 10.2 Metrik & ambang monitoring

| Metrik | Ambang | Aksi |
|---|---|---|
| `last_scheduler_run` | > 10 menit | Periksa cron |
| Cache mismatch (`books.stock`) | > 0 | `books:recalculate-stock` |
| Reservasi kedaluwarsa belum diproses | > 10 | Jalankan command |
| `stale_investigations` | > 0 dan > 30 hari | Verifikasi fisik |
| Deadlock | > 10/menit | Periksa urutan lock |
| Lock timeout | > 5/menit | Periksa transaksi panjang |
| Error 500 | > 1% request | Investigasi |
| `book_copy_events` tidak bertambah saat ada pinjaman | 0 | **Kritis** — observer/service rusak |
| Disk usage | > 80% | Bersihkan/expand |
| Backup terakhir | > 24 jam | Periksa job backup |

Health check:

```json
GET /api/health/copy
{
  "cache_mismatch_books": 0,
  "copies_without_events": 0,
  "duplicate_codes": 0,
  "expired_reservations": 2,
  "stale_investigations": 1,
  "status": "warning"
}
```

Query cache mismatch:

```sql
SELECT b.id
FROM books b
LEFT JOIN (
    SELECT book_id, SUM(circulation_status != 'retired') AS calc
    FROM book_copies GROUP BY book_id
) c ON c.book_id = b.id
WHERE b.stock <> COALESCE(c.calc, 0);
```

Akses: `GET /api/health` publik tanpa detail sensitif; `GET /api/health/copy` admin.

### 10.3 Runbook: banyak "tidak ditemukan"

```
1. JANGAN langsung menandai lost
2. Periksa: berapa banyak yang statusnya on_loan? (normal, tidak di rak)
3. Periksa: apakah cakupan lokasi benar?
4. Periksa: apakah staf salah scan lokasi?
5. Verifikasi fisik sebelum tindakan apa pun
```

Tambahan:

- Cek apakah sesi dibuat sebelum/ sesudah relokasi rak besar.
- Cek `copy_inspections.location_observed_id` — banyak "salah rak" berarti masalah rak, bukan kehilangan.
- Bila `not_found` > 10% koleksi: hentikan penutupan sesi, audit cakupan, dan ulangi scan rak per rak.
- Jangan pernah memakai `mark-lost` massal sebagai jalan pintas.

---

## 11. SOP Non-Teknis Minimum (langkah operasional untuk staf)

**S-03 — Pengembalian**

1. Scan buku → periksa status peminjaman.
2. Pilih "Kembali" atau "Hilang".
3. Bila "Kembali": isi form kondisi (sampul, halaman, kelengkapan, bau).
4. Bila turun ≥ 2 tingkat: ambil minimal 1 foto; bila eskalasi: 2 foto + kategori + estimasi.
5. Konfirmasi denda keterlambatan (otomatis) dan denda kerusakan (manual, kosongkan bila tidak ada bukti).
6. Konfirmasi → taruh buku di rak sesuai lokasi.

**S-04 — Stock opname**

1. Buka sesi → pastikan status `in_progress`.
2. Scan rak per rak, satu eksemplar per scan.
3. Ditemukan → catat kondisi + lokasi aktual.
4. Tidak ditemukan → tandai `not_found` **hanya** bila status `available`.
5. Eksemplar dipinjam/direservasi/dirawat → biarkan sistem mengelompokkan; jangan tandai hilang.
6. Selesaikan sesi → baca ringkasan; bila ada celah, sesi menjadi "Selesai dengan celah".
7. Tindak lanjuti: salah rak → pindahkan; rusak → buka maintenance; tidak ditemukan 2 sesi → investigasi.

**S-05 — Kerusakan**

1. Buka kasus maintenance → pilih eksemplar, sumber, tingkat, deskripsi, estimasi biaya.
2. Ambil foto sebelum.
3. Eksemplar otomatis `maintenance`; jangan dipinjamkan.
4. Kerjakan / kirim ke vendor.
5. Tutup kasus → isi tindakan, biaya aktual, foto sesudah.
6. Centang "kembalikan ke rak" hanya bila kondisi minimal `fair`.
7. Bila tidak dapat diperbaiki → admin memutuskan `retired` atau `lost`.

**S-06 — Kehilangan**

1. Verifikasi 2 sesi `not_found` berturut-turut.
2. Cek salah rak, meja, lemari, ruang baca.
3. Laporkan ke admin; **jangan** ubah status sendiri.
4. Admin menandai `lost` + alasan + tanggal.
5. Bila ditemukan kemudian → admin `mark-found`; denda yang sudah dibayar tidak otomatis dikembalikan.

Titik rawan kesalahan manusia:

1. Lupa menandai `label_status = applied` → buku tidak bisa dipinjam.
2. Menandai `lost` saat inspeksi karena tidak menemukan buku yang sedang dipinjam.
3. Mengisi denda kerusakan tanpa bukti.
4. Retire eksemplar yang sebenarnya hanya salah rak.

---

## 12. Test yang Harus Ada

Rujukan strategi lengkap: `07-TESTING-AND-QUALITY-ASSURANCE.md` §5. Tabel di bawah adalah cakupan minimum domain inspeksi/kondisi/audit.

| ID | Jenis | Skenario | Harapan |
|---|---|---|---|
| F-25 | Feature | `POST /staff/inspections` token petugas | 403 |
| F-26 | Feature | `POST /staff/inspections` token admin | 201 |
| F-27 | Feature | `POST .../scan` scan ganda | 1 baris (upsert) |
| F-28 | Feature | `POST .../scan` sesi belum dimulai | 409 `INSPECTION_NOT_IN_PROGRESS` |
| F-29 | Feature | `POST .../complete` ada yang belum discan | `completed_with_gaps` |
| F-30 | Feature | `POST .../complete` semua discan | `completed` |
| F-31 | Feature | `POST .../complete` eksemplar `on_loan` tidak ditemukan | status eksemplar **tidak** berubah |
| F-32 | Feature | `GET /staff/labels/batch` 10 eksemplar | 10 label, 1 halaman (domain label; rujuk) |
| F-33 | Feature | `POST /staff/labels/reprint` | `copy_code` sama (domain label; rujuk) |
| F-34 | Feature | `POST /staff/maintenance` buka kasus | eksemplar → `maintenance` |
| F-35 | Feature | `POST /staff/maintenance/{id}/close` selesai | eksemplar → `available` |
| F-36 | Feature | `POST /staff/maintenance/{id}/close` action retire oleh petugas | 403 |
| I-21 | Integration | Setiap transisi menghasilkan tepat 1 event | count benar |
| I-22 | Integration | Event tidak bisa di-update | tidak ada route; `$timestamps = false` |
| I-23 | Integration | Turun 2 tingkat tanpa foto | `PHOTOS_REQUIRED` |
| I-24 | Integration | Retire tanpa alasan | `REASON_REQUIRED` |
| I-30 | Integration | Audit log tercatat untuk retire | 1 baris |
| U-26 | Unit | sampul=baik, halaman=lengkap, lengkap, normal | `excellent` |
| U-27 | Unit | sampul=lecet, halaman=lengkap | `good` |
| U-28 | Unit | sampul=sobek | `poor` |
| U-29 | Unit | halaman=hilang | `poor` |
| U-30 | Unit | sampul=hilang | `damaged` |
| U-31 | Unit | hasil terburuk menang (2 item buruk) | yang terburuk |
| W-03 | Frontend | `ConditionForm` menghasilkan `condition` dari kombinasi | benar |
| W-04 | Frontend | `ConditionForm` memicu `escalate` saat `poor`/`damaged` | terpicu |
| UAT-05 | Manual | Kembalikan buku kondisi buruk | form eskalasi muncul, denda manual |
| UAT-06 | Manual | Stock opname 50 eksemplar | progres akurat, eksemplar dipinjam tidak dianggap hilang |

Catatan:

- F-25..F-31 = inspeksi; F-34..F-36 = maintenance. F-32/F-33 milik domain label, disertakan hanya karena disebut dalam rentang.
- I-23, I-24, I-30 = event & audit (lihat `07-TESTING-AND-QUALITY-ASSURANCE.md` §4.4).
- U-26..U-31 = perhitungan kondisi (lihat `07-TESTING-AND-QUALITY-ASSURANCE.md` §3.5).
- W-03/W-04 memerlukan Vitest; bila ADR-008 tetap Deferred, ganti dengan UAT manual (lihat `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md`).
- Test konkurensi (I-10..I-14) wajib MySQL; sqlite `:memory:` membuat `lockForUpdate()` no-op.

---

## 13. Yang Belum Diverifikasi / Butuh Keputusan

| # | Isu | Dampak | Status |
|---|---|---|---|
| 1 | **GAP-08** — retensi foto bukti kondisi | Storage, privasi, sengketa denda | **[PERLU KEPUTUSAN PEMILIK]** — usulan 1095 hari |
| 2 | **GAP-07** — format baku kode rak | `locations.code`, seed, label | **[PERLU KEPUTUSAN PEMILIK]** — usulan `A-01-03` |
| 3 | **Kontradiksi stok eksemplar `lost`** — `03-DATABASE-AND-MIGRATION-DESIGN.md` §5 (tidak berubah) vs `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §7.2.8 (berkurang) | Laporan stok & nilai kerugian | **[PERLU KEPUTUSAN PEMILIK]** — rekomendasi: definisi resmi menang |
| 4 | Frekuensi stock opname final (kuartalan vs tahunan) | Beban staf, cakupan | **[PERLU KEPUTUSAN PEMILIK]** |
| 5 | `scope_type = custom` belum punya tabel/representasi daftar eksemplar | Sesi inspeksi ad-hoc | **[GAP]** — tambah tabel pivot atau batasi ke `all/category/location` |
| 6 | Multi-cabang tidak dimodelkan eksplisit | Pindah cabang, laporan per cabang | **[ASUMSI]** — hierarki `locations` cukup untuk satu gedung |
| 7 | Apakah `skipped` dihitung sebagai "sudah diperiksa" dalam progres | Angka progres & `completed_with_gaps` | **[GAP]** — usulan: tidak dihitung `pending`, tetapi dilaporkan terpisah |
| 8 | Apakah `damaged` pada inspeksi otomatis membuka `copy_maintenance` | Alur kerja staf | **[ASUMSI]** — tidak otomatis; staff membuka kasus (mencegah spam kasus) |
| 9 | Batas retensi `audit_logs` 2 tahun vs kebutuhan audit jangka panjang | Kepatuhan | **[PERLU KEPUTUSAN PEMILIK]** |
| 10 | Apakah biaya maintenance perlu masuk laporan keuangan/aset | Akuntansi | **[GAP]** — di luar cakupan fase ini |
| 11 | Timezone `UTC` vs WIB untuk `scheduled_date`/`inspected_at` | Sesi "hari ini" bisa tampil kemarin | **[GAP]** — lihat `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §11.1 |
| 12 | Bila tabel `copy_investigations` dinaikkan (PIC/tenggat/SLA) | ADR-007 harus diamandemen | **[PERLU KEPUTUSAN PEMILIK]** — pemicu ada di ADR-007 |
| 13 | Apakah foto wajib untuk `result = damaged` pada inspeksi | Kualitas bukti | **[GAP]** — saat ini opsional |
| 14 | Apakah `not_found` pada sesi `custom` tetap memicu investigasi 2 sesi | Konsistensi aturan | **[GAP]** — usulan: ya, bila sesi `completed`/`completed_with_gaps` |
| 15 | Verifikasi nama index/constraint aktual sebelum migration | Implementasi | **[GAP]** — semua nama di dokumen adalah usulan |

---

## Sumber yang Diserap

| File asli | Bagian yang diserap |
|---|---|
| `04-REAL-WORLD-WORKFLOWS.md` | §4 (pengembalian 4.1–4.4: pemeriksaan standar, eskalasi, alur, kerusakan lama vs baru), §6 (inspeksi rutin / stock opname), §7 (maintenance), §8 (kehilangan 8.1–8.2), §9 E-06, E-08, E-09, E-19, E-20, E-26 (verbatim), §10 matriks otomatis vs manual |
| `05-BOOK-COPY-LIFECYCLE.md` | §3 state machine kondisi (mermaid verbatim) + CD-01..CD-06 + perbandingan `condition_out`/`condition_in`, §6 timeline eksemplar, §7 tabel `event_type` lengkap + kolom wajib, §9 titik konsistensi (skenario 5, 10, 12) |
| `06-DATABASE-ARCHITECTURE.md` | §3.4 `inspection_sessions` (DDL verbatim), §3.5 `copy_inspections` (DDL verbatim), §3.6 `copy_maintenance` (DDL verbatim), §3.7 `audit_logs` (DDL verbatim), §3.3 `book_copy_events` (DDL verbatim), §3.1 `locations` (DDL verbatim), §3.2 catatan `needs_investigation`, §5 definisi `books.stock`, §6 konvensi, §7 ukuran & index, §8 integritas non-DB |
| `07-DATABASE-ERD.md` | §4.3–4.6 kamus data `inspection_sessions`/`copy_inspections`/`copy_maintenance`/`audit_logs`, §7.3 query eksemplar belum discan (SQL verbatim), §7.4 deteksi hilang 2 sesi (SQL verbatim) |
| `10-API-SPECIFICATION.md` | §3.4 condition, §3.5 location, §3.7 mark-lost, §3.12 inspeksi (payload, validasi, progres, complete), §3.13 maintenance, §6 matriks error (`INVALID_INSPECTION_RESULT`, `INSPECTION_NOT_IN_PROGRESS`, `INSPECTION_ALREADY_COMPLETED`, `MAINTENANCE_INVALID_STATE`, `PHOTOS_REQUIRED`, `REASON_REQUIRED`, `ADMIN_ONLY`) |
| `12-WEB-DASHBOARD-SPECIFICATION.md` | §4.4 aksi per baris, §7 `InspectionsView.vue`, §8 `InspectionRunView.vue` (I-1..I-5, ringkasan penutupan), §9 `MaintenanceView.vue`, §11 `LocationsView.vue` |
| `13-UI-COMPONENT-SPECIFICATION.md` | §2 `CopyStatusBadge.vue`, §3 `CopyConditionBadge.vue`, §6 `ConditionForm.vue` (tata letak, matriks penilaian, prop/emit, eskalasi, `condition_out` NULL) |
| `15-INTEGRATION-SPECIFICATION.md` | §2.5–2.6 alur denda & matriks `outcome`, §2.8 denda & eksemplar `lost` di rak, §4.2 laporan R-2/R-4/R-5/R-6/R-9, §4.4 query R-4 (SQL verbatim), §5 media/foto (aturan M-1..M-6, penamaan file), §6 setting, §8 scheduler |
| `16-SECURITY-AND-ACCESS-CONTROL.md` | §3.2 matriks operasi eksemplar, §4.2 `InspectionPolicy`/`MaintenancePolicy`/`BookCopyPolicy`, §8 audit trail (8.1–8.3), §9 perlindungan data pribadi, §11 RR-04 |
| `18-ERROR-HANDLING-AND-OBSERVABILITY.md` | §3 hirarki `InspectionException`/`MaintenanceException`, §6 logging + data yang dilarang, §7 audit log aplikatif, §8 health check konsistensi (JSON + query), §9 alert |
| `19-TESTING-STRATEGY.md` | §3.5 U-26..U-31, §4.4 I-21..I-24 + I-30, §5.3 F-25..F-31, §5.4 F-34..F-36, §7 W-03/W-04, §9 UAT-05/UAT-06, §10 Definition of Done |
| `20-OPERATIONAL-CONCERNS.md` | §1 timezone, §2 penjadwalan command, §4.2 retensi foto, §7.4 runbook "inspeksi banyak tidak ditemukan", §8 monitoring, §9.1 SOP S-01..S-06, §10 titik rawan manusia |
| `22-DESIGN-REVIEW.md` | HI-5 (`copy_inspections.photos` + `updated_at`), HI-9 (`pending_label` + kondisi buruk → T-02b/CD-06), HI-10 (`not_found` pada eksemplar dipinjam), HI-2 (policy complete = staff), ME-6 (`location_changed`), ME-9 (`outcome` di `ConditionForm`) |
| `21-ARCHITECTURE-DECISION-RECORDS.md` | ADR-002 (tiga dimensi ortogonal; `lost` bukan kondisi), ADR-007 (`needs_investigation` + `investigation_opened_at`), ADR-011 (`outcome = lost`, `condition_in = NULL`) — dirujuk, tidak ditulis ulang |
