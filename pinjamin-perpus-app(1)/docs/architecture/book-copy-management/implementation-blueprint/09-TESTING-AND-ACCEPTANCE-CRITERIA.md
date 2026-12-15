# 09 — Testing and Acceptance Criteria
## Book Copy Management — PinjamIn Perpus

> Konvensi mengikuti repo: PHPUnit `public function test_*`, direktori `backend-laravel/tests/{Feature,Unit}`.
> Tidak memakai prefix `U-`/`F-` dari dokumen lama (ADR-016). ID requirement dicantumkan di docblock agar traceable.

---

## 1. Strategi

| Lapis | Alat | Cakupan | Prioritas |
|---|---|---|---|
| Unit (backend) | PHPUnit | enum, generator kode, guard transisi, resolver QR | P0 |
| Feature (backend) | PHPUnit + SQLite | endpoint, validasi, otorisasi, transaksi | P0 |
| Concurrency | PHPUnit + 2 koneksi (MySQL) | checkout paralel, double return | P0 |
| Database | PHPUnit assert schema | kolom, index, FK, unique | P1 |
| Mobile | JUnit + Compose UI test | mapping DTO, state, tampilan ketersediaan | P1 |
| Staff Web | Manual + UAT (tooling ditunda, ADR-008) | scanner, tabel, form, print | P1 |
| E2E | Manual terstruktur (checklist) | 12 skenario | P1 |
| Non-fungsional | Manual/Laravel telescope | performa, rate limit | P2 |

**Aturan TST-01.** Setiap aturan di `02` (R-*, CD-*, LB-*, BL-*, TX-*) harus punya minimal satu test.
**Aturan TST-02.** Test konkurensi hanya berjalan di MySQL (`markTestSkipped` pada SQLite).
**Aturan TST-03.** Test tidak boleh bergantung pada data seeder produksi; gunakan factory.

---

## 2. Setup Test

```php
// tests/TestCase.php pattern sudah ada
protected function setUp(): void {
    parent::setUp();
    $this->seed(RolePermissionSeeder::class);
    $this->seed(LocationSeeder::class);
}

// helper baru: tests/Support/CopyTestHelpers.php
protected function makeStaff(array $permissions = ['copies.view']): User
protected function makeMember(array $overrides = []): Member
protected function makeBook(array $overrides = []): Book
protected function makeCopy(Book $book, array $overrides = []): BookCopy
protected function makeBorrowing(Member $m, BookCopy $c, string $status = 'active'): Borrowing
```

**Factory wajib:** `BookCopyFactory`, `LocationFactory`, `InspectionSessionFactory`, `CopyMaintenanceFactory`.

---

## 3. Backend — Unit Test

| File | Test | Requirement |
|---|---|---|
| `tests/Unit/CopyCodeGeneratorTest.php` | `test_generates_first_code_for_book` | R-ID01 |
| | `test_increments_sequence_within_book` | R-ID01 |
| | `test_codes_are_unique_across_books` | R-ID01 |
| | `test_rejects_when_sequence_exhausted` | R-ID04/R-ID05 |
| | `test_code_is_immutable_after_generation` | R-ID03 |
| `tests/Unit/CopyStatusTransitionTest.php` | `test_each_allowed_transition_succeeds` (T-01..T-17) | R-ST01 |
| | `test_disallowed_transition_is_rejected` | R-ST02 |
| | `test_retired_is_terminal` | R-ST04 |
| | `test_pending_label_requires_applied_label_to_become_available` | LB-01 |
| `tests/Unit/CopyConditionRulesTest.php` | `test_poor_and_damaged_not_loanable` | CD-06 |
| | `test_condition_downgrade_requires_reason` | CD-01 |
| | `test_condition_upgrade_requires_permission` | CD-03 |
| `tests/Unit/CopyQrResolverTest.php` | `test_resolves_new_copy_code` | QR-D01 |
| | `test_resolves_legacy_book_json` | QR-D05 |
| | `test_resolves_isbn_and_book_id` | QR-D05 |
| | `test_normalizes_lowercase_and_spaces` | QR-D03 |
| | `test_unknown_code_returns_null` | QR-D06 |
| `tests/Unit/BookStockCacheTest.php` | `test_stock_equals_non_retired_copies` | ADR-004 |
| | `test_available_stock_counts_available_only` | ADR-004 |
| | `test_lost_copy_reduces_stock` | LF-02 |
| | `test_retired_copy_reduces_stock` | RT-01 |
| `tests/Unit/ReturnOutcomeTest.php` | `test_outcome_maps_to_status` | BL-07 |

---

## 4. Backend — Feature Test (API)

### 4.1 Eksemplar

| Test | Endpoint | Ekspektasi |
|---|---|---|
| `test_registers_single_copy_with_generated_code` | `POST /copies` | 201, `copy_code`, `pending_label` |
| `test_registers_bulk_copies_in_one_transaction` | `POST /copies/bulk` | 201, N kode berurutan |
| `test_bulk_registration_rolls_back_on_conflict` | `POST /copies/bulk` | 409/422, 0 baris baru |
| `test_registration_requires_create_permission` | `POST /copies` | 403 |
| `test_rejects_registration_for_retired_book` | `POST /copies` | 422 |
| `test_rejects_more_than_max_quantity` | `POST /copies/bulk` | 422 |
| `test_lists_copies_with_filters` | `GET /copies` | filter status/kondisi/lokasi |
| `test_list_is_paginated` | `GET /copies?per_page=5` | 5 item + pagination |
| `test_search_by_copy_code_is_case_insensitive` | `GET /copies?search=pip-ex` | ketemu |
| `test_detail_includes_book_and_location` | `GET /copies/{id}` | relasi lengkap |
| `test_updates_whitelisted_fields_only` | `PUT /copies/{id}` | 200 |
| `test_rejects_immutable_field_update` | `PUT /copies/{id}` | 422 `IMMUTABLE_FIELD` |
| `test_lookup_resolves_code` | `POST /copies/lookup` | 200 |
| `test_lookup_returns_404_for_unknown_code` | `POST /copies/lookup` | 404 |
| `test_lookup_is_rate_limited` | 31 request | 429 |
| `test_history_returns_events_desc` | `GET /copies/{id}/history` | urut terbaru |
| `test_qr_returns_payload_equal_to_copy_code` | `GET /copies/{id}/qr` | payload = kode |
| `test_statistics_returns_counts_by_status` | `GET /copies/statistics` | angka benar |

### 4.2 Transisi & retirement

| Test | Ekspektasi |
|---|---|
| `test_verify_label_moves_pending_to_available` | 200, status `available` |
| `test_verify_label_without_applied_label_is_rejected` | 422/409 |
| `test_send_to_maintenance_requires_reason` | 422 |
| `test_report_lost_updates_cache` | `books.stock` turun |
| `test_resolve_found_restores_available` | status `available` |
| `test_retire_requires_admin_permission` | 403 untuk `book_manager` |
| `test_retire_requires_reason_and_confirmation` | 422 |
| `test_retire_blocks_future_checkout` | 422 `COPY_NOT_LOANABLE` |
| `test_override_is_admin_only_and_audited` | 403 / 200 + audit |

### 4.3 Sirkulasi

| Test | Ekspektasi |
|---|---|
| `test_checkout_assigns_available_copy_automatically` | `copy_code` dikembalikan |
| `test_checkout_with_explicit_copy_code` | memakai kode itu |
| `test_checkout_multiple_items_creates_one_batch` | 1 `loan_batch_id`, N baris |
| `test_checkout_rejects_copy_from_other_book` | 422 |
| `test_checkout_rejects_already_loaned_copy` | 409 `COPY_ALREADY_ON_LOAN` |
| `test_checkout_rejects_poor_condition_copy` | 422 `COPY_NOT_LOANABLE` |
| `test_checkout_rejects_member_over_limit` | 422 |
| `test_checkout_rejects_member_with_fines` | 422 |
| `test_checkout_is_idempotent_with_same_key` | 200, tidak menambah baris |
| `test_checkout_with_different_payload_same_key_conflicts` | 409 |
| `test_checkin_good_returns_copy_to_available` | `available` |
| `test_checkin_damaged_moves_copy_to_maintenance` | `maintenance` + kasus |
| `test_checkin_lost_marks_copy_lost_and_charges_fine` | `lost` + fine |
| `test_checkin_requires_outcome` | 422 |
| `test_second_checkin_is_rejected` | 409 `DOUBLE_RETURN` |
| `test_checkin_legacy_borrowing_without_copy_succeeds` | 200, copy tidak berubah |
| `test_scan_return_uses_copy_code_not_first_active_loan` | transaksi benar |
| `test_scan_return_with_ambiguous_title_returns_409` | `AMBIGUOUS_SCAN` |
| `test_extension_does_not_change_copy_status` | tetap `on_loan` |

### 4.4 Inspeksi

| Test | Ekspektasi |
|---|---|
| `test_only_admin_can_create_session` | 403 / 201 |
| `test_runner_can_start_and_scan` | 200 |
| `test_scan_outside_scope_is_rejected` | 422 |
| `test_duplicate_scan_updates_existing_row` | 1 baris, `duplicate=true` |
| `test_completing_session_counts_results` | ringkasan benar |
| `test_on_loan_copies_are_excluded_from_missing` | tidak dihitung |
| `test_two_consecutive_not_found_sets_investigation_flag` | flag true |
| `test_inspection_does_not_change_circulation_status` | tetap |

### 4.5 Pemeliharaan

| Test | Ekspektasi |
|---|---|
| `test_create_case_sets_copy_to_maintenance` | status berubah |
| `test_second_open_case_is_rejected` | 409 |
| `test_complete_layak_returns_to_available` | `available` + kondisi baru |
| `test_complete_unrepairable_retires_copy` | `retired` |
| `test_costs_are_recorded` | biaya tersimpan |
| `test_requires_manage_permission` | 403 |

### 4.6 Mobile

| Test | Ekspektasi |
|---|---|
| `test_book_detail_returns_copies_availability` | field ada + angka benar |
| `test_book_detail_does_not_leak_copy_codes_of_other_units` | tidak ada `copy_code` daftar |
| `test_mobile_find_by_qr_returns_public_copy_info` | tanpa data internal |
| `test_member_borrowing_history_includes_own_copy_code` | hanya milik sendiri |
| `test_member_cannot_resolve_other_member_active_borrowing` | `active_borrowing=null` |
| `test_legacy_book_qr_still_resolves` | 200 |

### 4.8 Permintaan anggota (mobile)

| Test | Ekspektasi |
|---|---|
| `test_eligibility_returns_public_fields_only` | tidak ada enum kondisi, tidak ada data anggota lain |
| `test_eligibility_marks_on_loan_copy_not_loanable` | `loanable=false`, `reason_code=ON_LOAN` |
| `test_member_requests_borrow_records_preferred_copy` | `pending` + `requested_copy_code`; eksemplar **tidak** berubah status |
| `test_member_request_does_not_activate_borrowing` | status tetap `pending` sampai staff konfirmasi |
| `test_member_request_does_not_lock_stock` | eksemplar tetap `available`; anggota lain dapat checkout |
| `test_member_cannot_exceed_three_active_requests` | 422 `REQUEST_LIMIT_REACHED` |
| `test_member_cannot_request_same_title_twice` | 409 `ALREADY_REQUESTED_TITLE` |
| `test_member_with_fines_cannot_request` | 422 |
| `test_member_can_cancel_pending_request` | `cancelled`; eksemplar tidak berubah |
| `test_stale_request_cancelled_after_seven_days` | job → `cancelled`, stok tidak berubah |
| `test_staff_assigns_different_copy_if_preferred_unavailable` | `book_copy_id` berbeda dari preferensi, tetap sukses |
| `test_staff_cannot_confirm_into_unavailable_copy` | 409 `COPY_NOT_AVAILABLE` |
| `test_member_requests_return_for_own_borrowing` | `waiting_return`, copy tetap `on_loan` |
| `test_member_cannot_request_return_for_other_member` | 403 |
| `test_member_requests_extension_on_own_borrowing` | `extension_requests` pending |
| `test_legacy_title_qr_offers_detail_not_request` | tipe `book` → tanpa `can_request_borrow` |

### 4.9 Bukti foto & retire

| Test | Ekspektasi |
|---|---|
| `test_damaged_return_requires_photo` | 422 `EVIDENCE_PHOTO_REQUIRED` |
| `test_damaged_return_with_photo_succeeds` | 200 + `maintenance` |
| `test_good_return_does_not_require_photo` | 200 |
| `test_report_lost_requires_declaration` | 422 `LOST_DECLARATION_REQUIRED` |
| `test_report_lost_accepts_no_photo` | 200 |
| `test_book_manager_can_retire_with_reason_and_notifies_admin` | 200 + notifikasi |
| `test_retire_requires_30_character_reason` | 422 |
| `test_retire_requires_code_confirmation` | 422 |
| `test_kasir_cannot_retire` | 403 |

### 4.7 Otorisasi (matriks)

| Test | Cakupan |
|---|---|
| `test_kasir_cannot_retire_copy` | 403 |
| `test_member_manager_can_view_but_not_modify_copy` | 200/403 |
| `test_moderator_cannot_access_copies` | 403 |
| `test_admin_can_access_all_copy_endpoints` | 200 |
| `test_inactive_staff_account_is_blocked` | 403 |
| `test_must_change_password_blocks_copy_endpoints` | 403 |

---

## 5. Concurrency Test (MySQL)

| Test | Skenario | Harapan |
|---|---|---|
| `test_two_concurrent_checkouts_of_same_copy` | 2 proses, 1 copy | 1 sukses, 1 `COPY_ALREADY_ON_LOAN` |
| `test_two_concurrent_checkouts_of_different_copies` | 2 copy, judul sama | keduanya sukses |
| `test_concurrent_registration_produces_unique_sequences` | 2 request bulk paralel | kode unik, tidak ada duplikat |
| `test_concurrent_checkin_same_borrowing` | 2 request | 1 sukses, 1 `DOUBLE_RETURN` |
| `test_concurrent_request_and_staff_checkout` | request vs checkout | keduanya tetap valid; tidak ada stok terkunci |

Implementasi: `DB::connection('mysql_test')`, `pcntl_fork` atau `Process` paralel; alternatif: dua koneksi dengan `DB::beginTransaction` manual.

---

## 6. Database Test

| Test | Ekspektasi |
|---|---|
| `test_book_copies_has_unique_copy_code` | duplikat ditolak |
| `test_book_copies_has_unique_book_seq` | duplikat ditolak |
| `test_borrowings_active_copy_id_unique` | dua baris aktif sama → error |
| `test_active_copy_id_null_after_return` | slot bebas |
| `test_fine_cases_has_book_copy_id_column` | ada |
| `test_foreign_keys_restrict_delete` | delete copy dengan borrowing gagal |
| `test_indexes_exist` | `SHOW INDEX` sesuai §03 §7 |

---

## 7. Staff Web — Test Manual (Tooling ditunda)

**Aturan WEB-T01.** Karena ADR-008 menunda Vitest, setiap rilis web wajib melewati checklist berikut di staging.

| Halaman | Checklist |
|---|---|
| Daftar | filter 3 kombinasi, reset, sort, paginasi, empty, error, mobile card |
| Detail | semua badge benar, QR tampil, aksi sesuai role, timeline urut |
| Registrasi | sukses 1 & 5 unit, judul dari query, error 409, hasil kode |
| Scan | 5 mode, kamera izin ditolak, input manual, scan ganda, kode tak dikenal, kartu pinjam |
| Pemeriksaan | buat sesi, scan, dup scan, selesai, ringkasan |
| Pemeliharaan | buat kasus, ubah status, selesai layak/tidak |
| Label | pilih, preview 80×50, print (chrome), tandai tercetak, reprint |
| Rekonsiliasi | drift tampil, koreksi butuh alasan |
| Buku | tombol Eksemplar, baris ringkas di modal, QR judul lama |
| Transaksi | kolom eksemplar, form kondisi, scan dari transaksi |
| Regresi | 14 halaman lain tidak berubah (visual + fungsi) |

**Print test nyata:** cetak 1 lembar A4, ukur dengan penggaris: label harus tepat 80×50 mm, QR 24 mm, margin 23/15 mm.

---

## 8. Android — Test

| Jenis | Test | Harapan |
|---|---|---|
| Unit | `BookResponseMapperTest` | field baru terpetakan; tanpa field → fallback |
| Unit | `BookAvailabilityTest` | `availableCopies` fallback ke `availableStock` |
| Unit | `BookDetailViewModelTest` | `canBorrow` matrix |
| Unit | `QrScannerViewModelTest` | mode `LOGIN` → fallback `CHECK_BOOK` |
| Unit | `BorrowingMapperTest` | `copyCode` nullable |
| UI | `BookDetailAvailabilityTest` | teks "Tersedia 2 dari 5" tampil |
| UI | `BookDetailOutOfStockTest` | tombol disabled + label |
| UI | `HistoryCopyCodeTest` | kode tampil; transaksi lama tanpa kode tidak crash |
| UI | `ScannerModeTest` | hanya 4 mode yang dapat dipilih |
| Negatif | `LegacyResponseTest` | respons tanpa `copies_availability` tidak crash |
| Regresi | Beranda, Katalog, Profil | tidak berubah (screenshot compare manual) |

---

## 9. End-to-End (Manual Terstruktur)

| ID | Skenario | Langkah | Kriteria lulus |
|---|---|---|---|
| E2E-01 | Registrasi → label → pinjam | registrasi 2 unit → cetak → verifikasi → checkout | 2 unit `on_loan`, label `applied` |
| E2E-02 | Checkout multi-item | 3 judul berbeda | 1 batch, 3 baris, 3 unit `on_loan` |
| E2E-03 | Check-in baik | kembali 1 unit | `available`, stok kembali, tanpa denda |
| E2E-04 | Check-in rusak | kembali 1 unit rusak | `maintenance`, kasus terbuka |
| E2E-05 | Check-in hilang | kembali 1 unit hilang | `lost`, denda kehilangan |
| E2E-06 | Perpanjangan | anggota ajukan → kasir setujui | `due_date` berubah, unit tetap |
| E2E-07 | Inspeksi | sesi 20 unit, 2 tidak ditemukan | `completed_with_gaps`, 2 item |
| E2E-08 | Pemeliharaan | kasus → selesai layak | unit kembali `available` |
| E2E-09 | Hilang → ditemukan | lapor → temukan | `available`, riwayat utuh |
| E2E-10 | Retire | admin retire unit | unit hilang dari pinjam, stok turun |
| E2E-11 | Rekonsiliasi | ubah stok manual → rekonsiliasi | drift 0 |
| E2E-12 | Android | detail buku + riwayat | angka & kode benar |

---

## 10. Skenario Negatif & Edge Case

| ID | Kasus | Harapan |
|---|---|---|
| N-01 | Scan kode eksemplar milik judul berbeda saat checkout | 422 dengan judul sebenarnya |
| N-02 | Scan 2× cepat pada scanner | 1 item di keranjang |
| N-03 | Checkout 2× (double click) | 1 batch |
| N-04 | Kembalikan buku yang belum pernah dipinjam | 409 |
| N-05 | Retire unit yang sedang dipinjam | 409 |
| N-06 | Hapus judul yang punya salinan | 409 (FK restrict) |
| N-07 | Registrasi ke-10000 | 409 `COPY_SEQ_EXHAUSTED` |
| N-08 | Inspeksi unit `retired` | 422 |
| N-09 | Selesaikan sesi 2× | 409 |
| N-10 | Unit hilang lalu dipinjam | 422 |
| N-11 | Kondisi `damaged` dipilih untuk checkout | 422 |
| N-12 | Anggota dengan denda | 422 |
| N-13 | Rate limit scan | 429 |
| N-14 | Upload foto 3 MB | 422 |
| N-15 | Upload `shell.php` sebagai jpg | 422 |
| N-16 | Anggota mengakses endpoint staff | 403 |
| N-17 | Anggota melihat riwayat anggota lain | 403/404 |
| N-18 | Mode scanner tidak valid di URL | fallback `CHECK_BOOK` |
| N-19 | Kamera ditolak | input manual tetap bisa |
| N-20 | Label reprint 3× | payload identik |
| N-21 | Dua kasir checkout judul sama | keduanya sukses (copy berbeda) |
| N-22 | Transaksi lama tanpa `copy_code` | tampil "—", bisa dikembalikan |
| N-23 | Koreksi stok tanpa alasan | 422 |
| N-24 | Override status oleh non-admin | 403 |
| N-25 | Scan QR judul lama pada mode return dengan 2 pinjaman | 409 pilihan |
| N-26 | Sesi inspeksi tanpa scope | default `all` |
| N-27 | Pemeliharaan selesai tanpa kondisi | 422 |
| N-28 | Permintaan `pending` > 7 hari | dibatalkan otomatis, stok tetap |
| N-29 | Buku tanpa salinan | katalog tersedia 0, tidak error |
| N-30 | Salinan `pending_label` dipinjam | 422 |
| N-31 | Anggota mengajukan pinjam untuk `member_id` lain | 403/422 (diabaikan) |
| N-32 | Anggota mengajukan 4 permintaan aktif | 422 |
| N-33 | Anggota mengajukan judul sama dua kali | 409 |
| N-34 | Konfirmasi permintaan setelah 24 jam | 409 |
| N-35 | Anggota mengembalikan eksemplar orang lain | 403 |
| N-36 | Kerusakan tanpa foto staff | 422 |
| N-37 | Laporan hilang tanpa berita acara | 422 |
| N-38 | Retire oleh kasir | 403 |
| N-39 | Retire alasan < 30 karakter | 422 |
| N-40 | Retire tanpa konfirmasi kode | 422 |

---

## 11. Acceptance Criteria per Workflow

| Workflow | Acceptance (dapat diverifikasi) |
|---|---|
| WF-01 Registrasi | N unit dibuat; kode unik berurutan; status `pending_label`; `books.stock` naik; event `registered` ada |
| WF-02 Identitas & QR | QR payload = `copy_code`; dua render identik; scan menghasilkan kode yang sama |
| WF-03 Label | 8 label/A4 tepat 80×50; status berubah ke `printed`; antrean menyusut |
| WF-04 Verifikasi | unit `pending_label` menjadi `available` hanya setelah `applied` |
| WF-05 Checkout | batch 1 `loan_batch_id`, semua item atau tidak sama sekali; unit `on_loan` |
| WF-06 Check-in | tidak ada jalur yang menghasilkan `available` tanpa `returned_good`; denda tercatat |
| WF-07 Inspeksi kondisi | kondisi + alasan tersimpan; event tercatat; status tidak otomatis berubah |
| WF-08 Perpanjangan | `due_date` berubah; `copy_code` & status unit sama |
| WF-09 Stock opname | ringkasan benar; `not_found` 2× menandai investigasi; status tidak berubah |
| WF-10 Pemeliharaan | unit tidak bisa dipinjam selama kasus terbuka; selesai layak → `available` |
| WF-11 Lost | stok turun; riwayat utuh; unit tidak tampil tersedia |
| WF-12 Found | unit kembali `available`/`maintenance`; event `found` |
| WF-13 Retire | admin-only; alasan wajib; unit terminal; kode tidak dipakai ulang |
| WF-14 Reprint | payload identik; alasan tercatat |
| WF-15 Rekonsiliasi | drift 0 setelah koreksi; audit tertulis; tidak menghapus unit |
| WF-05b Permintaan pinjam anggota | `pending` dengan preferensi eksemplar; tidak ada stok terkunci; staff memilih eksemplar |
| WF-06b Permintaan kembali | status `waiting_return`; eksemplar tetap `on_loan` sampai check-in |
| WF-08b Permintaan perpanjangan | `extension_requests` pending; `due_date` berubah hanya setelah disetujui |
| D-07 Bukti foto | kerusakan tanpa foto staff ditolak; kehilangan tanpa foto diterima |
| D-03 Retire | `book_manager` dapat retire dengan alasan ≥30; admin menerima notifikasi |

---

## 12. Traceability (contoh)

| Requirement | Test |
|---|---|
| R-ID01 | `CopyCodeGeneratorTest`, `test_concurrent_registration_produces_unique_sequences` |
| R-ST02 | `CopyStatusTransitionTest::test_disallowed_transition_is_rejected` |
| CD-06 | `CopyConditionRulesTest::test_poor_and_damaged_not_loanable`, `test_checkout_rejects_poor_condition_copy` |
| LB-01 | `test_pending_label_requires_applied_label_to_become_available` |
| BL-03 | `test_checkout_rejects_already_loaned_copy`, `test_two_concurrent_checkouts_of_same_copy` |
| BL-07..10 | `CheckinTest` lengkap |
| QR-D01/05 | `CopyQrResolverTest` |
| LF-02 | `test_report_lost_updates_cache` |
| RT-01 | `test_retire_blocks_future_checkout` |
| ADR-004 | `BookStockCacheTest` |
| ADR-012 | `test_borrowings_active_copy_id_unique` |

---

## 13. CI & Perintah

```bash
# backend
cd backend-laravel
php artisan test                     # semua test
php artisan test --filter=CopyTest   # subset
php artisan test --testsuite=Feature

# mobile
cd mobileandroid
./gradlew test
./gradlew connectedAndroidTest       # UI (emulator)

# web
cd web-staff-vite
npm run typecheck                    # tidak boleh error
npm run build                        # tidak boleh gagal
```

**Aturan CI-01.** PR tidak boleh merge bila `php artisan test` gagal atau `npm run build` gagal.
**Aturan CI-02.** Test konkurensi dijalankan nightly di environment MySQL.

---

## 14. Definition of Done Pengujian

- [ ] Semua unit test aturan domain lulus
- [ ] Semua feature test endpoint + otorisasi lulus
- [ ] Test konkurensi lulus minimal 3× berturut-turut
- [ ] Matriks role teruji penuh
- [ ] Checklist web manual ditandatangani QA
- [ ] Test Android lulus di minimal 2 perangkat
- [ ] 12 E2E lulus
- [ ] 40 skenario negatif lulus
- [ ] 20 acceptance criteria terbukti
- [ ] Permintaan anggota (pinjam/kembali/perpanjang) teruji end-to-end
- [ ] Tidak ada reservasi; permintaan tidak mengunci stok; job pembersihan 7 hari teruji
- [ ] Aturan foto (wajib kerusakan, tidak untuk hilang) teruji
- [ ] Retire oleh `book_manager` + notifikasi teruji
- [ ] Regresi 14 halaman web lain tidak berubah
- [ ] Regresi Beranda/Katalog/Profil Android tidak berubah
