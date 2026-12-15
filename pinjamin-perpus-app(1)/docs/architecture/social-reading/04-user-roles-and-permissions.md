# 04 — USER ROLES & PERMISSIONS

Status: **DESIGN ONLY.**

Prinsip: **backend adalah sumber kebenaran**. Android/web hanya menyembunyikan/menampilkan kontrol; penolakan selalu terjadi di server. Tidak ada role/status yang dipercaya dari body request.

---

## 1. Empat Sumbu yang Harus Tetap Terpisah

| Sumbu | Sumber data | Dipakai untuk |
|---|---|---|
| Account status | `users.status` (`active/suspended/blocked`) | Boleh/tidaknya memakai sistem sama sekali |
| Membership status | `members` (ada baris + `status='active'` + `member_id` + `membership_type_id`) | Fitur sosial interaktif (koleksi, list, rating, komentar) |
| Staff role (RBAC) | `users.role`, `users.role_id` → `roles`/`permissions` | Modul web staff, termasuk moderasi komunitas |
| Social relationship | `user_follows`, `follow_requests`, `user_blocks`, `user_mutes` | Akses konten & interaksi antar pengguna |

**Dilarang** menggabungkan keempatnya menjadi satu kolom/enum. `users.role` tetap penanda domain (`guest/member/admin/petugas/staff/tester`), bukan status sosial.

---

## 2. Definisi Aktor

| Aktor | Definisi teknis | Catatan |
|---|---|---|
| **Anonymous** | Request tanpa Bearer token valid | Hanya baca publik |
| **Guest** | `users` terverifikasi, tanpa `members` aktif | Punya profil sosial, boleh follow |
| **Member (Active Member)** | `users.status='active'` + `members.status='active'` + `member_id` + `membership_type_id` | Semua interaksi sosial |
| **Follower** | Ada baris `user_follows(follower_id=viewer, following_id=owner)` | Akses konten `followers` |
| **Mutual** | Follower **dan** following antar kedua pihak | Indikator, bukan hak tambahan |
| **Owner** | `user_id` pemilik objek | Edit/hapus/atur |
| **Blocked User** | Ada baris `user_blocks` antara viewer & owner (arah mana pun) | Dibatasi dua arah |
| **Staff** | `users.role ∈ {admin, petugas, staff}` + `status='active'` | Tidak otomatis punya hak sosial |
| **Moderator** | Staf dengan permission `community.*` | Hanya komunitas |
| **Admin** | Role `admin` (super admin bypass) | Semua modul |

> Catatan: `tester` hanya aktif bila `config('rbac.tester_enabled')` true; tidak boleh menjadi jalur bypass sosial di produksi.

---

## 3. Matriks Kapabilitas Sosial

Legenda: ✓ = boleh, ✗ = ditolak, ◐ = bersyarat (lihat catatan kolom), — = tidak relevan.

| Kapabilitas | Anonymous | Guest | Member | Follower | Mutual | Owner | Blocked | Moderator | Admin |
|---|---|---|---|---|---|---|---|---|---|
| Lihat katalog & detail buku | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Lihat profil publik | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✗ | ✓ | ✓ |
| Lihat profil `private` | ✗ | ✗ | ◐ follower | ✓ | ✓ | ✓ | ✗ | ◐ audit | ◐ audit |
| Lihat statistik pinjam agregat | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✗ | ✓ | ✓ |
| Lihat detail transaksi pinjam | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✗¹ |
| Follow profil publik | ✗ | ✓ | ✓ | — | — | ✗ | ✗ | ✓ | ✓ |
| Minta follow profil privat | ✗ | ✓ | ✓ | — | — | ✗ | ✗ | ✓ | ✓ |
| Unfollow | ✗ | ✓ | ✓ | ✓ | ✓ | ✗ | ✗ | ✓ | ✓ |
| Accept/reject follow request | ✗ | ◐ owner | ◐ owner | ✗ | ✗ | ✓ | ✗ | ✗ | ✗ |
| Lihat followers/following list | ◐ | ◐ | ◐ | ◐ | ✓ | ✓ | ✗ | ✓ | ✓ |
| Remove follower | ✗ | ✗ | ✗ | ✗ | ✗ | ✓ | ✗ | ✗ | ✗ |
| Block / unblock | ✗ | ✓ | ✓ | ✓ | ✓ | ✓ | — | ✓² | ✓ |
| Mute / unmute | ✗ | ✓ | ✓ | ✓ | ✓ | ✓ | — | ✓ | ✓ |
| Lihat reading collection | ◐ | ◐ | ◐ | ◐ | ✓ | ✓ | ✗ | ◐ audit | ✓ |
| Kelola collection sendiri | ✗ | ✗ | ✓ | ✓ | ✓ | ✓ | ✗ | ✗ | ✗ |
| Buat/edit/hapus reading list | ✗ | ✗ | ✓ | ✓ | ✓ | ✓ | ✗ | ✗ | ✗ |
| Follow reading list | ✗ | ✓³ | ✓ | ✓ | ✓ | ✗ | ✗ | ✓ | ✓ |
| Copy reading list | ✗ | ✗ | ◐ `allow_copy` | ◐ | ◐ | ✓ | ✗ | ✗ | ✗ |
| Beri/ubah/hapus rating | ✗ | ✗ | ✓ | ✓ | ✓ | ✓ | ✗ | ✗ | ✗ |
| Tulis/edit/hapus komentar sendiri | ✗ | ✗ | ✓ | ✓ | ✓ | ✓ | ✗ | ✗ | ✗ |
| Balas komentar | ✗ | ✗ | ✓ | ✓ | ✓ | ✓ | ✗ | ✗ | ✗ |
| Like komentar | ✗ | ✗ | ✓ | ✓ | ✓ | ✓ | ✗ | ✗ | ✗ |
| Laporkan konten | ✗ | ✗ | ✓ | ✓ | ✓ | ✓ | ✗ | — | ✓ |
| Lihat antrean laporan | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✓ | ✓ |
| Ambil aksi moderasi | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✓ | ✓ |
| Beri sanksi akun | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ◐ permission | ✓ |
| Lihat riwayat moderasi | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✓ | ✓ |
| Ubah pengaturan komunitas | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✗ | ✓ |

Catatan:
1. Detail transaksi hanya di modul sirkulasi web, bukan API sosial — dan tidak pernah diekspos ke pemilik profil melalui endpoint sosial.
2. Moderator dapat blokir hanya melalui aksi `restrict`, bukan block pribadi atas nama dirinya.
3. Guest boleh follow list **hanya** bila list `public`/`unlisted` dan `allow_save=true`. Guest tidak boleh copy.

---

## 4. Aturan Akses Konten (Visibility Resolver)

Urutan evaluasi untuk membuka objek sosial (profil, collection, list):

```
1. Objek ada? (soft-deleted → 404)
2. Viewer = owner?          → izin penuh
3. Ada blok antara viewer & owner? → 404 (jangan 403)
4. visibility == private    → 403 (kecuali staf audited)
5. visibility == unlisted   → izinkan akses langsung by ID/slug, tandai noindex
6. visibility == followers  → viewer follower aktif? ya: izin; tidak: 403 (dengan
                              info "ikuti untuk melihat" bila profil publik)
7. visibility == public     → izin (anonymous termasuk)
```

Aturan tambahan:
- **Profil `private` menurunkan** akses konten yang visibility-nya `public`? **Tidak.** Visibilitas objek adalah otoritas objek. Namun daftar/aktivitas **tidak muncul** di penjelajahan/pencarian bila profil private; akses langsung tetap mengikuti visibilitas objek. (Keputusan ADR-SR-009.)
- **Block mengalahkan segalanya**: bahkan konten `public` milik pihak yang memblokir tidak dapat dilihat oleh pihak yang diblokir (404), dan sebaliknya.
- **Sanksi `suspend_account`** memblok seluruh endpoint sosial dengan 403 `account_suspended`, kecuali endpoint banding dan pembacaan status banding.

### 4.1 Matriks Visibility × Akses Objek

| Visibility | Anonymous | Guest | Follower | Member non-follower | Owner | Blocked |
|---|---|---|---|---|---|---|
| `public` | ✓ | ✓ | ✓ | ✓ | ✓ | ✗ |
| `unlisted` | ✓ (by link) | ✓ (by link) | ✓ (by link) | ✓ (by link) | ✓ | ✗ |
| `followers` | ✗ | ✗ | ✓ | ✗ | ✓ | ✗ |
| `private` | ✗ | ✗ | ✗ | ✗ | ✓ | ✗ |

---

## 5. Permission RBAC Baru (Modul Komunitas)

Ditambahkan ke `database/seeders/RolePermissionSeeder.php` (bukan membuat sistem permission baru).

| Permission | Nama | Admin-only | Dipakai |
|---|---|---|---|
| `community.view` | Lihat ringkasan komunitas | tidak | `/api/community/overview` |
| `community.reports.view` | Lihat antrean laporan | tidak | queue, detail |
| `community.reports.assign` | Tetapkan moderator penanggung jawab | tidak | assign case |
| `community.content.moderate` | Sembunyikan/hapus konten | tidak | aksi konten |
| `community.users.restrict` | Beri sanksi/restriksi pengguna | tidak | sanksi |
| `community.users.suspend` | Suspend akun | **ya** | suspend akun |
| `community.history.view` | Lihat riwayat moderasi | tidak | history |
| `community.appeals.review` | Putuskan banding | tidak | appeals |
| `community.settings.manage` | Ubah pengaturan komunitas | **ya** | settings |

### 5.1 Pemetaan Role

| Role | Perubahan |
|---|---|
| `admin` | otomatis semua (`*`) |
| `moderator` | **+** `community.view`, `community.reports.view`, `community.content.moderate`, `community.users.restrict`, `community.history.view`, `community.appeals.review`; tetap tanpa akses member/denda/pembayaran |
| `member_manager` | **+** `community.view`, `community.reports.view`, `community.users.restrict` (untuk sanksi ringan), **tidak** `content.moderate` |
| `kasir`, `book_manager` | tidak berubah |
| Role kustom | dapat diberi permission komunitas oleh admin |

Nama tampilan role `moderator` diubah menjadi **"Moderator Komunitas"** (slug tetap `moderator` agar data role lama tetap valid).

---

## 6. Titik Penegakan (Enforcement Points)

| Lapisan | Komponen | Aturan |
|---|---|---|
| Route | `auth:sanctum` | Wajib login |
| Route | `staff-only` + `permission:community.*` | Modul web staff |
| Route (baru) | `social-member` | Guest ditolak **hanya** pada endpoint yang mensyaratkan membership; **tidak** mengganti `$request->user()` |
| Controller | `Gate::authorize()` + Policy | Setiap objek (profil, list, komentar) diperiksa kepemilikan/relasi |
| Service | `SocialAccessService` | Resolver tunggal visibility & block; dipakai semua controller |
| Model | Scope `visibleTo(User $viewer)` | Mencegah lupa filter pada listing |
| Query | Filter `blocked` di semua listing | Termasuk notifikasi & pencarian |
| Web | `meta.permission` + `hasPermission` | Cermin UI, bukan pengaman |
| Android | `AuthViewModel`/`SessionState` | Menyembunyikan tombol; **tidak** dijadikan dasar keputusan server |

Contoh penegakan yang wajib ada (dan diuji):

- Guest → `POST /api/mobile/social/lists` → 403 `membership_required`.
- Member → `POST` komentar pada buku yang tidak pernah dipinjam → **200** (BR-36), berbeda dari aturan lama review.
- Member non-follower → `GET /api/mobile/social/profiles/{username}/lists` untuk profil private → 403.
- User B diblokir A → `GET` profil A, `POST` follow, `POST` komentar pada konten A, dan pembukaan deep link notifikasi lama → 404/403 konsisten.
- Moderator tanpa `community.users.suspend` → `POST /api/community/users/{user}/suspend` → 403.
- Staf dengan `role='staff'` membuka `/api/mobile/social/collection` → 403 `membership_required` (bukan 200 karena kebetulan punya email sama).

---

## 7. Perubahan Status dan Efek Sosial

| Perubahan | Efek |
|---|---|
| Guest → Member (approval) | Profil tetap; gate interaksi terbuka; notifikasi `membership_approved` (Library) |
| Member → Guest (dicabut) | Konten yang sudah ada tetap (tidak dihapus), tetapi tidak bisa menambah; list/collection berubah read-only bagi pemilik |
| `users.status` → `suspended`/`blocked` | Semua endpoint sosial 403; profil tidak tampil; follower tetap tersimpan dan pulih saat aktif kembali |
| Blokir denda (`is_blocked_by_fine`) | **Tidak** memengaruhi sosial (BR-04) |
| Akun dihapus | Profil & konten dianonimkan (`[dihapus]`), relasi follow dihapus, laporan/aksi moderasi dipertahankan untuk audit |

---

## 8. Kebutuhan Tampilan per Aktor (ringkas)

| Aktor | Android | Web |
|---|---|---|
| Guest | Profil, follow, privasi, ajakan membership pada aksi terkunci | — |
| Member | Semua fitur sosial, pengaturan lengkap | — |
| Follower | Konten `followers`, follow back | — |
| Moderator | — | Menu Komunitas (overview, queue, konten, sanksi, riwayat, banding) |
| Admin | — | Semua + pengaturan komunitas + suspend |
| Staff non-moderator | — | Tidak melihat menu Komunitas |
