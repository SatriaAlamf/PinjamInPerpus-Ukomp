<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffActivityLog;
use App\Services\StaffAccessService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    use ApiResponse;

    public function __construct(protected StaffAccessService $accessService) {}

    /**
     * Daftar role + jumlah staff + jumlah permission.
     */
    public function index()
    {
        $roles = Role::withCount(['permissions', 'users'])->orderBy('id')->get();

        return $this->successResponse(
            $roles->map(fn (Role $role) => $this->transformRole($role)),
            'Daftar role berhasil diambil.'
        );
    }

    /**
     * Detail role + daftar permission.
     */
    public function show(Role $role)
    {
        $role->load(['permissions:id,slug,name,module,is_admin_only'])->loadCount('users');

        return $this->successResponse($this->transformRole($role, true), 'Detail role berhasil diambil.');
    }

    /**
     * Katalog seluruh permission, dikelompokkan per modul.
     */
    public function permissions()
    {
        $permissions = Permission::orderBy('module')->orderBy('slug')->get()
            ->groupBy('module')
            ->map(fn ($group, $module) => [
                'module' => $module,
                'permissions' => $group->map(fn (Permission $p) => [
                    'id' => $p->id,
                    'slug' => $p->slug,
                    'name' => $p->name,
                    'is_admin_only' => (bool) $p->is_admin_only,
                ])->values(),
            ])
            ->values();

        return $this->successResponse($permissions, 'Katalog permission berhasil diambil.');
    }

    /**
     * Buat custom role (non-admin-only permissions saja).
     */
    public function store(StoreRoleRequest $request)
    {
        $validated = $request->validated();
        $slugs = $this->validatedCustomPermissionSlugs($validated['permissions'] ?? []);

        $role = DB::transaction(function () use ($validated, $slugs, $request) {
            $role = Role::create([
                'slug' => $validated['slug'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_system' => false,
                'is_admin' => false,
            ]);

            $role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));

            StaffActivityLog::record($request->user(), 'role.created', $role, 'Custom role dibuat.', [
                'slug' => $role->slug,
                'permissions' => $slugs,
            ]);

            return $role;
        });

        $role->load('permissions')->loadCount('users');

        return $this->successResponse($this->transformRole($role, true), 'Role berhasil dibuat.', 201);
    }

    /**
     * Ubah nama/deskripsi/permission role.
     */
    public function update(UpdateRoleRequest $request, Role $role)
    {
        $validated = $request->validated();

        // Admin adalah super admin: permission-nya tidak boleh dikurangi lewat UI.
        if ($role->is_admin && array_key_exists('permissions', $validated)) {
            return $this->errorResponse('Permission role admin tidak dapat diubah.', 422);
        }

        $slugs = array_key_exists('permissions', $validated)
            ? $this->validatedCustomPermissionSlugs($validated['permissions'])
            : null;

        DB::transaction(function () use ($role, $validated, $slugs, $request) {
            $role->update(array_filter([
                'name' => $validated['name'] ?? null,
                'description' => $validated['description'] ?? null,
            ], fn ($value) => $value !== null));

            if ($slugs !== null) {
                $role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
            }

            StaffActivityLog::record($request->user(), 'role.updated', $role, 'Role diperbarui.', [
                'slug' => $role->slug,
                'permissions' => $slugs,
            ]);
        });

        $role->load('permissions')->loadCount('users');

        return $this->successResponse($this->transformRole($role, true), 'Role berhasil diperbarui.');
    }

    /**
     * Hapus custom role yang tidak dipakai staff.
     */
    public function destroy(Request $request, Role $role)
    {
        if ($role->is_system) {
            return $this->errorResponse('Role sistem tidak dapat dihapus.', 422);
        }

        if ($role->users()->exists()) {
            return $this->errorResponse('Role masih digunakan oleh staff. Pindahkan staff terlebih dahulu.', 422);
        }

        DB::transaction(function () use ($role, $request) {
            StaffActivityLog::record($request->user(), 'role.deleted', $role, 'Custom role dihapus.', [
                'slug' => $role->slug,
            ]);

            $role->delete();
        });

        return $this->successResponse(null, 'Role berhasil dihapus.');
    }

    /**
     * Validasi permission untuk custom role: hanya non-admin-only.
     *
     * @param  array<int, string>  $slugs
     * @return list<string>
     */
    protected function validatedCustomPermissionSlugs(array $slugs): array
    {
        $allowed = $this->accessService->assignablePermissionSlugs();
        $forbidden = array_values(array_diff($slugs, $allowed));

        if ($forbidden !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'Permission berikut tidak dapat diberikan ke custom role: '.implode(', ', $forbidden),
            ]);
        }

        return array_values(array_unique($slugs));
    }

    /**
     * Bentuk payload role.
     */
    protected function transformRole(Role $role, bool $withPermissions = false): array
    {
        $data = [
            'id' => $role->id,
            'slug' => $role->slug,
            'name' => $role->name,
            'description' => $role->description,
            'is_system' => (bool) $role->is_system,
            'is_admin' => (bool) $role->is_admin,
            'users_count' => $role->users_count ?? $role->users()->count(),
            'permissions_count' => $role->permissions_count ?? $role->permissions()->count(),
        ];

        if ($withPermissions) {
            $data['permissions'] = $role->permissions->map(fn (Permission $p) => [
                'id' => $p->id,
                'slug' => $p->slug,
                'name' => $p->name,
                'module' => $p->module,
                'is_admin_only' => (bool) $p->is_admin_only,
            ])->values();
        }

        return $data;
    }
}
