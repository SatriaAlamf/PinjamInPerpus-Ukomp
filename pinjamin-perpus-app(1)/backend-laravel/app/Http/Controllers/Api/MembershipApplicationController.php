<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\MembershipType;
use App\Models\Notification;
use App\Models\User;
use App\Services\IdentityStorageService;
use App\Support\MemberIdentity;
use App\Support\MemberProfile;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class MembershipApplicationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly IdentityStorageService $identityStorage
    ) {}

    /**
     * Submit a new membership application (User/Guest)
     */
    public function apply(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            $user = User::find($user->id);
        }

        // Akun staff tidak boleh mengajukan keanggotaan mobile (pemisahan domain).
        if ($user->hasStaffDomainRole()) {
            return $this->errorResponse('Akun staf tidak dapat mengajukan keanggotaan mobile.', 403);
        }

        // Check if user is already an active member. Anggota yang masa
        // berlakunya sudah lewat (R6) justru HARUS bisa mengajukan lagi,
        // jadi pengecekan memakai status baris members, bukan role akun.
        $member = Member::where('user_id', $user->id)->first();
        if ($member && $member->canUseMemberFeatures()) {
            return $this->errorResponse('Akun Anda sudah terdaftar sebagai anggota perpustakaan aktif.', 422);
        }

        // Check if there is an existing pending or under review application
        $pendingApp = MembershipApplication::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'under_review'])
            ->first();

        if ($pendingApp) {
            return $this->errorResponse('Pengajuan keanggotaan Anda sebelumnya sedang diproses oleh staf perpustakaan.', 422);
        }

        // Normalisasi lebih dulu supaya NIK yang diketik dengan spasi/titik
        // tidak ditolak oleh aturan `digits:16` (sama seperti jalur staf).
        if ($request->filled('nik')) {
            $request->merge(['nik' => MemberIdentity::normalizeNik((string) $request->input('nik'))]);
        }

        if ($request->filled('identity_type')) {
            $request->merge([
                'identity_type' => MemberIdentity::normalizeIdentityType((string) $request->input('identity_type')),
            ]);
        }

        $validated = $request->validate(array_merge(MemberProfile::rules(), [
            'membership_type_id' => 'required|exists:membership_types,id',
            'full_name' => 'required|string|max:255',
            'phone' => ['required', 'string', 'max:20', 'regex:/^(08|\+62)\d{8,12}$/'],
            'address' => 'required|string|min:10',
            // NIK hanya wajib untuk KTP/KIA; dokumen lain memakai nomor pada
            // dokumennya sendiri (lihat MemberIdentity::assertIdentityDocument).
            'nik' => MemberIdentity::nikRules($request->input('identity_type')),
            'identity_type' => ['required', 'string', Rule::in(MemberIdentity::IDENTITY_TYPES)],
            // Nomor pada dokumen yang diperiksa petugas. Untuk tipe non-Umum,
            // pemohon mengisinya dengan NIS/NIM/NIP sehingga sekaligus menjadi
            // nomor institusi (lihat $institutionalType di bawah).
            'identity_number' => 'nullable|string|max:100',
            // Klien baru boleh mengirim nomor institusi secara eksplisit;
            // bila tidak, nilainya diturunkan dari identity_number.
            'institutional_type' => ['nullable', 'string', Rule::in(MemberIdentity::INSTITUTIONAL_TYPES)],
            'institutional_number' => 'nullable|string|max:100',
            // D-NIK-4: NISN untuk Siswa, nama sekolah/universitas untuk
            // Siswa dan Mahasiswa.
            'nisn' => 'nullable|digits:'.MemberIdentity::NISN_LENGTH,
            'institution_name' => 'nullable|string|max:150',
            'identity_photo' => 'nullable', // Can be file upload or base64 string
        ]), [
            'nik.required' => 'NIK wajib diisi untuk identitas KTP/KIA.',
        ]);

        // Dokumen tanpa NIK tetap harus punya nomor identitas.
        MemberIdentity::assertIdentityDocument($validated);

        $membershipType = MembershipType::findOrFail($validated['membership_type_id']);
        if (! $membershipType->is_active) {
            return $this->errorResponse('Tipe keanggotaan yang dipilih sedang tidak aktif.', 422);
        }

        $memberType = MemberIdentity::fromMembershipTypeName($membershipType->name, $membershipType->code);

        // D-NIK-5: kategori Dosen / Peneliti sudah tidak dibuka.
        if (! in_array($memberType, MemberIdentity::SELECTABLE_TYPES, true)) {
            return $this->errorResponse('Kategori keanggotaan tersebut sudah tidak tersedia.', 422);
        }

        $schoolError = $this->schoolFieldError($validated, $memberType);
        if ($schoolError !== null) {
            return $this->errorResponse($schoolError, 422);
        }

        $institutionalType = MemberIdentity::defaultType($memberType);

        if ($institutionalType !== null) {
            $submittedType = $validated['institutional_type'] ?? null;
            $submittedNumber = trim((string) ($validated['institutional_number'] ?? ''));

            if ($submittedType !== null && ! in_array($submittedType, MemberIdentity::allowedTypes($memberType), true)) {
                return $this->errorResponse(
                    sprintf(
                        'Jenis nomor untuk keanggotaan %s harus salah satu dari: %s.',
                        $membershipType->name,
                        implode(', ', MemberIdentity::allowedTypes($memberType))
                    ),
                    422
                );
            }

            if ($submittedType !== null) {
                $institutionalType = $submittedType;
            }

            $institutionalNumber = $submittedNumber !== ''
                ? $submittedNumber
                : trim((string) ($validated['identity_number'] ?? ''));
        } else {
            $institutionalNumber = null;
        }

        if ($institutionalType !== null && $institutionalNumber === '') {
            return $this->errorResponse(
                "Nomor {$institutionalType} wajib diisi untuk keanggotaan {$membershipType->name}.",
                422
            );
        }

        // D-NIK-3: satu NIK hanya boleh dipakai satu anggota. Periksa juga
        // pengajuan lain yang masih berjalan agar dua orang tidak mengklaim
        // NIK yang sama lalu gagal saat disetujui.
        $nik = $validated['nik'] ?? null;

        if ($nik !== null) {
            $nikTaken = Member::where('nik', $nik)->exists()
                || MembershipApplication::where('nik', $nik)
                    ->where('user_id', '!=', $user->id)
                    ->whereIn('status', ['pending', 'under_review', 'approved'])
                    ->exists();

            if ($nikTaken) {
                return $this->errorResponse('NIK sudah terdaftar pada anggota atau pengajuan lain.', 422);
            }
        }

        $profileFields = MemberProfile::attributes($validated);

        $photoPath = null;
        if ($request->hasFile('identity_photo')) {
            $request->validate([
                'identity_photo' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            ]);
            $photoPath = $this->identityStorage->storeIdentity($request->file('identity_photo'), $user->id);
        } elseif ($request->filled('identity_photo') && is_string($request->identity_photo)) {
            $photoPath = $this->identityStorage->storeIdentity($request->identity_photo, $user->id);
        }

        return DB::transaction(function () use ($user, $member, $membershipType, $validated, $photoPath, $institutionalType, $institutionalNumber, $memberType, $nik, $profileFields) {
            $application = MembershipApplication::create(array_merge([
                'user_id' => $user->id,
                'membership_type_id' => $membershipType->id,
                'full_name' => $validated['full_name'],
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'identity_type' => $validated['identity_type'],
                'identity_number' => $validated['identity_number'] ?? null,
                'nik' => $nik,
                'institutional_type' => $institutionalType,
                'institutional_number' => $institutionalNumber,
                'nisn' => $validated['nisn'] ?? null,
                'institution_name' => $validated['institution_name'] ?? null,
                'identity_photo_path' => $photoPath,
                'status' => 'pending',
            ], $profileFields));

            // Sync user phone and name
            $user->update([
                'name' => $validated['full_name'],
                'phone' => $validated['phone'],
            ]);

            // Update or create member profile in pending state for backwards compatibility
            $identityFields = array_merge([
                'nik' => $nik,
                'identity_type' => $validated['identity_type'],
                'identity_number' => $validated['identity_number'] ?? null,
                'institutional_type' => $institutionalType,
                'institutional_number' => $institutionalNumber,
                'nisn' => $validated['nisn'] ?? null,
                'institution_name' => $validated['institution_name'] ?? null,
            ], $profileFields);

            if ($member) {
                // Data identitas yang tidak dikirim tidak menimpa nilai lama
                // (mis. NIK yang sudah tersimpan saat pengajuan ulang).
                $member->update(array_merge([
                    'account_type' => 'member',
                    'status' => 'pending',
                    'membership_type_id' => $membershipType->id,
                    'type' => $memberType,
                    'phone' => $validated['phone'],
                    'address' => $validated['address'],
                    'identity_card' => $photoPath,
                    'membership_contact_email' => $user->email,
                    'membership_requested_at' => now(),
                    'membership_rejection_reason' => null,
                ], array_filter($identityFields, fn ($value) => $value !== null)));
            } else {
                Member::create(array_merge([
                    'user_id' => $user->id,
                    'account_type' => 'member',
                    'name' => $user->name,
                    'email' => $user->email,
                    'status' => 'pending',
                    'membership_type_id' => $membershipType->id,
                    'type' => $memberType,
                    'phone' => $validated['phone'],
                    'address' => $validated['address'],
                    'identity_card' => $photoPath,
                    'membership_contact_email' => $user->email,
                    'membership_requested_at' => now(),
                ], $identityFields));
            }

            $application->load('membershipType');

            return $this->createdResponse(
                $this->transformApplication($application),
                'Pengajuan keanggotaan perpustakaan berhasil dikirim. Menunggu verifikasi staf.'
            );
        });
    }

    /**
     * Get user's latest application and status
     */
    public function myApplication(Request $request): JsonResponse
    {
        $user = $request->user();
        $application = MembershipApplication::where('user_id', $user->id)
            ->with(['membershipType', 'reviewer:id,name'])
            ->latest()
            ->first();

        if (! $application) {
            return $this->successResponse(null, 'Belum ada pengajuan keanggotaan.');
        }

        return $this->successResponse(
            $this->transformApplication($application),
            'Status pengajuan keanggotaan berhasil diambil.'
        );
    }

    /**
     * Submit revision for an application requiring revision
     */
    public function revise(Request $request): JsonResponse
    {
        $user = $request->user();
        $application = MembershipApplication::where('user_id', $user->id)
            ->where('status', 'revision_required')
            ->latest()
            ->first();

        if (! $application) {
            return $this->errorResponse('Tidak ditemukan pengajuan yang memerlukan perbaikan.', 404);
        }

        if ($request->filled('nik')) {
            $request->merge(['nik' => MemberIdentity::normalizeNik((string) $request->input('nik'))]);
        }

        if ($request->filled('identity_type')) {
            $request->merge([
                'identity_type' => MemberIdentity::normalizeIdentityType((string) $request->input('identity_type')),
            ]);
        }

        $validated = $request->validate(array_merge(MemberProfile::rules(), [
            'membership_type_id' => 'sometimes|exists:membership_types,id',
            'full_name' => 'sometimes|string|max:255',
            'phone' => ['sometimes', 'string', 'max:20', 'regex:/^(08|\+62)\d{8,12}$/'],
            'address' => 'sometimes|string|min:10',
            'nik' => 'sometimes|digits:16',
            'identity_type' => ['sometimes', 'string', Rule::in(MemberIdentity::IDENTITY_TYPES)],
            'identity_number' => 'nullable|string|max:100',
            'nisn' => 'nullable|digits:'.MemberIdentity::NISN_LENGTH,
            'institution_name' => 'nullable|string|max:150',
            'identity_photo' => 'nullable',
        ]));

        // Jenis dokumen bisa berubah saat revisi, jadi aturan nomor identitas
        // dihitung ulang dari nilai baru dengan nilai lama sebagai cadangan.
        MemberIdentity::assertIdentityDocument([
            'identity_type' => $validated['identity_type'] ?? $application->identity_type,
            'identity_number' => $validated['identity_number'] ?? $application->identity_number,
            'nik' => $validated['nik'] ?? $application->nik,
        ]);

        // Tipe keanggotaan bisa berubah saat revisi, sehingga kewajiban
        // nomor institusi harus dihitung ulang.
        $membershipType = ! empty($validated['membership_type_id'])
            ? MembershipType::findOrFail($validated['membership_type_id'])
            : $application->membershipType;

        $memberType = MemberIdentity::fromMembershipTypeName(
            $membershipType?->name,
            $membershipType?->code
        );
        $institutionalType = MemberIdentity::defaultType($memberType);
        $institutionalNumber = $institutionalType !== null
            ? trim((string) ($validated['identity_number'] ?? $application->identity_number ?? ''))
            : null;

        if ($institutionalType !== null && $institutionalNumber === '') {
            return $this->errorResponse(
                "Nomor {$institutionalType} wajib diisi untuk keanggotaan {$membershipType->name}.",
                422
            );
        }

        // D-NIK-4: kolom sekolah dihitung ulang dari tipe hasil revisi,
        // dengan nilai lama sebagai cadangan bila tidak dikirim.
        $schoolError = $this->schoolFieldError([
            'nisn' => $validated['nisn'] ?? $application->nisn,
            'institution_name' => $validated['institution_name'] ?? $application->institution_name,
        ], $memberType);
        if ($schoolError !== null) {
            return $this->errorResponse($schoolError, 422);
        }

        if (! empty($validated['nik'])) {
            $nikTaken = Member::where('nik', $validated['nik'])->exists()
                || MembershipApplication::where('nik', $validated['nik'])
                    ->where('id', '!=', $application->id)
                    ->whereIn('status', ['pending', 'under_review', 'approved'])
                    ->exists();

            if ($nikTaken) {
                return $this->errorResponse('NIK sudah terdaftar pada anggota atau pengajuan lain.', 422);
            }
        }

        $photoPath = $application->identity_photo_path;
        if ($request->hasFile('identity_photo')) {
            $request->validate([
                'identity_photo' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            ]);
            $photoPath = $this->identityStorage->storeIdentity($request->file('identity_photo'), $user->id);
        } elseif ($request->filled('identity_photo') && is_string($request->identity_photo) && str_starts_with($request->identity_photo, 'data:image')) {
            $photoPath = $this->identityStorage->storeIdentity($request->identity_photo, $user->id);
        }

        $updateData = array_filter(array_merge([
            'membership_type_id' => $validated['membership_type_id'] ?? null,
            'full_name' => $validated['full_name'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
            'identity_type' => $validated['identity_type'] ?? null,
            'identity_number' => $validated['identity_number'] ?? null,
            'nik' => $validated['nik'] ?? null,
            'institutional_type' => $institutionalType,
            'institutional_number' => $institutionalNumber,
            'nisn' => $validated['nisn'] ?? $application->nisn,
            'institution_name' => $validated['institution_name'] ?? $application->institution_name,
            'identity_photo_path' => $photoPath,
            'status' => 'pending',
            'revision_notes' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ], MemberProfile::attributes($validated)), fn ($val) => ! is_null($val));

        $application->update($updateData);
        $application->load('membershipType');

        return $this->successResponse(
            $this->transformApplication($application),
            'Perbaikan berkas pengajuan berhasil dikirimkan kembali.'
        );
    }

    /**
     * Stream protected identity card photo (authorized staff or owner)
     */
    public function streamIdentityCard(Request $request, string $path): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $isStaff = method_exists($user, 'isAdmin') && $user->isAdmin();

        // Check if user is owner of this identity file
        if (! $isStaff) {
            $isOwner = MembershipApplication::where('user_id', $user->id)
                ->where('identity_photo_path', 'like', '%'.basename($path))
                ->exists();

            if (! $isOwner) {
                $isOwner = Member::where('user_id', $user->id)
                    ->where('identity_card', 'like', '%'.basename($path))
                    ->exists();
            }

            if (! $isOwner) {
                abort(403, 'Akses ke berkas identitas ditolak.');
            }
        }

        return $this->identityStorage->streamFile($path);
    }

    // =========================================================================
    // STAFF APPLICATION MANAGEMENT ENDPOINTS
    // =========================================================================

    /**
     * List all membership applications (staff only)
     */
    public function staffIndex(Request $request): JsonResponse
    {
        $query = MembershipApplication::with([
            'user:id,name,email,role,status',
            'membershipType',
            'reviewer:id,name',
        ]);

        // Filter status
        if ($request->has('status') && $request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Filter membership type
        if ($request->has('membership_type_id') && $request->filled('membership_type_id')) {
            $query->where('membership_type_id', $request->membership_type_id);
        }

        // Search
        if ($request->has('search') && $request->filled('search')) {
            $search = (string) $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('identity_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('email', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%");
                    });
            });
        }

        $query->orderBy('created_at', 'desc');

        $perPage = (int) $request->get('per_page', 15);
        $paginated = $query->paginate($perPage);

        $paginated->getCollection()->transform(function ($item) {
            return $this->transformApplication($item);
        });

        return $this->paginatedResponse($paginated);
    }

    /**
     * Show single membership application detail (staff only)
     */
    public function staffShow(MembershipApplication $application): JsonResponse
    {
        $application->load(['user', 'membershipType', 'reviewer:id,name']);

        return $this->successResponse(
            $this->transformApplication($application),
            'Detail pengajuan keanggotaan berhasil diambil.'
        );
    }

    /**
     * Review membership application: approve, reject, or request revision (staff only)
     *
     * R19: petugas boleh mengoreksi data pengajuan sebelum menyetujui. Koreksi
     * divalidasi dengan aturan yang sama seperti pengajuan (satu standar data),
     * lalu disimpan ke pengajuan sehingga alur persetujuan menyalinnya ke anggota.
     */
    public function staffReview(Request $request, MembershipApplication $application): JsonResponse
    {
        $staffUser = $request->user();

        // Normalisasi sebelum validasi (petugas sering mengetik NIK berpemisah).
        if ($request->filled('nik')) {
            $request->merge(['nik' => MemberIdentity::normalizeNik((string) $request->input('nik'))]);
        }

        if ($request->filled('identity_type')) {
            $request->merge([
                'identity_type' => MemberIdentity::normalizeIdentityType((string) $request->input('identity_type')),
            ]);
        }

        $validated = $request->validate(array_merge(MemberProfile::rules(), [
            'action' => 'required|in:approve,reject,revision',
            'rejection_reason' => 'required_if:action,reject|nullable|string|min:5|max:1000',
            'revision_notes' => 'required_if:action,revision|nullable|string|min:5|max:1000',

            // Koreksi data oleh petugas (semua opsional, hanya yang dikirim).
            'full_name' => 'sometimes|string|max:255',
            'phone' => ['sometimes', 'string', 'max:20', 'regex:/^(08|\+62)\d{8,12}$/'],
            'address' => 'sometimes|string|min:10',
            'membership_type_id' => 'sometimes|exists:membership_types,id',
            'identity_type' => ['sometimes', 'string', Rule::in(MemberIdentity::IDENTITY_TYPES)],
            'identity_number' => 'sometimes|nullable|string|max:100',
            'nik' => 'sometimes|nullable|digits:16',
            'institutional_type' => ['sometimes', 'nullable', 'string', Rule::in(MemberIdentity::INSTITUTIONAL_TYPES)],
            'institutional_number' => 'sometimes|nullable|string|max:100',
            'nisn' => 'sometimes|nullable|digits:'.MemberIdentity::NISN_LENGTH,
            'institution_name' => 'sometimes|nullable|string|max:150',
        ]));

        if (in_array($application->status, ['approved', 'rejected'], true)) {
            return $this->errorResponse('Pengajuan ini telah selesai diproses sebelumnya.', 422);
        }

        $action = $validated['action'];

        // Gabungkan koreksi dengan nilai pengajuan untuk divalidasi sebagai satu data.
        $corrected = array_merge(
            $application->only([
                'full_name', 'phone', 'address', 'membership_type_id',
                'identity_type', 'identity_number', 'nik', 'institutional_type',
                'institutional_number', 'nisn', 'institution_name',
            ]),
            MemberProfile::attributes($validated),
            array_filter(
                Arr::only($validated, [
                    'full_name', 'phone', 'address', 'membership_type_id',
                    'identity_type', 'identity_number', 'nik', 'institutional_type',
                    'institutional_number', 'nisn', 'institution_name',
                ]),
                fn ($value) => $value !== null
            )
        );

        $effectiveType = MembershipType::find($corrected['membership_type_id'] ?? null)
            ?? $application->membershipType;

        if (! $effectiveType) {
            return $this->errorResponse('Tipe keanggotaan pengajuan tidak ditemukan.', 422);
        }

        $effectiveMemberType = MemberIdentity::fromMembershipTypeName($effectiveType->name, $effectiveType->code);

        // Aturan identitas yang sama dengan jalur pengajuan.
        MemberIdentity::assertIdentityDocument($corrected);
        MemberIdentity::assertInstitutionalNumber($corrected, $effectiveMemberType);
        MemberIdentity::assertSchoolFields($corrected, $effectiveMemberType);

        // NIK baru tidak boleh dipakai anggota/pengajuan lain.
        $correctedNik = $corrected['nik'] ?? null;
        if ($correctedNik !== null && $correctedNik !== $application->nik) {
            $nikTaken = Member::where('nik', $correctedNik)->exists()
                || MembershipApplication::where('nik', $correctedNik)
                    ->where('id', '!=', $application->id)
                    ->whereIn('status', ['pending', 'under_review', 'approved'])
                    ->exists();

            if ($nikTaken) {
                return $this->errorResponse('NIK sudah terdaftar pada anggota atau pengajuan lain.', 422);
            }
        }

        $corrections = array_intersect_key($validated, array_flip([
            'full_name', 'phone', 'address', 'membership_type_id',
            'identity_type', 'identity_number', 'nik', 'institutional_type',
            'institutional_number', 'nisn', 'institution_name',
            ...MemberProfile::FIELDS,
        ]));

        return DB::transaction(function () use ($application, $staffUser, $action, $validated, $corrections) {
            $user = $application->user;

            if ($corrections !== []) {
                $application->update($corrections);
                $application->refresh();
            }

            $membershipType = $application->membershipType;

            if ($action === 'approve') {
                $application->update([
                    'status' => 'approved',
                    'reviewed_by' => $staffUser->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => null,
                    'revision_notes' => null,
                ]);

                // Update Central User. Akun staff tidak boleh diturunkan menjadi
                // member oleh alur membership (F-02).
                $user->update([
                    'role' => $user->hasStaffDomainRole() ? $user->role : 'member',
                    'name' => $application->full_name,
                    'phone' => $application->phone,
                ]);

                // Update or Create Member profile
                $member = Member::where('user_id', $user->id)->first();
                $memberId = $member?->member_id ?: Member::generateMemberId();

                // NIK dari pengajuan harus unik antar-anggota (D-NIK-3).
                // Diperiksa di sini agar pengajuan lama tanpa NIK tetap bisa
                // disetujui, dan bentrok dilaporkan sebagai 422, bukan 500.
                if ($application->nik !== null) {
                    $nikOwner = Member::where('nik', $application->nik)
                        ->when($member, fn ($q) => $q->where('id', '!=', $member->id))
                        ->exists();

                    if ($nikOwner) {
                        return $this->errorResponse(
                            'NIK pada pengajuan ini sudah dipakai anggota lain. Minta pemohon memperbaiki NIK.',
                            422
                        );
                    }
                }

                $memberType = MemberIdentity::fromMembershipTypeName($membershipType->name, $membershipType->code);
                $identityFields = array_merge([
                    'type' => $memberType,
                    // Nomor identitas pemohon ikut disalin; sebelumnya hilang
                    // tepat di titik ini sehingga nomor yang diketik anggota
                    // menguap setelah disetujui.
                    'nik' => $application->nik,
                    'identity_type' => $application->identity_type,
                    'identity_number' => $application->identity_number,
                    'institutional_type' => $application->institutional_type
                        ?? MemberIdentity::defaultType($memberType),
                    'institutional_number' => $application->institutional_number,
                    // D-NIK-4: NISN dan nama sekolah/universitas juga harus
                    // selamat melewati titik persetujuan.
                    'nisn' => $application->nisn,
                    'institution_name' => $application->institution_name,
                ], $application->only(MemberProfile::FIELDS));

                if ($member) {
                    // Nilai identitas yang tidak dikirim saat pengajuan ulang
                    // tidak boleh menghapus data lama (mis. NIK yang sudah ada).
                    $member->update(array_merge([
                        'member_id' => $memberId,
                        'account_type' => 'member',
                        'name' => $application->full_name,
                        'email' => $user->email,
                        'phone' => $application->phone,
                        'address' => $application->address,
                        'membership_type_id' => $membershipType->id,
                        'identity_card' => $application->identity_photo_path,
                        'status' => 'active',
                        'membership_rejection_reason' => null,
                    ], array_filter($identityFields, fn ($value) => $value !== null)));
                } else {
                    $member = Member::create(array_merge([
                        'user_id' => $user->id,
                        'member_id' => $memberId,
                        'account_type' => 'member',
                        'name' => $application->full_name,
                        'email' => $user->email,
                        'phone' => $application->phone,
                        'address' => $application->address,
                        'membership_type_id' => $membershipType->id,
                        'identity_card' => $application->identity_photo_path,
                        'status' => 'active',
                        'password' => $user->password,
                    ], $identityFields));
                }

                // R6: persetujuan mengaktifkan kembali anggota. Masa berlaku
                // baru belum ditetapkan kebijakannya, jadi masa berlaku lama
                // yang sudah lewat dikosongkan agar tidak langsung expired lagi
                // pada pemeriksaan berikutnya.
                if ($member->membership_expires_at !== null && $member->membership_expires_at->isPast()) {
                    $member->update(['membership_expires_at' => null]);
                }

                // Send notification
                Notification::createForMember(
                    $member->id,
                    'Keanggotaan Disetujui!',
                    'Selamat! Pengajuan Anda sebagai anggota perpustakaan ('.$membershipType->name.') telah disetujui dengan Nomor Anggota '.$memberId.'.',
                    'general',
                    ['member_id' => $memberId, 'membership_type' => $membershipType->name]
                );

                return $this->successResponse(
                    $this->transformApplication($application),
                    'Pengajuan keanggotaan berhasil disetujui. Anggota baru telah diaktifkan.'
                );
            }

            if ($action === 'reject') {
                $application->update([
                    'status' => 'rejected',
                    'rejection_reason' => $validated['rejection_reason'],
                    'reviewed_by' => $staffUser->id,
                    'reviewed_at' => now(),
                ]);

                $member = Member::where('user_id', $user->id)->first();
                if ($member) {
                    $member->update([
                        'status' => 'active',
                        'account_type' => 'guest',
                        'membership_rejection_reason' => $validated['rejection_reason'],
                    ]);

                    Notification::createForMember(
                        $member->id,
                        'Pengajuan Keanggotaan Ditolak',
                        'Mohon maaf, pengajuan keanggotaan Anda ditolak. Alasan: '.$validated['rejection_reason'],
                        'warning'
                    );
                }

                return $this->successResponse(
                    $this->transformApplication($application),
                    'Pengajuan keanggotaan berhasil ditolak.'
                );
            }

            if ($action === 'revision') {
                $application->update([
                    'status' => 'revision_required',
                    'revision_notes' => $validated['revision_notes'],
                    'reviewed_by' => $staffUser->id,
                    'reviewed_at' => now(),
                ]);

                $member = Member::where('user_id', $user->id)->first();
                if ($member) {
                    Notification::createForMember(
                        $member->id,
                        'Perbaikan Berkas Keanggotaan Diperlukan',
                        'Pengajuan keanggotaan Anda memerlukan perbaikan: '.$validated['revision_notes'],
                        'warning'
                    );
                }

                return $this->successResponse(
                    $this->transformApplication($application),
                    'Catatan perbaikan berhasil dikirimkan ke pemohon.'
                );
            }

            return $this->errorResponse('Aksi tidak valid.', 400);
        });
    }

    /**
     * Pesan kesalahan kolom sekolah/universitas, atau null bila lolos.
     *
     * Memakai aturan yang sama dengan jalur staf (MemberIdentity) tetapi
     * mengembalikan pesan, bukan melempar, karena endpoint pengajuan mobile
     * menjawab dengan errorResponse.
     *
     * @param  array<string,mixed>  $data
     */
    private function schoolFieldError(array $data, ?string $memberType): ?string
    {
        try {
            MemberIdentity::assertSchoolFields($data, $memberType);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }

        return null;
    }

    /**
     * Transform application item to include secure preview URL
     */
    private function transformApplication(MembershipApplication $application): array
    {
        $data = $application->toArray();

        // NIK adalah data pribadi: pemilik pengajuan boleh melihat miliknya
        // sendiri, staff hanya bila memegang izin `members.identity.view`.
        $viewer = request()?->user();
        $isOwner = $viewer !== null && (int) $viewer->id === (int) $application->user_id;

        if (! $isOwner && ! ($viewer instanceof User && $viewer->canViewFullNik())) {
            unset($data['nik']);
        }

        $data['nik_masked'] = MemberIdentity::maskNik($application->nik);

        if ($application->identity_photo_path) {
            $data['identity_photo_url'] = url('/api/identities/'.basename($application->identity_photo_path));
        } else {
            $data['identity_photo_url'] = null;
        }

        return $data;
    }
}
