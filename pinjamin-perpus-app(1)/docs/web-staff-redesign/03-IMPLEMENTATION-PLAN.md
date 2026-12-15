# IMPLEMENTATION PLAN — WEB STAFF (PASCA BOOK COPIES)

Rencana eksekusi untuk rancangan di [02-REDESIGN-WEB-STAFF.md](./02-REDESIGN-WEB-STAFF.md).
Frontend-only, kecuali dua item opsional di §7.

| Field | Nilai |
|---|---|
| Estimasi | 9–12 hari (1 frontend) |
| Migrasi database | **tidak ada** |
| Slug permission baru | **tidak ada** (tetap 80) |
| Endpoint baru | **tidak ada** (kecuali item opsional §7) |
| Gate masuk | §1 |

---

## 1. Prasyarat (W0) — wajib sebelum menyentuh UI

| # | Langkah | Alasan | Verifikasi |
|---|---|---|---|
| W0-1 | Commit seluruh pekerjaan book copies (109 M + 139 ??) ke branch ini | mencegah tercampur dengan pekerjaan UI | `git status` bersih selain dokumentasi |
| W0-2 | Buat tag `checkpoint-post-copies-pre-web-redesign` | titik pulih sebelum redesign | `git tag -l` |
| W0-3 | `npm run build` + `npm run lint` di `web-staff-vite` hijau | baseline | build sukses |
| W0-4 | Catat baseline jumlah test backend hijau | deteksi regresi tak sengaja | `php artisan test` |
| W0-5 | Putuskan 3 dokumen terhapus (`docs/rbac/*`, `docs/laporan-analisis-web-staff.md`) | kebersihan riwayat | keputusan tercatat |
| W0-6 | Salin `.env.example` → cek flag `COPIES_*` terdokumentasi | operasional | nilai default jelas |

Jika W0-1 belum dilakukan, **jangan** memulai W1 (risiko konflik besar).

---

## 2. W1 — Navigasi & kerangka (2 hari)

### W1-01 Sidebar bergrup 4 kategori

| Field | Isi |
|---|---|
| File | `src/components/layout/TheSidebar.vue`, `src/types/navigation.ts` (baru) |
| Perubahan | struktur menu menjadi grup: Layanan / Koleksi / Wawasan / Sistem; item dengan `permission` tetap difilter; dukung `children` (Eksemplar) |
| Acceptance | ≤ 11 item teratas; grup dapat dilipat; item tanpa izin tidak tampil; lebar sidebar tidak berubah |
| Risiko | menu lama hilang → sediakan seluruh path lama |
| Rollback | revert file |

### W1-02 Route baru + redirect

| Field | Isi |
|---|---|
| File | `src/router/index.ts` |
| Perubahan | tambah `/circulation` (`meta.anyPermission: ['borrowings.view','confirmations.view']`), `/copies/readiness` (`copies.view`); `/transactions` & `/confirmations` → `beforeEnter` redirect |
| Catatan | guard perlu dukungan `anyPermission` (tambahan kecil di `router.beforeEach`) |
| Acceptance | akses langsung `/transactions` mendarat di `/circulation`; user tanpa izin sirkulasi mendapat `Forbidden` |
| Test | `src/router` unit test (jika ada) atau manual checklist |

### W1-03 Komponen `CopySubNav.vue`

| Field | Isi |
|---|---|
| File | `src/components/copies/CopySubNav.vue` (baru), dipakai 9 halaman eksemplar |
| Perubahan | baris tab: Daftar, Registrasi, Scan, Label, Opname, Pemeliharaan, Rekonsiliasi, Aktivitas, Kesiapan; tab mengikuti permission |
| Acceptance | tab aktif sesuai route; tab tanpa izin tidak tampil; tidak ada tab yang memicu 403 |

**Gate W1**: navigasi & redirect selesai, build hijau.

---

## 3. W2 — Sirkulasi: kerangka + peminjaman eksemplar (3 hari)

### W2-01 `CirculationView.vue` + mode selector

| Field | Isi |
|---|---|
| File | `src/views/CirculationView.vue` (baru), `src/components/circulation/CirculationModeTabs.vue` |
| Perubahan | 5 mode (Peminjaman, Pengembalian, Perpanjangan, Pengajuan, Riwayat), badge pengajuan dari `/confirmations/counts`, sinkron `?tab=`, `localStorage` |
| Acceptance | berpindah mode tanpa reload; badge akurat; deep-link `?tab=requests` bekerja |

### W2-02 `MemberContextBar.vue`

| Field | Isi |
|---|---|
| File | `src/components/circulation/MemberContextBar.vue`, `src/components/circulation/MemberSearchPanel.vue` |
| Endpoint | `GET /members/search`, `GET /members/{id}/borrowings`, `GET /members/{id}/fine-details` |
| Perubahan | pencarian debounce 300 ms, keyboard (↑↓/Enter), kartu konteks (nama, nomor, tipe, status, kuota, denda), masking NIK/telepon |
| Acceptance | workspace disabled sebelum anggota dipilih; anggota non-aktif/diblokir menampilkan alasan |

### W2-03 Mode Peminjaman eksemplar-first

| Field | Isi |
|---|---|
| File | `src/components/circulation/CopyScanInput.vue`, `CheckoutBasket.vue`, `CheckoutSummary.vue`, `src/services/borrowingService.ts` (pakai `checkoutBatch` yang sudah ada) |
| Endpoint | `POST /copies/lookup`, `POST /copies/lookup/batch`, `POST /borrowings/checkout` |
| Perubahan | scan sebagai input utama (buffer HID + Enter, dukung QR), keranjang per `copy_code`, validasi duplikat di klien, ringkasan (jatuh tempo), submit dengan `Idempotency-Key` (uuid v4), receipt |
| Acceptance | WA-01, WA-02, WA-04 terpenuhi; tolak eksemplar non-available sebelum submit; `enforce_checkout=true` menyembunyikan input judul |
| Test manual | (a) scan 3 eksemplar → sukses 3 baris; (b) scan eksemplar yang sedang dipinjam → ditolak; (c) submit dua kali dengan key sama → tidak dobel |

### W2-04 Fallback mode judul (hibrida)

| Field | Isi |
|---|---|
| File | `CheckoutBasket.vue`, `CheckoutSummary.vue` |
| Endpoint | `GET /books`, `POST /borrowings` (legacy) |
| Perubahan | tab "Tanpa eksemplar" hanya tampil bila `enforce_checkout=false`; label jelas pada baris & receipt |
| Acceptance | transaksi legacy tetap berjalan; penerimaan mencatat `source` |

**Gate W2**: satu pelayanan pinjam penuh dapat dilakukan dari `/circulation`.

---

## 4. W3 — Sirkulasi: kembali, perpanjangan, pengajuan (3 hari)

### W3-01 Mode Pengembalian (check-in)

| Field | Isi |
|---|---|
| File | `src/components/circulation/ReturnPanel.vue`, `ReturnOutcomeForm.vue`, `EvidenceUploader.vue` |
| Endpoint | `GET /members/{id}/borrowings`, `POST /copies/lookup`, `POST /borrowings/{id}/checkin` |
| Perubahan | daftar pinjaman aktif dengan `copy_code`; outcome radio; kondisi final; upload bukti maks 5 via `POST /copies/evidence` (tombol disembunyikan bila tanpa `copies.status.update`); submit satu per satu; receipt denda + tautan `/fines?member=` |
| Acceptance | WA-03; `lost` memaksa kondisi `lost`; error backend tampil apa adanya |
| Catatan | Jalur lama `/return` **tidak** dipakai (R-04) |

### W3-02 Mode Perpanjangan

| Field | Isi |
|---|---|
| File | `src/components/circulation/RenewPanel.vue` |
| Endpoint | `POST /borrowings/{id}/extend` |
| Perubahan | cek `status === 'active'` **dan** `due_date >= today` di klien (mencerminkan D-05a); tampilkan pemakaian perpanjangan; blok bila ada pengajuan pending |
| Acceptance | WA-05; baris terlambat nonaktif + alasan |

### W3-03 Mode Pengajuan (inbox terpadu)

| Field | Isi |
|---|---|
| File | `src/components/circulation/RequestInbox.vue`, `RequestDetail.vue` |
| Endpoint | `GET /confirmations/counts`, `/borrowings`, `/returns`, `/extensions`; denda `GET /members/{id}/fine-details`; aksi `confirm`, `reject`, `confirm-return`, `reject-return`, `extensions/{id}/approve|reject` |
| Perubahan | 3 jenis dalam satu daftar (pendaftaran **tidak** di sini — D-01), filter jenis/status/cari, detail memuat `requested_copy_code`, tombol hanya bila izin ada |
| Acceptance | WA-06; konflik 409/422 memicu refresh + pesan |

### W3-04 Tab "Pengajuan" di Manajemen Member

| Field | Isi |
|---|---|
| File | `src/views/MembersView.vue` |
| Endpoint | `GET /confirmations/registrations`, `POST /members/{id}/approve|reject` |
| Acceptance | WA-07; badge jumlah pendaftar di tab |

**Gate W3**: seluruh pelayanan meja (pinjam, kembali, perpanjang, pengajuan) selesai di satu halaman.

---

## 5. W4 — Koleksi, kesiapan, dashboard, notifikasi (2–3 hari)

### W4-01 Filter "Perlu tindakan" di hub eksemplar

| Field | Isi |
|---|---|
| File | `src/views/CopiesView.vue` |
| Endpoint | `GET /copies?status[]=pending_label&status[]=lost&sort=created_at&dir=asc`, `GET /copies/statistics` |
| Perubahan | tombol cepat "Perlu tindakan", kolom terakhir diperiksa, indikator jumlah per status |
| Acceptance | daftar hanya memuat status bermasalah; jumlah sesuai statistik |

### W4-02 Konsol Kesiapan `/copies/readiness`

| Field | Isi |
|---|---|
| File | `src/views/CopiesReadinessView.vue` (baru), `src/services/copyService.ts` (fungsi rekap) |
| Endpoint | `GET /copies/statistics`, `GET /copies/reconciliation/summary`, `GET /copies?status[]=pending_label` |
| Perubahan | blok status flag, distribusi, kesiapan label, keselarasan stok, tabel judul bermasalah, rekomendasi §6.1, tautan tindakan |
| Acceptance | WA-10; rekomendasi berubah tepat saat `pending_label`/`drifted` berubah |
| Batasan | **read-only**; tidak mengubah `.env` |

### W4-03 Kartu dashboard

| Field | Isi |
|---|---|
| File | `src/views/DashboardView.vue`, `src/types/index.ts` |
| Endpoint | `/confirmations/counts`, `/copies/statistics`, `/borrowings/overdue` |
| Perubahan | 3 kartu baru + daftar terlambat dengan `copy_code` |
| Acceptance | angka sesuai endpoint; setiap kartu punya tautan kerja |

### W4-04 Bell notifikasi staff

| Field | Isi |
|---|---|
| File | `src/components/layout/StaffNotificationBell.vue`, `src/views/NotificationsView.vue`, `src/services/copyService.ts` |
| Endpoint | `GET /staff-notifications`, `POST /read-all`, `POST /{id}/read` |
| Perubahan | badge unread, dropdown 5 terbaru, deep-link, polling 60 dtk, tab "Operasional" |
| Acceptance | WA-11; penanda dibaca bekerja; tidak ada polling ganda |

**Gate W4**: kesiapan rollout dapat dinilai dari UI tanpa membaca DB.

---

## 6. W5 — Pengerasan & rilis (1 hari)

| Tiket | Isi | Acceptance |
|---|---|---|
| W5-01 | Audit keadaan kosong/loading/error di 5 mode Sirkulasi | setiap panel punya empty/loading/error |
| W5-02 | Aksesibilitas: label, fokus ring, `aria-live` pada ringkasan, kontras | lolos pemeriksaan manual |
| W5-03 | Keyboard: `/` fokus cari, `Enter` aksi utama, `Esc` tutup | tidak menabrak shortcut browser |
| W5-04 | Uji asap end-to-end (pinjam → kembali → perpanjang → pengajuan) | 4 alur lulus |
| W5-05 | Perbarui dokumentasi pengguna singkat (1 halaman) | ada di `docs/web-staff-redesign/` |
| W5-06 | Hapus/arsipkan `TransactionsView` & `ConfirmationsView` dari router aktif | tidak ada import mati |

---

## 7. Item opsional (backend, boleh ditunda)

| # | Item | Manfaat | Biaya |
|---|---|---|---|
| OP-1 | Perbaikan **G-01** (`overdue` berbasis `due_date`, bukan `status`) | WA-05 akurat di sisi server | kecil, sudah dirinci di tiket Phase 1 lama |
| OP-2 | `POST /borrowings/return-preview` (estimasi denda sebelum check-in) | staff tahu denda lebih awal | endpoint + test |
| OP-3 | Endpoint "readiness" agregat (`GET /copies/readiness`) | 3 request → 1 | endpoint + test |

Ketiganya **tidak menghalangi** W1–W5.

---

## 8. Definition of Done

- [ ] WA-01…WA-14 terpenuhi
- [ ] `npm run build` & `npm run lint` hijau
- [ ] Tidak ada slug/migrasi baru (`Permission::count() === 80`)
- [ ] `/transactions` & `/confirmations` redirect, tanpa link mati
- [ ] Tidak ada `console.error` baru pada alur utama
- [ ] Uji asap 4 alur lulus di data eksemplar nyata (67 unit)
- [ ] Komponen lama tidak dihapus, hanya tidak dirutekan

---

## 9. Urutan & ketergantungan

```mermaid
flowchart LR
    W0[W0 prasyarat] --> W1[W1 navigasi]
    W1 --> W2[W2 sirkulasi pinjam]
    W2 --> W3[W3 kembali/renew/pengajuan]
    W3 --> W4[W4 koleksi & kesiapan]
    W4 --> W5[W5 pengerasan]
    OP1[OP-1 overdue] -.-> W3
```

---

## 10. Rollback

| Level | Cara |
|---|---|
| Per tiket | revert commit tiket (satu commit per tiket) |
| Per fase | `git revert` rentang commit fase; tidak ada perubahan DB sehingga aman |
| Total | kembali ke tag `checkpoint-post-copies-pre-web-redesign` |
| Data | tidak tersentuh — rancangan tanpa migrasi, jadi rollback UI tidak memerlukan restore database |

---

## 11. Status pelaksanaan (diperbarui)

| Tiket | Status | Commit |
|---|---|---|
| W0-1 commit pekerjaan book copies | ✅ | `9476143` (+ tag `checkpoint-post-copies-pre-web-redesign`) |
| W0-3 baseline build | ✅ | `npm run build` hijau |
| W1-01 sidebar bergrup 4 kategori | ✅ | `ddf9ad1` |
| W1-02 route `/circulation` + redirect + guard `anyPermission` | ✅ | `ddf9ad1` |
| W1-03 `CopySubNav` (8 halaman eksemplar) | ✅ | `83f4254` |
| W2-02 `MemberContextBar` + `MemberSearchPanel` | ✅ | `83f4254` |
| W2-03 peminjaman eksemplar (scan → keranjang → checkout batch) | ✅ | `83f4254` |
| W2-04 fallback mode judul | ⛔ belum (menunggu keputusan: UI legacy atau tidak) |
| W3-01 pengembalian (check-in + outcome + bukti) | ✅ | `f4f71c4` |
| W3-02 perpanjangan (blokir terlambat) | ✅ | `f4f71c4` |
| W3-03 inbox pengajuan terpadu | ✅ | `f4f71c4` |
| W3-04 pengajuan pendaftaran di Manajemen Member | ✅ | `351ada9` |
| Riwayat (mode ke-5) | ✅ | `ca5f0ad` |
| W4-01 filter "perlu tindakan" di hub eksemplar | ✅ | `24995c7` |
| W4-02 Konsol Kesiapan `/copies/readiness` | ✅ | `24995c7` |
| W4-03 kartu operasional dashboard | ✅ | `137c199` |
| W4-04 bell notifikasi staff | ✅ | `137c199` |
| W5-01/02/03 a11y, aria-live, pintasan `/` | ✅ | `ca5f0ad` |
| W5-04 uji asap E2E di browser | ⛔ belum dijalankan (butuh `npm run dev` + data nyata) |
| W5-05 dokumentasi pengguna | ⛔ belum | — |
| OP-1 perbaikan G-01 (overdue berbasis tanggal) | ⛔ belum (backend) | — |

Catatan teknis yang ditemukan saat implementasi:

1. `MemberController@borrowings` belum memuat `bookCopy`; ditambahkan satu relasi
   (aditif, tanpa skema) agar baris pengembalian menampilkan `copy_code`.
2. Unggah bukti foto tetap butuh `copies.status.update`; UI **menyembunyikan**
   tombol unggah bila izin tidak ada (mitigasi WG-13, bukan penyelesaian).
3. Modal QR di `MembersView` **masih meminta password anggota** dan menyertakannya
   di payload QR — ini temuan F-15 dan harus diselesaikan bersama keputusan
   **D-09(b)** (token sekali pakai).
