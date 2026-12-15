# AUDIT FRONTEND — Web Staff (`web-staff-vite/`)

Status: **READ-ONLY AUDIT.** Tidak ada file di `web-staff-vite/` yang dibuat, diubah, atau dihapus. Tidak ada build/dev server dijalankan.

> Catatan: status di atas berlaku untuk tanggal audit. Tiga view sudah diubah
> sejak itu — lihat [`STATUS-IMPLEMENTASI.md`](./STATUS-IMPLEMENTASI.md).
Basis: pembacaan langsung `src/router/`, `src/views/` (18 SFC), `src/components/`, `src/services/` (19 file), `src/stores/`, `src/types/`, `tailwind.config.js`, `package.json`, `vite.config.ts`.

> Dokumen ini menjawab satu pertanyaan: **apakah Web Staff yang ada sekarang cukup untuk menjalankan seluruh operasi perpustakaan tanpa aplikasi mobile?**
> Jawaban singkat: **belum** — bukan karena kurang halaman, tetapi karena (a) registrasi member wajib email+password, (b) tidak ada halaman detail member yang menampung sirkulasi, (c) `DataTable` tidak mendukung server-side pagination sehingga setiap halaman baru harus menulis ulang footer paginasi, (d) pencarian tanpa debounce.

---

## 1. Ruang Lingkup

| Area | Diperiksa |
|---|---|
| Router & guard | `src/router/index.ts` (204 baris) |
| Layout | `TheSidebar.vue`, `TheHeader.vue`, `MainLayout.vue` |
| Halaman | 18 SFC di `src/views/` |
| Komponen | `components/common/*` (11), `components/charts/*` (3) |
| Service | 19 file di `src/services/` |
| State | `stores/auth.ts`, `stores/badge.ts`, `stores/notification.ts`, `stores/mockData.ts` |
| Desain | `tailwind.config.js`, pola kelas di seluruh view |

Tidak diperiksa: hasil render visual, performa runtime aktual, bundle size, aksesibilitas dengan screen reader.

---

## 2. Stack & Konfigurasi

`web-staff-vite/package.json`:

| Paket | Versi | Dipakai? |
|---|---|---|
| `vue` | 3.5.24 | ya |
| `vue-router` | 4.5 | ya |
| `pinia` | 2.3 | ya |
| `axios` | 1.13.4 | ya |
| `tailwindcss` | 3.4.17 | ya |
| `lucide-vue-next` | — | ya (ikon) |
| `qrcode.vue` | — | ya (`MembersView`) |
| `date-fns` | — | ya (format tanggal, locale `id`) |
| `chart.js` + `vue-chartjs` | — | ya (Dashboard, Reports) |
| `xlsx`, `jspdf`, `jspdf-autotable` | — | ya (export client-side di Reports) |
| `vue-toastification` | — | **TIDAK** — tidak diregistrasi di `main.ts`, tidak ada `useToast()` di mana pun |
| `@headlessui/vue` | — | **TIDAK** — nol import |

Build tool: `rolldown-vite 7.2.5`. Alias `@` → `./src` (`vite.config.ts:8-12`).

`main.ts` hanya memasang Pinia + Router. **Tidak ada** registrasi toast, tidak ada error boundary global.

**Inkonsistensi konfigurasi API:**

| Sumber | Nilai |
|---|---|
| `.env` | `VITE_API_URL=http://127.0.0.1:8000/api` |
| `services/api.ts:4` fallback | `http://localhost:8000/api` |

Secara fungsional setara, tetapi bila `.env` hilang, host berubah diam-diam.

---

## 3. Arsitektur Frontend

### 3.1. Router & guard

`src/router/index.ts`.

**Tabel rute** — 18 rute anak di bawah `MainLayout`:

| Path | Name | `meta.permission` |
|---|---|---|
| `/login` | Login | *(publik)* |
| `/dashboard` | Dashboard | `dashboard.view` |
| `/books` | Books | `books.view` |
| `/books/:id/edit` | BookEditor | `books.update` |
| `/media-library` | MediaLibrary | `media.view` |
| `/categories` | Categories | `categories.view` |
| `/members` | Members | `members.view` |
| `/users` | Users | `users.view` |
| `/transactions` | Transactions | `borrowings.view` |
| `/fines` | Fines | `fines.view` |
| `/confirmations` | Confirmations | `confirmations.view` |
| `/reports` | Reports | `reports.view` |
| `/reviews` | Reviews | `reviews.view` |
| `/notifications` | Notifications | `notifications.view` |
| `/settings` | Settings | **tidak ada** |
| `/staff-management` | StaffManagement | `staff.view` |
| `/roles` | Roles | `roles.view` |
| `/forbidden` | Forbidden | *(tidak ada)* |

**Guard** (`:152-202`) berurutan:

1. `initAuth()` bila belum terautentikasi (rehidrasi dari `localStorage`).
2. `requiresAuth = to.matched.some(r => r.meta.requiresAuth !== false)` — rute tanpa `meta` dianggap **butuh** auth.
3. Sudah login + buka `/login` → redirect `Dashboard`.
4. Belum login → `Login?redirect=<fullPath>`.
5. `!authStore.access` → `await fetchAccess()`; gagal → logout.
6. `mustChangePassword` → `Forbidden?reason=must_change_password`.
7. Permission kurang: bila target Dashboard → pilih halaman pertama yang boleh dari `LANDING_FALLBACK` (`Books → Members → Transactions → Reviews → Settings`); selain itu → `Forbidden`.

**FE-01 (Medium).** `/settings` tidak punya `meta.permission`, padahal backend mewajibkan `settings.view` untuk membaca dan `settings.manage` untuk menulis. Akibatnya staf mana pun yang sudah login bisa membuka shell halaman Pengaturan; hanya aksi tulis yang tertahan di dalam view. Ini deviasi guard-vs-backend yang perlu diselaraskan.

### 3.2. Auth store & permission

`src/stores/auth.ts`.

- `hasPermission(slug)` — `isSuperAdmin` langsung `true`; selain itu cek `Set<string>` dari `access.permissions` (`:22-30`).
- `hasAnyPermission([...])` — varian multi.
- `login()` menyimpan `auth_token`, `user`, `staff_access` di `localStorage`, lalu memanggil `GET /staff/access`.
- `initAuth()` (`:170-191`) — rehidrasi; **tidak** memvalidasi token ke server saat boot.

**Konsekuensi:** semua gating UI bersifat **advisory**. Server tetap otoritatif (`EnsurePermission`). Ini benar secara keamanan, tetapi berarti setiap tombol yang lupa di-gate akan tampil lalu gagal 403 — pola yang sudah terjadi di `TransactionsView` (lihat §6.3).

**Super-admin bypass:** `isSuperAdmin` membuat `hasPermission()` selalu `true`. Setiap elemen yang hanya dijaga `hasPermission` akan **selalu** tampil untuk super admin, termasuk bila permission-nya tidak ada di seeder.

### 3.3. API client

`src/services/api.ts`.

- Request interceptor: `Authorization: Bearer <auth_token>` dari `localStorage`.
- **401** → hapus 3 key auth → `window.location.href = '/login'`.
- **403** → redirect **hanya** bila `data.code === 'must_change_password'`; selain itu `console.warn` + reject.
- **422 / ≥500** → `console.error` saja, lalu reject.

**FE-02 (Medium).** Tidak ada permukaan error global. Setiap view wajib menangani `err.response?.data?.message` sendiri. View yang lupa akan menampilkan layar kosong tanpa penjelasan. Ini penting untuk desain baru: setiap halaman baru **harus** punya blok error eksplisit.

### 3.4. Layout

`TheSidebar.vue` — 15 item menu, difilter `hasPermission` (`:62`). Badge polling `setInterval(..., 30000)` dijaga `confirmations.view` / `reviews.view`.

`TheHeader.vue` — **masih mengimpor `useMockStore` dari `stores/mockData.ts`** (`:5,12`) dan menghitung `overdueCount` (`:59`) yang **tidak pernah dirender**. `stores/mockData.ts` berlabel `// @ts-nocheck` + "no longer used in production", tetapi tetap masuk bundle produksi.

**FE-03 (Low).** Dead code ikut ter-bundle: `stores/mockData.ts` (49 KB) via `TheHeader`, `components/HelloWorld.vue`, `WebcamCapture.vue` (diekspor barrel, tak dipakai).

---

## 4. Inventaris Halaman

18 SFC di `src/views/`:

| Halaman | Baris | `<DataTable>` | `hasPermission` | Catatan singkat |
|---|---:|---:|---:|---|
| `DashboardView.vue` | 272 | 0 | 2 | `/dashboard/*` + recent borrowings |
| `BooksView.vue` | 604 | 1 | 3 | CRUD buku |
| `BookEditorView.vue` | 333 | 0 | 1 | Form create/edit |
| `MediaStorageView.vue` | 585 | 0 | 9 | Folder/asset manager |
| `CategoriesView.vue` | 459 | 1 | 5 | CRUD kategori |
| `UsersView.vue` | 236 | 1 | 1 | Akun mobile (users) |
| `MembersView.vue` | 587 | 1 | 4 | **inti** — lihat §5 |
| `TransactionsView.vue` | 824 | 2 | 3 | **inti** — lihat §6 |
| `FinesView.vue` | 427 | 0 | 4 | **inti** — lihat §7 |
| `ConfirmationsView.vue` | 968 | 4 | 2 | **inti** — lihat §6.4 |
| `ReportsView.vue` | 497 | 0 | 4 | Export client-side |
| `ReviewsView.vue` | 934 | 2 | 6 | Moderasi ulasan |
| `NotificationsView.vue` | 973 | 0 | 3 | Kirim/broadcast |
| `SettingsView.vue` | 460 | 0 | 1 | Profil + password; **sistem setting localStorage-only** |
| `StaffManagementView.vue` | 568 | 1 | 6 | CRUD staf + activity log |
| `RolesView.vue` | 290 | 0 | 1 | Matriks permission |
| `LoginView.vue` | 133 | 0 | 0 | Prefilled kredensial demo |
| `ForbiddenView.vue` | 111 | 0 | 0 | Alasan `must_change_password` |

Total ± 9.100 baris SFC. Rata-rata 500 baris/halaman — semua state, fetch, dan template berada di satu file (tidak ada composable).

**FE-04 (Low).** `src/views/index.ts` hanya mengekspor 9 dari 18 view dan tidak diimpor di mana pun.

---

## 5. Deep Dive — `MembersView.vue` (halaman paling relevan)

### 5.1. Alur data

- `fetchMembers()` (`:51-74`) → `GET /members?search&status&type&page&per_page=15`.
- `watch([searchQuery, statusFilter, typeFilter])` (`:81-84`) → **reset halaman + fetch ulang setiap ketikan**. Tidak ada debounce.

**FE-05 (Medium).** `SearchInput` tidak punya debounce dan `MembersView` langsung memanggil API per karakter. Mengetik "budi" = 4 request. Untuk fitur pencarian anggota cepat (kebutuhan inti Hybrid Library), ini harus diperbaiki di komponen (`SearchInput`), bukan per halaman.

### 5.2. Kolom tabel

`:100-111` — `photo`, `member_id`, `name`, `email`, **`nim_nip`**, `type`, `status`, `fines`, `qr`, `actions`.

**FE-06 (High).** `nim_nip` **tidak ada** di skema `members` maupun di respons `MemberController`. Kolom ini akan selalu kosong. Yang lebih buruk: form tambah/edit member (`:434`) menandai field NIM/NIP sebagai `required` dan mengirimnya ke backend — backend mengabaikannya karena tidak ada di `$fillable`/validasi. Jadi staf **wajib mengisi field yang tidak disimpan**. Ini blokir langsung untuk "pendaftaran anggota oleh staf".

Rantai yang sama bocor ke `ConfirmationsView.vue:97,132,545`, `ReportsView.vue:27,221,419`, dan `TransactionsView.vue:169`. Semua membaca `nim_nip` yang tidak pernah ada.

### 5.3. Modal yang ada

| Modal | Baris | Isi |
|---|---|---|
| Form tambah/edit | `:425-459` | `nim_nip`(required), `name`, `email`(required), `password`(required saat create), `phone`, `type`, `address`, `photo` |
| Detail | `:461-525` | Foto, badge status, email/HP, ID anggota, NIM/NIP, jumlah pinjaman aktif, total denda, alamat, tanggal daftar |
| QR | `:527-560` | Generate QR berisi `{type, id, member_id, name, email, password?}` |
| Hapus | `:563-571` | Konfirmasi |
| Blokir/aktifkan | `:574-584` | Konfirmasi |

### 5.4. Temuan kritis

**FE-07 (High — blocker).** Form create member **mewajibkan `email` + `password`** (`:436-444`). Ini cermin dari `MemberController::store()` yang memaksa keduanya (lihat `AUDIT-BACKEND.md` BE-11). Artinya **tidak ada jalur UI untuk mendaftarkan pengunjung tanpa akun login**. Kebutuhan inti Hybrid Library ("staf melayani pengunjung tanpa aplikasi") tidak terpenuhi di frontend maupun backend.

**FE-08 (High — keamanan).** Modal QR (`:219-241`) meminta staf **mengetik password member**, lalu menyematkannya **plaintext** ke payload QR. Siapa pun yang memindai QR mendapat kredensial. Ini praktik yang harus diganti (token berumur pendek) dan tidak boleh direplikasi di desain baru.

**FE-09 (Medium).** Modal detail member tidak memuat: riwayat peminjaman, daftar denda per kasus, status blokir-denda (`is_blocked_by_fine`), tipe keanggotaan/kebijakan (`membership_type`). `memberService.getBorrowingHistory()` → `GET /members/{id}/borrowings` **sudah ada di service** tetapi **tidak pernah dipanggil** dari view mana pun.

**FE-10 (Low).** `getTypeLabel()` (`:243-251`) memetakan key lowercase (`'mahasiswa'`), sementara data backend mengirim `'Mahasiswa'` (kapital, sesuai enum). Hasilnya label jatuh ke fallback `type` mentah — tampil benar secara kebetulan, tetapi pemetaan tidak pernah kena.

**FE-11 (Low).** Filter status hanya menyediakan `active` dan `blocked` (`:94-98`), padahal enum backend `members.status` = `active|blocked|pending`. Member berstatus `pending` tidak bisa difilter.

---

## 6. Deep Dive — Sirkulasi (`TransactionsView`, `ConfirmationsView`)

### 6.1. `TransactionsView.vue` — dua tab

| Tab | Query |
|---|---|
| `active` | `status: 'active,overdue'`, `sort_by: 'due_date'`, `asc` |
| `history` | `status: 'returned'`, `sort_by: 'return_date'`, `desc` |

Statistik atas memakai **4 request probe** (`per_page: 1`) hanya untuk angka badge (`:91-107`). Bisa digabung jadi 1 endpoint agregat.

### 6.2. Alur peminjaman

`handleNewBorrowing()` (`:236-266`) → `POST /borrowings` dengan `{ member_id, book_id, notes? }`.

Modal secara eksplisit memberi tahu staf (`:801-805`):

> "Peminjaman akan dibuat dengan status **pending** dan perlu dikonfirmasi di halaman Konfirmasi."

**Ini konfirmasi UI atas temuan backend BE-08:** peminjaman oleh staf butuh **dua langkah di dua halaman berbeda**. Untuk meja sirkulasi yang melayani antrean pengunjung, ini gesekan langsung.

Dropdown member (`:775-781`) memakai `BaseSelect` berisi maksimum **100 member** (`fetchOptions` → `per_page: 100`). Perpustakaan dengan >100 anggota tidak bisa memilih anggota ke-101. Tidak ada pencarian ketik-di-dalam-dropdown.

**FE-12 (High).** Pemilihan member untuk transaksi memakai `<select>` dengan batas 100 baris dan tanpa pencarian. Ini bertentangan langsung dengan kebutuhan "pencarian anggota cepat & akurat".

Dropdown buku (`:173-180`) memfilter `available_copies ?? stock > 0` — benar, tetapi datanya juga dibatasi `per_page: 100` buku.

### 6.3. Alur pengembalian

`handleReturn()` (`:208-234`) → `POST /borrowings/{id}/return` dengan `{ book_condition }`.

Tombol dijaga `borrowings.return` (`:517`). Kondisi buku: `good | fair | poor | damaged | lost` — **lima opsi**, dan enum backend final (`2026_02_23_000004`) memang `ENUM('good','fair','poor','damaged','lost')`. **Cocok.** Tidak ada bug di sini.

### 6.4. `ConfirmationsView.vue` — 4 tab

Satu panggilan `GET /confirmations` mengembalikan 4 array + `counts`. Pencarian dilakukan **client-side** (`:97`) karena semua data sudah di memori — tidak skalabel untuk ribuan baris.

| Tab | Approve | Reject |
|---|---|---|
| registrations | `POST /members/{id}/approve` | `POST /members/{id}/reject` |
| borrowings | `POST /borrowings/{id}/confirm` | `POST /borrowings/{id}/reject` |
| returns | `POST /borrowings/{id}/confirm-return` | `POST /borrowings/{id}/reject-return` |
| extensions | `POST /extensions/{id}/approve` | `POST /extensions/{id}/reject` |

Permission per tab (`:251-266`): `members.approve/reject`, `borrowings.approve/reject`, `borrowings.return.approve`, `extensions.approve/reject`.

**FE-14 (Medium).** `TransactionsView` dan `ConfirmationsView` berbagi siklus hidup yang sama tetapi memakai **dua set permission berbeda** (`borrowings.create`/`borrowings.return` vs `borrowings.approve`/`borrowings.return.approve`). Tidak ada state bersama — aksi di satu halaman tidak terlihat di halaman lain sampai reload. Untuk alur "staf buat + staf konfirmasi" di meja yang sama, ini memaksa pindah halaman.

### 6.5. Duplikasi kontrak API

| Aksi | `confirmationService` | `extensionService` | Backend harap |
|---|---|---|---|
| Tolak perpanjangan | `{ reason }` (`:128`) | `{ rejection_reason }` (`:38`) | `reason` (`ExtensionRequestController:186`) |

**FE-15 (Medium).** `extensionService.rejectExtension` mengirim `rejection_reason` → **422** dari backend. Saat ini tidak terlihat karena hanya `confirmationService` yang dipakai `ConfirmationsView`; tetapi `extensionService` dipakai `DashboardView` (`getPendingExtensions`), jadi jalur ini hidup dan rawan dipakai ulang.

**FE-16 (Low).** `extensionService.getStatistics()` memanggil `/extension-requests/statistics` (`:56`) sementara semua endpoint lain memakai prefix `/extensions`. Tidak dipanggil dari view mana pun, tetapi prefix-nya menyimpang.

---

## 7. Deep Dive — `FinesView.vue`

- `GET /fines?search&status&page&per_page=15`.
- **FE-17 (High).** Statistik dihitung dari **halaman yang sedang tampil saja** (`:61-67`, `reduce` atas `fines`). Total outstanding/issued salah begitu berada di halaman > 1. Perlu endpoint agregat.
- **FE-18 (Medium).** Desain menyimpang total dari design system: `rounded-3xl`, palet slate/cyan, gradient hero, `<table>`/`<button>` native, tanpa `BaseCard`/`DataTable`, eyebrow copy "Financial Control". Semua halaman lain memakai emerald + `rounded-xl` + komponen base. Ini outlier yang **tidak boleh** ditiru desain baru, dan kandidat penyeragaman.
- Pembayaran manual: `POST /fines/{id}/pay-manual` `{ amount, manual_method, notes? }` dengan opsi `cash|transfer|debit|qris` — sesuai temuan backend bahwa instrumen riil ada di `manual_method`, bukan `method`.
- Gateway: `POST /fines/{id}/pay-xendit` → `invoice_url` → `window.open`.
- Dropdown member dibatasi `per_page: 200`, dijaga `members.view`.

---

## 8. Design System (acuan untuk halaman baru)

`tailwind.config.js`:

```
primary: 50 #ecfdf5 · 100 #d1fae5 · 500 #10b981 · 600 #059669 · 700 #047857 · 900 #064e3b
fontFamily: Inter
```

Pola kelas yang konsisten di 17 dari 18 view:

| Elemen | Kelas |
|---|---|
| Shell halaman | `space-y-6` |
| Judul halaman | `text-2xl font-bold text-gray-900` + subjudul `text-gray-500` |
| Kartu | `bg-white rounded-xl shadow-sm border border-gray-200` |
| Badge | pill `rounded-full` dengan pasangan `bg-*-100 text-*-700` |
| Input | `px-4 py-2.5 rounded-lg border border-gray-300 focus:ring-2 focus:ring-primary-500` |
| Header tabel | `px-6 py-3 text-xs font-semibold text-gray-600 uppercase tracking-wider` |
| Footer paginasi | `bg-gray-50 border-t` |
| Bahasa | Indonesia |

**Wajib dipertahankan** di halaman baru: palet emerald, `rounded-xl`, `BaseCard`/`BaseButton`/`BaseModal`/`BaseBadge`/`BaseInput`/`BaseSelect`, toast tidak tersedia → pakai blok alert inline seperti `TransactionsView:363-372`.

---

## 9. Komponen Reusable — Kapabilitas & Batas

| Komponen | Props/Emits | Batas penting |
|---|---|---|
| `DataTable` | `columns, data, loading, emptyMessage, perPage=10`; slot per kolom; emit `rowClick` | **Client-side pagination + sort hanya**. Tidak ada `serverSide`, `total`, `page`, `@page-change`. Setiap halaman server-paginated menulis footer sendiri. |
| `SearchInput` | `v-model`, `placeholder` | **Tanpa debounce**. Emit per ketikan. |
| `ConfirmDialog` | `isOpen, title, message, type, confirmText, cancelText`; emit `confirm/cancel` | Tidak ada `loading`, `confirmVariant`, `showCancel`. `CategoriesView:446-456` mengirim tiga prop yang tidak ada → diabaikan diam-diam. |
| `BaseModal` | `isOpen, title, size(sm/md/lg/xl)`; body `max-h-[70vh] overflow-y-auto` | Baik; aman untuk form panjang |
| `BaseBadge` | variant `success/warning/danger/info/default` | Cukup |
| `BaseButton` | `variant`, `size`, `loading` | Cukup |
| `StatsCard` | — | Ada, dipakai Dashboard |
| `WebcamCapture` | — | **Tidak dipakai** |

**FE-19 (High — desain).** `DataTable` tidak mendukung server-side pagination. Ini keputusan arsitektural yang membatasi: setiap halaman baru yang butuh paginasi server (pencarian anggota, riwayat transaksi) harus **menulis ulang** footer + state paginasi. Untuk desain baru, pilihan realistis: (a) tambahkan prop opsional `serverSide` + emit `page-change` ke `DataTable` (perubahan kecil, satu tempat), atau (b) terima duplikasi footer seperti `MembersView`. Rekomendasi: (a).

---

## 10. Kontrak Service vs Backend — Ketidakcocokan

| Service | Endpoint | Status |
|---|---|---|
| `memberService.searchByNimNip` | `GET /members/search/{nimNip}` | **Route tidak ada** di `routes/api.php` → 404 |
| `memberService.getStatistics` | `GET /members/statistics` | **Route tidak ada** → 404 |
| `memberService.getBorrowingHistory` | `GET /members/{id}/borrowings` | Route ada; **tidak dipanggil view** |
| `borrowingService.getBorrowing` | `GET /borrowings/{id}` | Route ada; **backend 500** (BE-21 `returnedTo`) |
| `borrowingService.scanBorrow` / `scanReturn` | `POST /borrowings/scan-*` | Route ada; **tidak dipakai view** |
| `extensionService.getStatistics` | `GET /extension-requests/statistics` | Prefix menyimpang |
| `extensionService.rejectExtension` | `POST /extensions/{id}/reject` | Payload salah (`rejection_reason` vs `reason`) |
| `membershipService.*` | `/membership-types`, `/membership-applications` | Lengkap, **tidak dipakai view mana pun** |
| `reportService.*` | `/reports/*` | Lengkap, **tidak dipakai `ReportsView`** |
| `bookService.updateStock` | `PUT /books/{id}/stock` | Route ada; permission `books.stock.update` tidak dipakai rute mana pun (BE-19) |

**FE-20 (Medium).** `memberService.searchByNimNip` dan `getStatistics` menunjuk rute yang tidak ada. Bila desain baru memakai "cari anggota via NIM/NIP", service ini **tidak bisa** dipakai apa adanya — harus lewat `GET /members?search=`.

---

## 11. Gap Frontend untuk Hybrid Library Service

| Kebutuhan | Status | Rincian |
|---|---|---|
| Daftar anggota tanpa akun login | ❌ | Form wajib email+password (FE-07) |
| Cari anggota cepat (nama/ID/HP/NIM) | ⚠️ | Ada, tetapi tanpa debounce (FE-05), kolom NIM/NIP kosong (FE-06), tanpa index DB (`AUDIT-DATABASE` DB-06) |
| Pilih anggota saat transaksi | ❌ | `<select>` maks 100, tanpa pencarian (FE-12) |
| Satu alur pinjam (bukan 2 langkah) | ❌ | `pending` → pindah halaman → `confirm` (BE-08, §6.2) |
| Riwayat pinjaman per anggota di UI | ❌ | Endpoint ada, view tidak memanggil (FE-09) |
| Detail anggota lengkap (denda, blokir, tipe) | ❌ | Modal detail minim (FE-09) |
| Perpanjangan oleh staf | ❌ | Hanya approve/reject request mobile (BE-07) |
| Statistik denda akurat | ❌ | Dihitung per halaman (FE-17) |
| Pembeda transaksi mobile vs staf | ❌ | Tidak ada kolom `source` (BE-14) |
| Audit trail di UI | ⚠️ | `StaffManagementView` punya modal aktivitas, tetapi hanya untuk aksi staf/RBAC (BE-13) |
| Paginasi server konsisten | ❌ | `DataTable` client-only (FE-19) |

---

## 12. Ringkasan Temuan Frontend

| ID | Temuan | Tingkat | Dampak |
|---|---|---|---|
| FE-01 | `/settings` tanpa `meta.permission` | Medium | Shell halaman terbuka untuk semua staf |
| FE-02 | Tidak ada permukaan error global (422/5xx hanya console) | Medium | Layar kosong tanpa penjelasan |
| FE-03 | Dead code ikut bundle (`mockData`, `HelloWorld`, `WebcamCapture`) | Low | Bundle membengkak |
| FE-04 | `views/index.ts` mengekspor 9/18 view, tak dipakai | Low | Kebingungan |
| FE-05 | `SearchInput` tanpa debounce → request per ketikan | Medium | Beban API, UX buruk |
| FE-06 | Kolom & field `nim_nip` wajib padahal tidak ada di skema/API | **High** | Staf wajib mengisi field yang hilang; NIM/NIP tak bisa dicari |
| FE-07 | Form member wajib email+password | **High** | Blokir pendaftaran tanpa aplikasi |
| FE-08 | Password member disematkan plaintext di QR | **High** | Kebocoran kredensial |
| FE-09 | Detail member minim; riwayat pinjaman tidak ditampilkan | Medium | Staf tidak bisa melihat konteks anggota |
| FE-10 | `getTypeLabel` memetakan key lowercase, data kapital | Low | Label jatuh ke fallback |
| FE-11 | Filter status member tak mencakup `pending` | Low | Member pending tak terlihat |
| FE-12 | Pilih member = `<select>` maks 100 tanpa pencarian | **High** | Tak skalabel untuk meja sirkulasi |
| FE-13 | ~~Opsi `book_condition` UI vs enum backend~~ — **TIDAK ADA BUG**, enum backend `good|fair|poor|damaged|lost` cocok dengan UI | — | — |
| FE-14 | Dua set permission untuk satu siklus; dua halaman tanpa state bersama | Medium | Gesekan operasional |
| FE-15 | Payload reject perpanjangan tidak konsisten (`rejection_reason` vs `reason`) | Medium | 422 |
| FE-16 | Prefix `/extension-requests/*` menyimpang | Low | Rute 404 bila dipakai |
| FE-17 | Statistik denda dihitung per halaman | **High** | Angka keuangan salah |
| FE-18 | `FinesView` menyimpang dari design system | Medium | Inkonsistensi visual |
| FE-19 | `DataTable` tanpa server-side pagination | **High** | Setiap halaman baru menulis ulang footer |
| FE-20 | `searchByNimNip`/`getStatistics` menunjuk rute tak ada | Medium | Service tidak bisa dipakai |
| FE-21 | `LoginView` menampilkan & mengisi kredensial demo | Medium | Risiko bila ter-deploy |
| FE-22 | System settings hanya `localStorage`, tidak tersinkron | Medium | Konfigurasi hilang saat cache dibersihkan |

### 12.1. Detail FE-21 — kredensial demo

`LoginView.vue:11-12` mengisi `email = 'admin@perpus.com'`, `password = 'password123'` sebagai nilai awal, dan `:115-122` merender blok kredensial demo. Ini residu pengembangan. Bila build ini ter-deploy, kredensial default terekspos di bundle. **Wajib dihapus sebelum rilis** — di luar lingkup dokumen ini (read-only), tetapi harus masuk checklist Phase 1.

---

## 13. Batasan Audit Frontend

- Tidak menjalankan `npm run dev`/`build`/`typecheck`; tidak ada verifikasi runtime.
- Tidak memeriksa hasil render visual, responsivitas nyata, atau aksesibilitas.
- Tidak memeriksa `node_modules` atau versi transitif.
- Pemetaan nilai enum (`book_condition`, `members.status`) diverifikasi ke migration saja, bukan ke DB aktif.
- Klaim "tidak dipakai" berbasis grep pada `src/`; tidak mencakup pemakaian dinamis (mis. `import()` berbasis string) — namun tidak ditemukan pola tersebut.
