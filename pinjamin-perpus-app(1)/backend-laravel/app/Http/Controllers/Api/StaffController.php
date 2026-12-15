<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssignStaffRoleRequest;
use App\Http\Requests\StoreStaffRequest;
use App\Http\Requests\UpdateStaffRequest;
use App\Http\Requests\UpdateStaffStatusRequest;
use App\Models\User;
use App\Services\StaffAccessService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StaffController extends Controller
{
    use ApiResponse;

    public function __construct(protected StaffAccessService $service) {}

    /**
     * Daftar staff internal.
     */
    public function index(Request $request)
    {
        $query = $this->service->staffQuery();

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($roleId = $request->query('role_id')) {
            $query->where('role_id', $roleId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min((int) $request->query('per_page', 15), 100);

        $staff = $query->orderBy('name')->paginate($perPage);

        $staff->getCollection()->transform(fn (User $user) => $this->transformStaff($user));

        return $this->paginatedResponse($staff, 'Daftar staff berhasil diambil.');
    }

    /**
     * Detail staff.
     */
    public function show(User $user)
    {
        $this->ensureStaffAccount($user);

        $user->load(['rbacRole', 'adminProfile', 'creator:id,name']);

        return $this->successResponse($this->transformStaff($user), 'Detail staff berhasil diambil.');
    }

    /**
     * Buat akun staff baru. Password sementara hanya dikembalikan sekali.
     */
    public function store(StoreStaffRequest $request)
    {
        $this->ensureStaffRole((int) $request->input('role_id'));

        $result = $this->service->createStaff($request->user(), $request->validated());
        $staff = $result['staff'];

        return $this->successResponse([
            'staff' => $this->transformStaff($staff),
            'temporary_password' => $result['temporary_password'],
        ], 'Akun staff berhasil dibuat. Password sementara hanya ditampilkan sekali.', 201);
    }

    /**
     * Ubah profil staff.
     */
    public function update(UpdateStaffRequest $request, User $user)
    {
        $this->ensureStaffAccount($user);

        $staff = $this->service->updateProfile($request->user(), $user, $request->validated());

        return $this->successResponse($this->transformStaff($staff), 'Profil staff berhasil diperbarui.');
    }

    /**
     * Ubah role staff.
     */
    public function assignRole(AssignStaffRoleRequest $request, User $user)
    {
        $this->ensureStaffAccount($user);
        $this->ensureStaffRole((int) $request->input('role_id'));

        $staff = $this->service->assignRole($request->user(), $user, (int) $request->input('role_id'));

        return $this->successResponse($this->transformStaff($staff), 'Role staff berhasil diubah.');
    }

    /**
     * Aktifkan / nonaktifkan staff.
     */
    public function updateStatus(UpdateStaffStatusRequest $request, User $user)
    {
        $this->ensureStaffAccount($user);

        $staff = $this->service->updateStatus($request->user(), $user, $request->input('status'));

        return $this->successResponse($this->transformStaff($staff), 'Status staff berhasil diperbarui.');
    }

    /**
     * Reset password staff ke password sementara baru.
     */
    public function resetPassword(Request $request, User $user)
    {
        $this->ensureStaffAccount($user);

        $result = $this->service->resetPassword($request->user(), $user);

        return $this->successResponse([
            'staff' => $this->transformStaff($result['staff']),
            'temporary_password' => $result['temporary_password'],
        ], 'Password staff berhasil direset. Password sementara hanya ditampilkan sekali.');
    }

    /**
     * Tolak akun mobile pada endpoint manajemen staff.
     */
    protected function ensureStaffAccount(User $user): void
    {
        $isStaff = $user->role_id !== null || in_array($user->role, ['admin', 'petugas', 'staff', 'tester'], true);

        if (! $isStaff) {
            abort(404, 'Akun staff tidak ditemukan.');
        }
    }

    /**
     * Role member/guest tidak boleh dipakai akun staff.
     */
    protected function ensureStaffRole(int $roleId): void
    {
        $role = \App\Models\Role::find($roleId);

        if (! $role) {
            throw ValidationException::withMessages(['role_id' => 'Role tidak ditemukan.']);
        }

        if (in_array($role->slug, ['member', 'guest'], true)) {
            throw ValidationException::withMessages(['role_id' => 'Role mobile tidak dapat diberikan ke akun staff.']);
        }
    }

    /**
     * Bentuk payload staff yang aman (tanpa password/token).
     */
    protected function transformStaff(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'photo' => $user->photo,
            'role' => $user->rbacRole ? [
                'id' => $user->rbacRole->id,
                'slug' => $user->rbacRole->slug,
                'name' => $user->rbacRole->name,
            ] : null,
            'status' => $user->status,
            'must_change_password' => (bool) $user->must_change_password,
            'last_login_at' => $user->last_login_at?->toISOString(),
            'created_at' => $user->created_at?->toISOString(),
            'created_by' => $user->created_by,
            'profile' => $user->adminProfile ? [
                'nip_nik' => $user->adminProfile->nip_nik,
                'department' => $user->adminProfile->department,
            ] : null,
        ];
    }
}
