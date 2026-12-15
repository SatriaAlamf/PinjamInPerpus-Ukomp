# CIRCULATION TESTING PLAN

68 skenario (57 rancangan awal + 11 tambahan keputusan). Format: ID, precondition,
langkah, ekspektasi, lapisan uji.

> **Pembaruan keputusan (2026-11-22)**: total menjadi **68 skenario** setelah
> TC-BOR-11, TC-BOR-12, TC-REG-04, TC-REG-05, dan TC-QR-01…05 ditambahkan sesuai
> D-03, D-06, D-08, dan D-09. Lihat [DECISIONS.md](./DECISIONS.md).

Lapisan: **B** = backend/fitur (PHPUnit), **FE** = frontend/UI, **E2E** =
alur penuh staff, **RBAC** = izin, **REG** = regresi.

---

## 1. Member search (8)

| ID | Judul | Precondition | Ekspektasi | Lapisan |
|---|---|---|---|---|
| TC-MEM-01 | Cari dengan nama sebagian | 1 anggota "A.md Fauzi" | muncul, highlight cocok | FE |
| TC-MEM-02 | Cari exact nomor anggota | `M012` | 1 hasil, prioritas teratas | B+FE |
| TC-MEM-03 | Cari exact NIK | NIK 16 digit | 1 hasil | B |
| TC-MEM-04 | Query 1 karakter | — | tidak ada request (min 2) | FE |
| TC-MEM-05 | Anggota tidak ada | — | empty state + CTA daftar | FE |
| TC-MEM-06 | Pilih anggota | — | konteks terisi, overview dimuat | E2E |
| TC-MEM-07 | Anggota non-aktif | status `inactive` | konteks tampil, aksi disabled + alasan | FE |
| TC-MEM-08 | Anggota diblokir denda | `is_blocked_by_fine=1` | aksi disabled + alasan | FE |

## 2. Staff borrowing (10)

| ID | Judul | Precondition | Ekspektasi | Lapisan |
|---|---|---|---|---|
| TC-BOR-01 | Pinjam 1 buku | anggota aktif kuota sisa | `201`, baris `active`, `source=web_staff` | B+E2E |
| TC-BOR-02 | Pinjam 3 buku batch | stok cukup | 3 baris `active`, satu receipt | B+E2E |
| TC-BOR-03 | Tanpa anggota | keranjang ada | simpan disabled, `422 member_required` | FE+B |
| TC-BOR-04 | Kuota habis | active_loans == max | baris invalid `quota_exceeded`, simpan disabled | B |
| TC-BOR-05 | Stok 0 | stok habis | baris "Tidak tersedia" | B+FE |
| TC-BOR-06 | Duplikat judul di keranjang | tambah buku sama 2x | ditolak, qty tidak naik | FE |
| TC-BOR-07 | Anggota masih punya pinjaman judul sama | — | baris invalid `duplicate_active_loan` | B |
| TC-BOR-08 | Stok berubah saat simpan | 2 staff, stok 1 | satu `201`, satu `409 stock_changed`, rollback | B |
| TC-BOR-09 | Kuota berubah saat simpan | staff lain meminjamkan | `409 quota_exceeded`, tidak ada baris tersimpan | B |
| TC-BOR-10 | Idempotensi | kirim 2x dengan key sama | satu set baris, respons sama | B |
| TC-BOR-11 | Batas batch 10 | keranjang 11 buku | `422 batch_limit_exceeded`, tidak ada baris tersimpan (D-03c) | B+FE |
| TC-BOR-12 | Duplikat judul saat tambah | 2 buku judul sama | `duplicate_in_batch`, keranjang tetap 1 baris (D-06a) | B+FE |

## 3. Staff return (8)

| ID | Judul | Precondition | Ekspektasi | Lapisan |
|---|---|---|---|---|
| TC-RET-01 | Kembalikan 1 buku | active | `returned`, `return_date` terisi | B+E2E |
| TC-RET-02 | Kembalikan 1 dari 3 (parsial) | 3 aktif | hanya 1 `returned` | B |
| TC-RET-03 | Terlambat | due_date 5 hari lalu | `fine_case` tercipta, nominal sesuai rumus | B |
| TC-RET-04 | Rusak `fair` | config rusak aktif | charge rusak sesuai mode | B |
| TC-RET-05 | Hilang | `lost` | charge hilang + `books.stock--` | B |
| TC-RET-06 | Buku bukan milik anggota | scan buku anggota lain | ditolak `member_mismatch` | B |
| TC-RET-07 | Sudah dikembalikan | status `returned` | `409 loan_not_active` | B |
| TC-RET-08 | Kembalikan saat `waiting_return` (pengajuan mobile) | — | `returned`, `return_requests.approved` | B |

## 4. Staff renewal (6)

| ID | Judul | Precondition | Ekspektasi | Lapisan |
|---|---|---|---|---|
| TC-REN-01 | Perpanjang 1 buku | active, 0 perpanjangan | `due_date += 7`, request `approved` | B+E2E |
| TC-REN-02 | Batas tercapai | approved == max | disabled / `409 renewal_limit_reached` | B+FE |
| TC-REN-03 | Ada pengajuan pending | extension pending | `409 pending_request_exists` | B |
| TC-REN-04 | Overdue | status overdue | **ditolak** — `409 loan_overdue`, tombol Perpanjang disabled (D-05a) | B |
| TC-REN-05 | due_date berubah | staff lain memperpanjang | `409 due_date_changed`, tidak menimpa | B |
| TC-REN-06 | Perpanjangan tidak memundurkan tanggal | due_date 20 Jan, +7 | hasil 27 Jan (bukan 20+7 dari tanggal lama) | B |

## 5. Mobile approval (10)

| ID | Judul | Precondition | Ekspektasi | Lapisan |
|---|---|---|---|---|
| TC-APR-01 | Approve pinjam | pending, stok ada | `active`, `processed_by` terisi, audit | B |
| TC-APR-02 | Approve pinjam stok habis | stok berubah jadi 0 | `409 stock_changed`, tetap pending | B |
| TC-APR-03 | Approve dua kali | sudah active | `409 already_processed` | B |
| TC-APR-04 | Dua staff approve bersamaan | — | hanya satu berhasil | B |
| TC-APR-05 | Approve pinjam kuota penuh | kuota berubah | `409 quota_exceeded` | B |
| TC-APR-06 | Approve kembali | `waiting_return` | `returned` + denda + request approved | B |
| TC-APR-07 | Tolak kembali | — | status kembali `active`/`overdue`, alasan tersimpan, `notes` asli utuh | B |
| TC-APR-08 | Approve perpanjang | pending, due_date cocok | `due_date` naik sesuai pengajuan | B |
| TC-APR-09 | Approve perpanjang due_date berubah | staff sudah memperpanjang | `409 due_date_changed` | B |
| TC-APR-10 | Reject perpanjang | — | `rejected` + `rejection_reason` + audit | B |

## 6. UI/UX & state (9)

| ID | Judul | Ekspektasi | Lapisan |
|---|---|---|---|
| TC-UI-01 | Badge pengajuan akurat | angka = total pending, refresh 30s | FE |
| TC-UI-02 | Mode terakhir diingat | reload -> mode sama | FE |
| TC-UI-03 | Link `?tab=requests` | membuka mode Pengajuan | FE |
| TC-UI-04 | Konteks wajib | tombol transaksi disabled tanpa anggota | FE |
| TC-UI-05 | Ringkasan `aria-live` | perubahan diumumkan | FE |
| TC-UI-06 | Scan duplikat | info, tidak menambah | FE |
| TC-UI-07 | Scan tidak dikenal | error, input tetap fokus | FE |
| TC-UI-08 | Responsif 1024px | ringkasan jadi panel bawah | FE |
| TC-UI-09 | Fokus `/` | fokus ke pencarian sesuai mode | FE |

## 7. Regression & RBAC (8)

| ID | Judul | Ekspektasi | Lapisan |
|---|---|---|---|
| TC-RBAC-01 | `member_manager` buka Sirkulasi | bisa lihat, tombol proses disabled | RBAC |
| TC-RBAC-02 | `book_manager` akses Sirkulasi | tidak bisa (403/tidak ada menu) | RBAC |
| TC-RBAC-03 | Tanpa `confirmations.view` | inbox tersembunyi, badge 0 | RBAC |
| TC-REG-01 | Mobile request/return/extend | semua masih berfungsi | REG |
| TC-REG-02 | Slug tetap 60 | `test_no_new_permission_slugs_were_introduced` lulus | REG |
| TC-REG-03 | `/confirmations` redirect | mengarah ke `?tab=requests` | REG |
| TC-REG-04 | Hapus buku dengan riwayat | `409` + baris `borrowings` tetap ada (D-08a) | REG |
| TC-REG-05 | Hapus anggota dengan riwayat | `409` + riwayat utuh (D-08a) | REG |

## 7b. Keamanan QR (D-09b)

| ID | Judul | Ekspektasi | Lapisan |
|---|---|---|---|
| TC-QR-01 | Payload QR anggota | tidak memuat password; memuat token opaque | B |
| TC-QR-02 | Tukar token sekali pakai | login berhasil, `used_at` terisi | B |
| TC-QR-03 | Token dipakai dua kali | percobaan kedua `401` | B |
| TC-QR-04 | Token kedaluwarsa (>60 dtk) | `401` | B |
| TC-QR-05 | Login QR lama | dinonaktifkan | B |

---

## 8. Data uji minimum (seed)

| Entitas | Jumlah | Variasi |
|---|---|---|
| Anggota | 6 | aktif, non-aktif, diblokir denda, kuota penuh, tanpa akun, punya 2 perpanjangan |
| Buku | 8 | stok 0, stok 1, stok banyak, judul mirip, ISBN unik |
| Pinjaman | 10 | active, overdue 5 hari, waiting_return, returned |
| Extension | 5 | pending, approved x2, rejected |
| Denda | 3 | belum dibayar, sebagian, lunas |

---

## 9. Kriteria lulus

- Semua skenario B/RBAC hijau.
- Tidak ada regresi mobile (TC-REG-01).
- Invariant I1–I9 diverifikasi dengan query (bukan hanya UI).
- 409 tidak pernah meninggalkan baris setengah tersimpan.
- Log audit lengkap untuk setiap mutasi pada skenario E2E.