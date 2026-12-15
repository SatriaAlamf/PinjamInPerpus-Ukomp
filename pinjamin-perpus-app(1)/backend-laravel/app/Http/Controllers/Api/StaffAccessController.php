<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class StaffAccessController extends Controller
{
    use ApiResponse;

    /**
     * Access information of the currently authenticated staff account.
     */
    public function show(Request $request)
    {
        $user = $request->user();

        return $this->successResponse([
            'role' => $user->rbacRole ? [
                'id' => $user->rbacRole->id,
                'slug' => $user->rbacRole->slug,
                'name' => $user->rbacRole->name,
                'is_admin' => (bool) $user->rbacRole->is_admin,
            ] : null,
            'permissions' => $user->permissionSlugs(),
            'is_super_admin' => $user->isSuperAdmin(),
            'must_change_password' => (bool) $user->must_change_password,
            'status' => $user->status,
        ], 'Informasi akses berhasil diambil.');
    }
}
