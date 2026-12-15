> ⚠️ **SEBAGIAN DOKUMEN INI SUDAH DIGANTIKAN.**
> Arsitektur **eksemplar (book_copies)** sudah diimplementasikan setelah dokumen
> ini dibuat. Rancangan web staff yang berlaku sekarang ada di
> **`docs/web-staff-redesign/`**. Yang masih berlaku di folder ini: audit historis
> (F-01…F-25, F-08a), business rules BR-01…BR-31, keputusan D-01…D-14, dan
> tiket Phase 1 untuk G-01/G-02/G-05.

# Hybrid Library Service — Redesign & Unified Circulation Workspace

Folder ini berisi **audit ulang** dan **rancangan ulang** Hybrid Library Service
serta modul Sirkulasi Web Staff untuk proyek `pinjamin-perpus-app`.

Folder ini **tidak menimpa** dokumentasi lama (`docs/hybrid-library-service/`,
`docs/architecture/book-copy-management/`) dan **tidak mengubah** source code,
database, migration, konfigurasi, maupun data. Semua isi di sini adalah analisis
dan rencana.

## Dokumen

| Dokumen | Isi | Untuk siapa |
|---|---|---|
| **[RE-DESIGN-HYBRID-LIBRARY-AND-CIRCULATION.md](./RE-DESIGN-HYBRID-LIBRARY-AND-CIRCULATION.md)** | **Dokumen utama** (41 bagian): ringkasan eksekutif, audit ringkas, evaluasi implementasi existing, gap analysis, rancangan arsitektur, workspace Sirkulasi, business rules, state machine, API, database, RBAC, security, diagram Mermaid, testing, roadmap, acceptance criteria, risks, business decisions | Semua pihak. Ini acuan resmi. |
| [AUDIT-EXISTING-IMPLEMENTATION.md](./AUDIT-EXISTING-IMPLEMENTATION.md) | Audit rinci per file/endpoint/tabel: frontend, backend, database, mobile, RBAC, plus daftar temuan ber-ID (`F-01`…) | Engineer, reviewer |
| [CIRCULATION-USER-FLOWS.md](./CIRCULATION-USER-FLOWS.md) | Rekonstruksi flow existing dan flow target, langkah demi langkah, termasuk jalur gagal | Product, QA, engineer |
| [CIRCULATION-UI-UX-SPECIFICATION.md](./CIRCULATION-UI-UX-SPECIFICATION.md) | Spesifikasi layar Sirkulasi: layout, komponen, state, keyboard, responsif, mikro-kopi | Frontend, designer |
| [CIRCULATION-BUSINESS-RULES.md](./CIRCULATION-BUSINESS-RULES.md) | Aturan bisnis existing (apa adanya) vs target, validasi, perhitungan denda, kuota, stok | Backend, product |
| [CIRCULATION-API-DESIGN.md](./CIRCULATION-API-DESIGN.md) | Kontrak endpoint existing yang dipakai + endpoint proposed, lengkap request/response/error | Backend, frontend |
| [CIRCULATION-DATABASE-DESIGN.md](./CIRCULATION-DATABASE-DESIGN.md) | Skema existing apa adanya, perubahan yang diusulkan, migration strategy, ERD | Backend, DBA |
| [CIRCULATION-TESTING-PLAN.md](./CIRCULATION-TESTING-PLAN.md) | Skenario uji lengkap (precondition, langkah, hasil yang diharapkan) | QA, engineer |
| [CIRCULATION-IMPLEMENTATION-ROADMAP.md](./CIRCULATION-IMPLEMENTATION-ROADMAP.md) | Phase 0–6, dependency, file terdampak, risiko, acceptance, kompleksitas | Tech lead, PM |
| **[PHASE-1-IMPLEMENTATION-TICKETS.md](./PHASE-1-IMPLEMENTATION-TICKETS.md)** | **Tiket siap kerja Phase 1** (8 tiket): pre-flight 10 kendala (G-01…G-10), urutan eksekusi, gate, DoD, risiko | Backend, tech lead |
| **[DECISIONS.md](./DECISIONS.md)** | **Catatan keputusan bisnis** (D-01…D-14): mana yang sudah ditetapkan, konsekuensi teknisnya, mana yang masih memblokir | Product owner, tech lead |

## Status keputusan

6 dari 14 keputusan bisnis sudah **ditetapkan** (D-01, D-03, D-05, D-06, D-08, D-09) —
lihat [DECISIONS.md](./DECISIONS.md). Delapan masih terbuka, dan **tidak ada lagi
yang memblokir Phase 1–4**.

## Ringkasan satu paragraf

Sistem saat ini **sudah** punya satu service aturan sirkulasi
(`App\Services\Circulation\LoanService`) yang dipakai jalur staff, tetapi
**belum** dipakai jalur mobile; halaman Konfirmasi (`/confirmations`) masih
halaman navigasi tersendiri yang mencampur persetujuan pendaftaran anggota
dengan tiga jenis pengajuan transaksi; dan halaman Transaksi
(`/transactions`) hanya menampilkan daftar pinjaman dengan modal
satu-buku-per-transaksi. Rancangan ini menyatukan seluruh pelayanan meja ke
satu workspace **SIRKULASI** dengan lima mode (Peminjaman, Pengembalian,
Perpanjangan, Pengajuan, Riwayat), menjadikan anggota sebagai konteks wajib
sebelum transaksi, mempertahankan model **stok** (tanpa eksemplar), dan
memindahkan fungsi konfirmasi ke dalam Sirkulasi tanpa menghapus fungsinya.

## Batasan yang dipatuhi

- Model **stok** dipertahankan: tidak ada tabel eksemplar/`book_copies`,
  tidak ada identitas unik per salinan, tidak ada barcode wajib per buku fisik.
- Tidak ada perubahan kode/database pada pekerjaan ini.
- Bila sebuah klaim tidak dapat diverifikasi dari source code, hal itu
  dituliskan sebagai keterbatasan audit, bukan diasumsikan.
