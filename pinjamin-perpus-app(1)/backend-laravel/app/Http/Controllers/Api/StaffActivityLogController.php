<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StaffActivityLog;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class StaffActivityLogController extends Controller
{
    use ApiResponse;

    /**
     * Daftar log aktivitas administratif (read-only).
     */
    public function index(Request $request)
    {
        $query = StaffActivityLog::with('actor:id,name,email')->latest('id');

        if ($action = $request->query('action')) {
            $query->where('action', $action);
        }

        if ($actorId = $request->query('actor_user_id')) {
            $query->where('actor_user_id', $actorId);
        }

        if ($subjectId = $request->query('subject_id')) {
            $query->where('subject_id', $subjectId);
        }

        $perPage = min((int) $request->query('per_page', 20), 100);

        return $this->paginatedResponse($query->paginate($perPage), 'Log aktivitas berhasil diambil.');
    }

    /**
     * Riwayat aktivitas satu staff.
     */
    public function forStaff(Request $request, int $userId)
    {
        $perPage = min((int) $request->query('per_page', 20), 100);

        $logs = StaffActivityLog::with('actor:id,name,email')
            ->where(function ($q) use ($userId) {
                $q->where('subject_id', $userId)->where('subject_type', \App\Models\User::class);
            })
            ->orWhere('actor_user_id', $userId)
            ->latest('id')
            ->paginate($perPage);

        return $this->paginatedResponse($logs, 'Riwayat aktivitas staff berhasil diambil.');
    }

    /**
     * Detail log.
     */
    public function show(StaffActivityLog $log)
    {
        $log->load('actor:id,name,email');

        return $this->successResponse($log, 'Detail log berhasil diambil.');
    }
}
