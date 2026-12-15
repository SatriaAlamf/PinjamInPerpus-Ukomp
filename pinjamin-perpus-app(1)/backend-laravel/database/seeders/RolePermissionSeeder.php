<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * 60 permissions. `true` = admin-only (never grantable to custom roles).
     *
     * @var array<string, array{0: string, 1: string, 2: bool}>
     */
    public const PERMISSIONS = [
        // Dashboard
        'dashboard.view' => ['Lihat dashboard', 'dashboard', false],
        'dashboard.finance.view' => ['Lihat ringkasan denda dashboard', 'dashboard', false],

        // Books
        'books.view' => ['Lihat data buku', 'books', false],
        'books.create' => ['Tambah buku', 'books', false],
        'books.update' => ['Ubah buku', 'books', false],
        'books.delete' => ['Hapus buku', 'books', true],
        'books.stock.update' => ['Ubah stok buku', 'books', false],
        'books.qr' => ['Akses QR buku', 'books', false],

        // Categories
        'categories.view' => ['Lihat kategori', 'categories', false],
        'categories.create' => ['Tambah kategori', 'categories', false],
        'categories.update' => ['Ubah kategori', 'categories', false],
        'categories.delete' => ['Hapus kategori', 'categories', true],

        // Media
        'media.view' => ['Lihat storage media', 'media', false],
        'media.manage' => ['Kelola storage media', 'media', false],

        // Members
        'members.view' => ['Lihat member', 'members', false],
        'members.create' => ['Tambah member', 'members', false],
        'members.update' => ['Ubah member', 'members', false],
        'members.delete' => ['Hapus member', 'members', true],
        'members.status' => ['Aktifkan/blokir member', 'members', false],
        'members.approve' => ['Setujui pendaftaran member', 'members', false],
        'members.reject' => ['Tolak pendaftaran member', 'members', false],
        'members.reset_password' => ['Reset password member', 'members', false],
        'members.fines.view' => ['Lihat denda member', 'members', false],
        'members.fines.pay' => ['Proses pembayaran denda member', 'members', false],
        // NIK/nomor identitas adalah data pribadi. Tanpa izin ini, API hanya
        // mengirim `nik_masked` (lihat Member::toArray).
        'members.identity.view' => ['Lihat NIK lengkap member', 'members', false],

        // Mobile users
        'users.view' => ['Lihat akun mobile', 'users', false],
        'users.status' => ['Ubah status akun mobile', 'users', false],

        // Borrowings
        'borrowings.view' => ['Lihat peminjaman', 'borrowings', false],
        'borrowings.create' => ['Buat peminjaman', 'borrowings', false],
        'borrowings.approve' => ['Setujui peminjaman', 'borrowings', false],
        'borrowings.reject' => ['Tolak peminjaman', 'borrowings', false],
        'borrowings.return' => ['Proses pengembalian', 'borrowings', false],
        'borrowings.return.approve' => ['Konfirmasi/tolak pengembalian', 'borrowings', false],
        'borrowings.scan' => ['Scan QR peminjaman', 'borrowings', false],
        'borrowings.overdue.update' => ['Perbarui status terlambat', 'borrowings', false],

        // Extensions
        'extensions.approve' => ['Setujui perpanjangan', 'extensions', false],
        'extensions.reject' => ['Tolak perpanjangan', 'extensions', false],

        // Fines
        'fines.view' => ['Lihat denda', 'fines', false],
        'fines.create' => ['Buat denda manual', 'fines', false],
        'fines.pay' => ['Bayar denda tunai', 'fines', false],
        'fines.gateway' => ['Buat pembayaran gateway', 'fines', false],

        // Confirmations
        'confirmations.view' => ['Lihat konfirmasi', 'confirmations', false],

        // Reports
        'reports.view' => ['Lihat laporan', 'reports', true],
        'reports.export' => ['Ekspor laporan', 'reports', true],

        // Community (moderasi sosial) — menggantikan moderasi ulasan legacy
        'community.view' => ['Lihat laporan komunitas', 'community', false],
        'community.moderate' => ['Moderasi konten komunitas', 'community', false],
        'community.appeal' => ['Putuskan banding komunitas', 'community', false],

        // Notifications
        'notifications.view' => ['Lihat notifikasi staff', 'notifications', true],
        'notifications.send' => ['Kirim/broadcast notifikasi', 'notifications', true],

        // Membership
        'membership_types.view' => ['Lihat tipe membership', 'membership', false],
        'membership_types.manage' => ['Kelola tipe membership', 'membership', true],
        'membership_applications.view' => ['Lihat pengajuan membership', 'membership', false],
        'membership_applications.review' => ['Review pengajuan membership', 'membership', false],

        // Settings
        'settings.view' => ['Lihat pengaturan', 'settings', true],
        'settings.manage' => ['Kelola pengaturan', 'settings', true],

        // Staff
        'staff.view' => ['Lihat staff', 'staff', true],
        'staff.manage' => ['Kelola staff', 'staff', true],
        'staff.role.assign' => ['Tetapkan role staff', 'staff', true],

        // Roles
        'roles.view' => ['Lihat role', 'roles', true],
        'roles.manage' => ['Kelola role', 'roles', true],

        // Copies (Book Copy Management)
        'copies.view' => ['Lihat eksemplar', 'copies', false],
        'copies.create' => ['Registrasi eksemplar', 'copies', false],
        'copies.update' => ['Ubah data eksemplar', 'copies', false],
        'copies.condition.update' => ['Ubah kondisi eksemplar', 'copies', false],
        'copies.status.update' => ['Ubah status sirkulasi eksemplar', 'copies', false],
        'copies.retire' => ['Keluarkan eksemplar dari koleksi', 'copies', false],
        'copies.lost.report' => ['Laporkan eksemplar hilang', 'copies', false],
        'copies.lost.resolve' => ['Tandai eksemplar ditemukan', 'copies', false],
        'copies.label.print' => ['Cetak label & QR eksemplar', 'copies', false],
        'copies.qr.view' => ['Lihat QR eksemplar', 'copies', false],
        'copies.history.view' => ['Lihat riwayat eksemplar', 'copies', false],
        'copies.inspection.view' => ['Lihat sesi pemeriksaan', 'copies', false],
        'copies.inspection.run' => ['Jalankan pemeriksaan', 'copies', false],
        'copies.inspection.manage' => ['Buat/kelola sesi pemeriksaan', 'copies', true],
        'copies.maintenance.view' => ['Lihat pemeliharaan eksemplar', 'copies', false],
        'copies.maintenance.manage' => ['Kelola pemeliharaan eksemplar', 'copies', false],
        // Blueprint v1.0 §10/§11: pemecahan peran pemeliharaan.
        'copies.maintenance.report' => ['Laporkan kerusakan eksemplar', 'copies', false],
        'copies.maintenance.work' => ['Kerjakan pemeliharaan eksemplar', 'copies', false],
        'copies.maintenance.approve' => ['Setujui pemeliharaan eksemplar', 'copies', true],
        'copies.retire.request' => ['Ajukan pengeluaran eksemplar', 'copies', false],
        'copies.retire.approve' => ['Setujui pengeluaran eksemplar', 'copies', true],
        'copies.location.manage' => ['Kelola lokasi rak', 'copies', false],
        'copies.reconcile' => ['Lihat rekonsiliasi stok', 'copies', true],
        'copies.reconcile.apply' => ['Terapkan koreksi stok', 'copies', true],
        'copies.override' => ['Koreksi manual status eksemplar', 'copies', true],

        // Audit
        'activity.view' => ['Lihat log aktivitas', 'audit', true],
    ];

    /**
     * System roles and their permission slugs.
     *
     * @var array<string, array{name: string, description: string, is_admin: bool, permissions: array<int, string>}>
     */
    public const ROLES = [
        'admin' => [
            'name' => 'Administrator',
            'description' => 'Akses penuh ke seluruh modul Web Staff.',
            'is_admin' => true,
            'permissions' => '*',
        ],
        'kasir' => [
            'name' => 'Kasir / Petugas Transaksi',
            'description' => 'Operasional peminjaman, pengembalian, denda, dan konfirmasi.',
            'is_admin' => false,
            'permissions' => [
                'dashboard.view', 'dashboard.finance.view',
                'books.view', 'categories.view',
                'members.view', 'members.fines.view', 'members.fines.pay',
                'borrowings.view', 'borrowings.create', 'borrowings.approve',
                'borrowings.reject', 'borrowings.return', 'borrowings.return.approve',
                'borrowings.scan', 'borrowings.overdue.update',
                'extensions.approve', 'extensions.reject',
                'fines.view', 'fines.create', 'fines.pay', 'fines.gateway',
                'confirmations.view',
                'copies.view', 'copies.condition.update', 'copies.status.update',
                'copies.qr.view', 'copies.history.view', 'copies.lost.report',
                'copies.maintenance.view', 'copies.maintenance.report',
            ],
        ],
        'book_manager' => [
            'name' => 'Manajemen Buku',
            'description' => 'Pengelolaan koleksi buku, kategori, dan media.',
            'is_admin' => false,
            'permissions' => [
                'dashboard.view',
                'books.view', 'books.create', 'books.update', 'books.stock.update', 'books.qr',
                'categories.view', 'categories.create', 'categories.update',
                'media.view', 'media.manage',
                'copies.view', 'copies.create', 'copies.update', 'copies.condition.update',
                'copies.status.update', 'copies.label.print', 'copies.qr.view',
                'copies.history.view', 'copies.lost.report', 'copies.lost.resolve',
                'copies.inspection.view', 'copies.inspection.run',
                'copies.maintenance.view', 'copies.maintenance.manage', 'copies.location.manage',
                // Blueprint §11: report/work pemeliharaan + ajukan pengeluaran.
                // `copies.retire` langsung dihapus — retire kini lewat approval.
                'copies.maintenance.report', 'copies.maintenance.work',
                'copies.retire.request',
            ],
        ],
        'member_manager' => [
            'name' => 'Manajemen Member',
            'description' => 'Pengelolaan member, akun mobile, dan pengajuan keanggotaan.',
            'is_admin' => false,
            'permissions' => [
                'dashboard.view', 'books.view',
                'members.view', 'members.create', 'members.update', 'members.status',
                'members.approve', 'members.reject', 'members.reset_password',
                'members.fines.view', 'members.identity.view',
                'users.view', 'users.status',
                'borrowings.view', 'confirmations.view',
                'membership_types.view',
                'membership_applications.view', 'membership_applications.review',
                'copies.view',
            ],
        ],
        'moderator' => [
            'name' => 'Moderator',
            'description' => 'Moderasi konten komunitas pengguna.',
            'is_admin' => false,
            'permissions' => [
                'dashboard.view',
                'community.view', 'community.moderate', 'community.appeal',
            ],
        ],
    ];

    public function run(): void
    {
        $permissionIds = [];

        foreach (self::PERMISSIONS as $slug => [$name, $module, $adminOnly]) {
            $permission = Permission::updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'module' => $module, 'is_admin_only' => $adminOnly]
            );
            $permissionIds[$slug] = $permission->id;
        }

        foreach (self::ROLES as $slug => $definition) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'is_admin' => $definition['is_admin'],
                    'is_system' => true,
                ]
            );

            $slugs = $definition['permissions'] === '*'
                ? array_keys(self::PERMISSIONS)
                : $definition['permissions'];

            $role->permissions()->sync(
                array_values(array_intersect_key($permissionIds, array_flip($slugs)))
            );
        }

        $this->backfillStaffRoles();
    }

    /**
     * Map legacy domain roles to RBAC roles without touching mobile accounts.
     */
    protected function backfillStaffRoles(): void
    {
        $map = [
            'admin' => 'admin',
            'petugas' => 'kasir',
            'staff' => 'kasir',
        ];

        // Tester never receives a staff RBAC role: it must not be a bypass.
        foreach ($map as $legacyRole => $rbacSlug) {
            $roleId = Role::where('slug', $rbacSlug)->value('id');

            if (! $roleId) {
                continue;
            }

            User::where('role', $legacyRole)
                ->whereNull('role_id')
                ->update(['role_id' => $roleId]);
        }
    }
}
