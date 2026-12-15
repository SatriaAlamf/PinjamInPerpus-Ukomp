# CIRCULATION IMPLEMENTATION ROADMAP

Roadmap 7 phase (0–6). Setiap phase: tujuan, scope, file terdampak, dependency,
risiko, acceptance, kompleksitas. Dokumen ini **rencana**; tidak ada pekerjaan
kode yang dilakukan.

Legenda kompleksitas: S = kecil (≤1 hari), M = sedang (2–4 hari), L = besar
(1–2 minggu), XL = sangat besar (>2 minggu).

---

## Phase 0 — Finalisasi rancangan & keputusan

**Tujuan**: kunci keputusan sebelum menulis kode.

| Item | Isi |
|---|---|
| Scope | review dokumen ini, jawab D-01..D-14, tandai fase yang disetujui |
| File | tidak ada perubahan kode |
| Dependency | — |
| Risiko | keputusan menumpuk menunda phase 1 |
| Acceptance | seluruh D-series punya jawaban; daftar migrasi disetujui |
| Kompleksitas | S |

---

## Phase 1 — Circulation foundation (satu sumber aturan)

**Tujuan**: memperbaiki akar masalah konsistensi sebelum UI baru dibangun.

> Tiket terperinci (P1-01…P1-08, pre-flight G-01…G-10):
> [PHASE-1-IMPLEMENTATION-TICKETS.md](./PHASE-1-IMPLEMENTATION-TICKETS.md).

| Item | Isi |
|---|---|
| Scope | (1) `AvailabilityService` — satu definisi stok; (2) mobile memakai `LoanService`; (3) audit untuk jalur mobile & approval; (4) perbaikan approve perpanjangan (F-01/F-02/F-03); (5) `source` terisi; (6) **D-05(a)**: `extendLoan` dipersempit ke `active` (overdue tidak boleh diperpanjang) |
| Backend | `app/Services/Circulation/AvailabilityService.php` (baru), `LoanService.php`, `ExtensionRequestController.php`, `Mobile/BorrowingController.php`, `Book.php` (accessor memakai service), `AuditLogger` (aksi baru) |
| DB | M3 (index) — aman lebih awal |
| Dependency | Phase 0 |
| Risiko | regresi mobile (R1) — mitigasi: respons tidak berubah + test regresi |
| Acceptance | AC-07, AC-08, AC-10, AC-12, AC-15 tetap hijau; TC-REN-04 (overdue ditolak, D-05a), TC-REN-06, TC-APR-09 lulus |
| Kompleksitas | L |

**Catatan**: phase ini tidak menyentuh UI web, sehingga bisa dirilis sendiri.

---

## Phase 2 — Workspace Sirkulasi (kerangka)

**Tujuan**: halaman baru yang bisa dipakai untuk mencari anggota & buku.

| Item | Isi |
|---|---|
| Scope | route `/circulation`, 5 mode (Pengajuan & Riwayat placeholder), `MemberContextBar`, `MemberSearchPanel`, `BookSearchPanel`, `ScanCaptureInput`, `TransactionBasket`; endpoint A1, A2, A3 |
| Frontend | `views/CirculationView.vue`, `components/circulation/*`, `services/circulationService.ts`, `router/index.ts`, `types/index.ts` |
| Backend | `CirculationController` (memberOverview, books, scan) |
| DB | M3 |
| Dependency | Phase 1 |
| Risiko | scope UI melebar (R4) |
| Acceptance | AC-01 (persiapan), TC-MEM-01..08, TC-UI-04, TC-UI-06, TC-UI-07, TC-UI-09 |
| Kompleksitas | L |

Halaman ini **belum** menyimpan transaksi; tombol simpan masih mengarah ke
endpoint legacy (fase 3 menggantinya).

---

## Phase 3 — Transaksi staff (pinjam/kembali/perpanjang)

**Tujuan**: meja dapat melayani tanpa aplikasi mobile.

| Item | Isi |
|---|---|
| Scope | A4–A9, batch atomik (maks **10** item — D-03), preview per baris, denda sebelum selesai, receipt, tolak duplikat judul (D-06) |
| Backend | `CirculationService` (baru), `CirculationController` (loans/returns/renewals + preview), revalidasi dalam lock |
| DB | M1, M4 |
| Dependency | Phase 1 (AvailabilityService), M3 |
| Risiko | atomisitas batch (R3), performa |
| Acceptance | AC-01..AC-04, AC-08..AC-11, TC-BOR-01..10, TC-RET-01..08, TC-REN-01..06 |
| Kompleksitas | XL |

---

## Phase 4 — Integrasi pengajuan mobile

**Tujuan**: inbox terpadu dengan validasi terkini.

| Item | Isi |
|---|---|
| Scope | A10–A14, `MobileRequestList`, `MobileRequestDetail`, approve/reject seragam, badge, `return_requests` |
| Backend | `ApprovalService` (baru), `ReturnRequest` model, controller requests, redirect konfirmasi lama di level API (opsional) |
| DB | M2, M6 (opsional) |
| Dependency | Phase 1 (approval via service), Phase 3 (reuse preview) |
| Risiko | data `waiting_return` lama tanpa `return_requests` (R8) |
| Acceptance | AC-05, AC-06, AC-09, TC-APR-01..10, TC-UI-01 |
| Kompleksitas | XL |

---

## Phase 5 — Konsolidasi Konfirmasi

**Tujuan**: satu navigasi.

| Item | Isi |
|---|---|
| Scope | hapus "Konfirmasi" & "Transaksi" dari sidebar; `/confirmations` -> redirect `/circulation?tab=requests`; `/transactions` -> redirect `/circulation`; persetujuan pendaftaran pindah ke `/members` tab Pengajuan (**D-01(b) — sudah ditetapkan**) |
| Frontend | `TheSidebar.vue`, `router/index.ts`, `MembersView.vue` (tab baru), `DashboardView.vue` |
| Backend | tidak ada (endpoint lama tetap) |
| Dependency | Phase 4 stabil ≥1 siklus rilis |
| Risiko | bookmark/link lama (R7) — mitigasi redirect |
| Acceptance | AC-13, TC-REG-03; pendaftaran anggota dapat disetujui dari `/members` |
| Kompleksitas | M |

`ConfirmationsView.vue` dan `TransactionsView.vue` **tidak dihapus** pada fase
ini; hanya tidak lagi dapat diakses lewat navigasi (dead code terkendali).

---

## Phase 6 — Validasi & rilis

| Item | Isi |
|---|---|
| Scope | regresi penuh, RBAC, UAT dengan data seed realistis, perbaikan bug, dokumentasi pengguna; **rilis M5 (restrict/D-08) + M7 (QR token/D-09)** termasuk pencetakan ulang kartu anggota dan migrasi `BooksView`/`MembersView` untuk galat hapus |
| Acceptance | AC-14..AC-17, TC-RBAC-01..03, TC-REG-01..05, TC-QR-01..05 |
| Kompleksitas | M |

---

## Timeline indikatif

```mermaid
gantt
    title Roadmap Sirkulasi (indikatif, 1 backend + 1 frontend)
    dateFormat  YYYY-MM-DD
    section Rancangan
    Phase 0 keputusan          :p0, 2026-01-05, 5d
    section Fondasi
    Phase 1 satu sumber aturan :p1, after p0, 12d
    section UI
    Phase 2 workspace          :p2, after p1, 12d
    Phase 3 transaksi staff    :p3, after p2, 16d
    section Pengajuan
    Phase 4 inbox terpadu      :p4, after p3, 14d
    section Konsolidasi
    Phase 5 navigasi           :p5, after p4, 5d
    Phase 6 UAT & rilis        :p6, after p5, 8d
```

---

## Definition of Done (per phase)

- [ ] Fitur berjalan di browser (bukan hanya lulus test)
- [ ] Test lapisan yang disebut lulus
- [ ] Tidak ada `409` yang meninggalkan data setengah jadi
- [ ] Audit tertulis untuk setiap mutasi baru
- [ ] Tidak ada slug permission baru (test 60 slug hijau)
- [ ] Kontrak mobile tidak berubah tanpa versi baru
- [ ] Dokumentasi pengguna diperbarui

---

## Rollback per phase

| Phase | Cara mundur |
|---|---|
| 1 | revert service + accessor; data tidak berubah |
| 2 | hapus route & menu Sirkulasi |
| 3 | matikan route `/circulation/*` mutasi; legacy endpoints masih ada |
| 4 | nonaktifkan menu pengajuan; mobile tetap berjalan (kontrak sama) |
| 5 | kembalikan menu lama (route masih ada) |