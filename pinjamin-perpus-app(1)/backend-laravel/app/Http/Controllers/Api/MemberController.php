<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FineCase;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\MembershipType;
use App\Models\Notification;
use App\Models\TransactionAuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Fines\FineManagementService;
use App\Services\IdentityStorageService;
use App\Support\MemberIdentity;
use App\Support\MemberProfile;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly FineManagementService $fineManagement,
        private readonly IdentityStorageService $identityStorage,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Get all members with filters
     */
    public function index(Request $request)
    {
        $query = Member::query()
            ->where('account_type', 'member')
            ->with(['membershipType', 'user:id,name,email,role,status']);

        // Default: tampilkan anggota aktif, diblokir, dan kedaluwarsa.
        // Anggota kedaluwarsa tetap perlu terlihat agar bisa diperpanjang.
        if (! $request->has('status')) {
            $query->whereIn('status', ['active', 'blocked', 'expired']);
        }

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('member_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('institutional_number', 'like', "%{$search}%");
            });
        }

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Filter by type
        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        if ($request->has('membership_type_id')) {
            $query->where('membership_type_id', $request->membership_type_id);
        }

        // Filter members with fines
        if ($request->has('has_fines') && $request->has_fines) {
            $query->where('fines', '>', 0);
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 15);
        $members = $query->paginate($perPage);

        // Add computed attributes
        $members->getCollection()->transform(function ($member) {
            $data = array_merge($member->toArray(), [
                'active_borrowings_count' => $member->active_borrowings_count,
            ]);

            if ($member->identity_card) {
                $data['identity_card_url'] = url('/api/identities/'.basename($member->identity_card));
            } else {
                $data['identity_card_url'] = null;
            }

            return $data;
        });

        return $this->paginatedResponse($members);
    }

    /**
     * Store a new member (by staff).
     *
     * Mendukung dua mode:
     * - create_account = false (default sejak R7): mendaftarkan anggota TANPA
     *   akun (user_id null). Ini yang membuat pengunjung tanpa email tetap
     *   bisa menjadi anggota dan dilayani sepenuhnya oleh petugas. Akun
     *   aplikasi bersifat opsional dan bisa ditautkan kemudian.
     * - create_account = true: wajib email+password, sekaligus membuat akun
     *   login mobile untuk anggota tersebut.
     */
    public function store(Request $request)
    {
        $createAccount = $request->boolean('create_account', false);
        // Opsi "pakai akun existing": pemohon sudah punya akun (pernah login
        // dengan email), jadi petugas tidak perlu membuat akun baru dari nol.
        $useExistingAccount = $request->boolean('use_existing_account');

        // Normalisasi dulu: petugas sering mengetik NIK dengan spasi/titik.
        if ($request->filled('nik')) {
            $request->merge(['nik' => MemberIdentity::normalizeNik((string) $request->input('nik'))]);
        }

        if ($request->filled('identity_type')) {
            $request->merge([
                'identity_type' => MemberIdentity::normalizeIdentityType((string) $request->input('identity_type')),
            ]);
        }

        $validated = $request->validate(array_merge(MemberProfile::rules(), [
            'name' => 'required|string|max:255',
            'create_account' => 'sometimes|boolean',
            'email' => $useExistingAccount
                ? [
                    // Akun harus SUDAH ada; email member tetap harus unik.
                    'required', 'email', 'max:255',
                    'exists:users,email', 'unique:members,email',
                ]
                : [
                    $createAccount ? 'required' : 'nullable',
                    'nullable', 'email', 'max:255',
                    'unique:members,email', 'unique:users,email',
                ],
            'password' => [
                ($createAccount && ! $useExistingAccount) ? 'required' : 'nullable',
                'nullable', 'string', 'min:8',
            ],
            'phone' => 'required|string|max:20',
            'address' => 'required|string',
            'membership_type_id' => 'nullable|exists:membership_types,id',
            'type' => 'nullable|string',
            'status' => 'sometimes|in:active,pending,blocked',
            'photo' => 'nullable|string',
            'identity_card' => 'nullable',
            // NIK hanya wajib bila dokumen yang diperiksa memang KTP/KIA.
            // Anggota dengan KTM/kartu pelajar/SIM/paspor tidak dipaksa
            // menyerahkan NIK (lihat MemberIdentity::requiresNik).
            'identity_type' => ['nullable', 'string', Rule::in(MemberIdentity::IDENTITY_TYPES)],
            'identity_number' => 'nullable|string|max:100',
            'nik' => array_merge(MemberIdentity::nikRules($request->input('identity_type')), ['unique:members,nik']),
            // D-NIK-1: nomor institusi + penandanya, wajib untuk non-Umum.
            'institutional_type' => ['nullable', 'string', Rule::in(MemberIdentity::INSTITUTIONAL_TYPES)],
            'institutional_number' => 'nullable|string|max:100',
            // D-NIK-4: NISN khusus Siswa, nama sekolah/universitas untuk
            // Siswa dan Mahasiswa.
            'nisn' => 'nullable|digits:'.MemberIdentity::NISN_LENGTH,
            'institution_name' => 'nullable|string|max:150',
        ]), [
            'nik.required' => 'NIK wajib diisi untuk identitas KTP/KIA.',
        ]);

        // Dokumen tanpa NIK tetap harus punya nomor identitas.
        MemberIdentity::assertIdentityDocument($validated);

        // Tipe anggota ditentukan sebelum validasi identitas karena kewajiban
        // NIS/NIM/NIP bergantung pada tipe.
        $membershipType = null;
        if (! empty($validated['membership_type_id'])) {
            $membershipType = MembershipType::find($validated['membership_type_id']);
        } elseif (! empty($validated['type'])) {
            $membershipType = MembershipType::where('name', $validated['type'])
                ->orWhere('code', strtoupper($validated['type']))
                ->first();
        }

        if (! $membershipType) {
            $membershipType = MembershipType::where('code', 'UMUM')->first()
                ?: MembershipType::first();
        }

        $memberType = $membershipType
            ? MemberIdentity::fromMembershipTypeName($membershipType->name, $membershipType->code)
            : MemberIdentity::fromMembershipTypeName($validated['type'] ?? null);

        // D-NIK-5: kategori Dosen sudah tidak ditawarkan.
        MemberIdentity::assertSelectableType($memberType);
        MemberIdentity::assertInstitutionalNumber($validated, $memberType);
        MemberIdentity::assertSchoolFields($validated, $memberType);

        return DB::transaction(function () use ($request, $validated, $createAccount, $useExistingAccount, $membershipType, $memberType) {
            $status = $validated['status'] ?? 'active';

            // 1. Akun login hanya dibuat bila diminta. Anggota tanpa akun
            //    tetap sah: user_id null, dilayani sepenuhnya oleh staf.
            //    Bila use_existing_account, Member ditautkan ke akun yang
            //    sudah ada tanpa membuat User baru.
            $user = null;
            if ($useExistingAccount) {
                $user = User::where('email', $validated['email'])->first();

                // F-02: akun staf tidak boleh diturunkan/dipakai sebagai member.
                if ($user->hasStaffDomainRole()) {
                    return $this->errorResponse(
                        'Akun dengan email tersebut adalah akun staf dan tidak dapat didaftarkan sebagai anggota.',
                        422
                    );
                }

                $existingMember = Member::where('user_id', $user->id)->first();
                if ($existingMember) {
                    return $this->errorResponse(
                        'Akun ini sudah terdaftar sebagai anggota ('.$existingMember->member_id.').',
                        422
                    );
                }
            } elseif ($createAccount) {
                $user = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'phone' => $validated['phone'],
                    'role' => 'member',
                    'status' => $status === 'blocked' ? 'blocked' : 'active',
                    'photo' => $validated['photo'] ?? null,
                    'email_verified_at' => now(),
                ]);
            }

            // 2. Handle Identity card / webcam capture
            $identityPath = null;
            if ($request->hasFile('identity_card')) {
                $identityPath = $this->identityStorage->storeIdentity(
                    $request->file('identity_card'),
                    $user?->id ?? 0
                );
            } elseif ($request->filled('identity_card') && is_string($request->identity_card)) {
                $identityPath = $this->identityStorage->storeIdentity(
                    $request->identity_card,
                    $user?->id ?? 0
                );
            }

            // 3. Create Member domain entity
            $member = Member::createWithGeneratedId([
                'user_id' => $user?->id,
                'membership_type_id' => $membershipType?->id,
                'account_type' => 'member',
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'password' => $user?->password,
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'type' => $memberType,
                'status' => $status,
                'photo' => $validated['photo'] ?? null,
                'identity_card' => $identityPath,
                'nik' => $validated['nik'] ?? null,
                'identity_type' => $validated['identity_type'] ?? null,
                'identity_number' => $validated['identity_number'] ?? null,
                'institutional_type' => $validated['institutional_type']
                    ?? MemberIdentity::defaultType($memberType),
                'institutional_number' => $validated['institutional_number'] ?? null,
                // D-NIK-4: hanya relevan untuk Siswa/Mahasiswa.
                'nisn' => $validated['nisn'] ?? null,
                'institution_name' => $validated['institution_name'] ?? null,
            ] + MemberProfile::attributes($validated));

            // Send welcome notification if active
            if ($member->status === 'active') {
                Notification::createForMember(
                    $member->id,
                    'Selamat Datang!',
                    'Akun Anda telah berhasil didaftarkan oleh petugas perpustakaan. Nomor Anggota Anda adalah '.$member->member_id.'.',
                    'general',
                    ['member_id' => $member->member_id, 'membership_type' => $member->type]
                );
            }

            $this->audit->log(
                action: 'member.created',
                subject: $member,
                after: [
                    'member_id' => $member->member_id,
                    'name' => $member->name,
                    'status' => $member->status,
                    'has_account' => $user !== null,
                ],
                notes: $createAccount ? null : 'Anggota didaftarkan tanpa akun',
            );

            $member->load(['membershipType', 'user']);

            $responsePayload = $member->toArray();
            $responsePayload['has_account'] = $user !== null;
            if ($member->identity_card) {
                $responsePayload['identity_card_url'] = url('/api/identities/'.basename($member->identity_card));
            }

            return $this->createdResponse($responsePayload, 'Anggota berhasil ditambahkan');
        });
    }

    /**
     * Pencarian anggota cepat untuk meja layanan.
     */
    public function search(Request $request)
    {
        $request->validate([
            'q' => 'required|string|min:1|max:100',
            'limit' => 'sometimes|integer|min:1|max:50',
        ]);

        $term = trim((string) $request->q);
        $limit = (int) $request->get('limit', 15);

        $members = Member::query()
            ->where('account_type', 'member')
            ->where(function ($query) use ($term) {
                $query->where('name', 'like', "%{$term}%")
                    ->orWhere('member_id', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    // Petugas sering mencari berdasarkan NIK atau NIS/NIM/NIP.
                    ->orWhere('nik', 'like', "%{$term}%")
                    ->orWhere('institutional_number', 'like', "%{$term}%");
            })
            ->with(['membershipType:id,name,code'])
            ->orderByRaw('CASE WHEN member_id = ? THEN 0 ELSE 1 END', [$term])
            ->orderBy('name')
            ->limit($limit)
            ->get();

        $results = $members->map(function (Member $member) {
            return [
                'id' => $member->id,
                'member_id' => $member->member_id,
                'name' => $member->name,
                'phone' => $member->phone,
                'email' => $member->email,
                'status' => $member->status,
                'type' => $member->type,
                'membership_type' => $member->membershipType?->name,
                'nik' => request()->user()?->canViewFullNik() ? $member->nik : null,
                'nik_masked' => $member->nik_masked,
                'institutional_type' => $member->institutional_type,
                'institutional_number' => $member->institutional_number,
                'nisn' => $member->nisn,
                'institution_name' => $member->institution_name,
                'has_account' => $member->user_id !== null,
                'blocked_by_fine' => (bool) $member->is_blocked_by_fine,
                'outstanding_fines' => (float) $member->fines,
                'active_loans' => $member->borrowings()
                    ->whereIn('status', ['pending', 'active', 'overdue', 'waiting_return'])
                    ->count(),
                'has_overdue' => $member->has_overdue,
            ];
        });

        return $this->successResponse([
            'query' => $term,
            'count' => $results->count(),
            'results' => $results,
        ], 'Hasil pencarian anggota');
    }

    /**
     * Cek apakah email sudah dipakai akun User yang ada (untuk opsi
     * "pakai akun existing" di form Tambah Member). Mengembalikan status
     * akun agar petugas tahu langsung apakah email bisa ditautkan.
     */
    public function lookupUser(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $user = User::where('email', $request->input('email'))
            ->select(['id', 'name', 'email', 'phone', 'role', 'status'])
            ->first();

        if (! $user) {
            return $this->successResponse([
                'found' => false,
                'can_link' => false,
                'reason' => 'Belum ada akun dengan email ini. Gunakan mode buat akun baru.',
            ]);
        }

        $member = Member::where('user_id', $user->id)->first();
        $isStaff = $user->hasStaffDomainRole();

        $reason = null;
        if ($isStaff) {
            $reason = 'Email ini dipakai akun staf dan tidak boleh dijadikan anggota.';
        } elseif ($member) {
            $reason = 'Akun ini sudah terdaftar sebagai anggota ('.$member->member_id.').';
        } elseif ($user->status === 'blocked') {
            $reason = 'Akun ini diblokir. Selesaikan dulu di Manajemen User.';
        }

        return $this->successResponse([
            'found' => true,
            'can_link' => $reason === null,
            'reason' => $reason,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'status' => $user->status,
            ],
        ], 'Akun ditemukan');
    }

    /**
     * Tautkan akun login ke anggota yang sebelumnya didaftarkan tanpa akun.
     */
    public function linkAccount(Request $request, Member $member)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255|unique:users,email|unique:members,email',
            'password' => 'required|string|min:8',
        ]);

        if ($member->user_id !== null) {
            return $this->errorResponse('Anggota ini sudah memiliki akun.', 422);
        }

        return DB::transaction(function () use ($validated, $member) {
            $locked = Member::whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($locked->user_id !== null) {
                return $this->errorResponse('Anggota ini sudah memiliki akun.', 422);
            }

            $user = User::create([
                'name' => $locked->name,
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'phone' => $locked->phone,
                'role' => 'member',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            $locked->update([
                'user_id' => $user->id,
                'email' => $validated['email'],
            ]);

            $this->audit->log(
                action: 'member.account_linked',
                subject: $locked,
                before: ['user_id' => null],
                after: ['user_id' => $user->id, 'email' => $validated['email']],
            );

            Notification::createForMember(
                $locked->id,
                'Akun Mobile Aktif',
                'Akun aplikasi Anda sudah aktif. Silakan login memakai email yang didaftarkan.',
                'general'
            );

            return $this->successResponse([
                'member' => $locked->fresh(['membershipType', 'user']),
            ], 'Akun berhasil ditautkan ke anggota');
        });
    }

    /**
     * Show a specific member
     */
    public function show(Member $member)
    {
        $member->loadCount([
            'borrowings as total_borrowings',
            'borrowings as active_borrowings' => function ($query) {
                $query->whereIn('status', ['active', 'pending', 'overdue']);
            },
            'borrowings as overdue_borrowings' => function ($query) {
                $query->where('status', 'overdue');
            },
        ]);

        $member->load(['membershipType', 'user']);

        $data = array_merge($member->toArray(), [
            'max_books_allowed' => $member->getMaxBooksAllowed(),
            'borrow_duration' => $member->getBorrowDuration(),
        ]);

        if ($member->identity_card) {
            $data['identity_card_url'] = url('/api/identities/'.basename($member->identity_card));
        } else {
            $data['identity_card_url'] = null;
        }

        return $this->successResponse($data);
    }

    /**
     * Update a member
     */
    public function update(Request $request, Member $member)
    {
        if ($request->filled('nik')) {
            $request->merge(['nik' => MemberIdentity::normalizeNik((string) $request->input('nik'))]);
        }

        if ($request->filled('identity_type')) {
            $request->merge([
                'identity_type' => MemberIdentity::normalizeIdentityType((string) $request->input('identity_type')),
            ]);
        }

        $validated = $request->validate(array_merge(MemberProfile::rules(), [
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:members,email,'.$member->id.'|unique:users,email,'.($member->user_id ?? 0),
            'phone' => 'sometimes|string|max:20',
            'address' => 'sometimes|string',
            'membership_type_id' => 'sometimes|nullable|exists:membership_types,id',
            'type' => 'sometimes|string',
            'photo' => 'sometimes|nullable|string',
            'identity_card' => 'sometimes|nullable',
            // Saat pembaruan NIK tetap opsional: data lama boleh dilengkapi
            // bertahap. Bila diisi, tetap wajib 16 digit dan unik.
            'nik' => 'sometimes|digits:16|unique:members,nik,'.$member->id,
            'identity_type' => ['sometimes', 'nullable', 'string', Rule::in(MemberIdentity::IDENTITY_TYPES)],
            'identity_number' => 'sometimes|nullable|string|max:100',
            'institutional_type' => ['sometimes', 'nullable', 'string', Rule::in(MemberIdentity::INSTITUTIONAL_TYPES)],
            'institutional_number' => 'sometimes|nullable|string|max:100',
            'nisn' => 'sometimes|nullable|digits:'.MemberIdentity::NISN_LENGTH,
            'institution_name' => 'sometimes|nullable|string|max:150',
        ]));

        return DB::transaction(function () use ($request, $member, $validated) {
            $membershipType = null;
            if (! empty($validated['membership_type_id'])) {
                $membershipType = MembershipType::find($validated['membership_type_id']);
            } elseif (! empty($validated['type'])) {
                $membershipType = MembershipType::where('name', $validated['type'])
                    ->orWhere('code', strtoupper($validated['type']))
                    ->first();
            }

            $identityPath = $member->identity_card;
            $targetUserId = $member->user_id ?: $member->id;

            if ($request->hasFile('identity_card')) {
                $identityPath = $this->identityStorage->storeIdentity($request->file('identity_card'), $targetUserId);
            } elseif ($request->filled('identity_card') && is_string($request->identity_card) && str_starts_with($request->identity_card, 'data:image')) {
                $identityPath = $this->identityStorage->storeIdentity($request->identity_card, $targetUserId);
            }

            $updateData = array_merge(
                $request->only(['name', 'email', 'phone', 'address', 'photo']),
                MemberProfile::attributes($validated)
            );

            // Tipe anggota hasil pemetaan kanonik; enum `members.type` hanya
            // menerima Siswa/Mahasiswa/Dosen/Umum, bukan nama membership type.
            $memberType = $member->type;
            if ($membershipType) {
                $memberType = MemberIdentity::fromMembershipTypeName($membershipType->name, $membershipType->code);
                $updateData['membership_type_id'] = $membershipType->id;
                $updateData['type'] = $memberType;
            } elseif (isset($validated['type'])) {
                $memberType = MemberIdentity::fromMembershipTypeName($validated['type']);
                $updateData['type'] = $memberType;
            }

            // Identitas: hanya divalidasi bila payload menyentuh tipe anggota
            // atau field identitas. Pembaruan nama saja tidak boleh dipaksa
            // mengisi NIK anggota lama.
            $touchesIdentity = $membershipType !== null
                || isset($validated['type'])
                || $request->has('institutional_number')
                || $request->has('institutional_type')
                || $request->has('nisn')
                || $request->has('institution_name')
                || $request->has('nik');

            if ($touchesIdentity) {
                // Kategori yang sudah ditutup hanya ditolak saat benar-benar
                // berubah, supaya baris lama masih bisa dirawat.
                if ($memberType !== $member->type) {
                    MemberIdentity::assertSelectableType($memberType);
                }

                MemberIdentity::assertInstitutionalNumber([
                    'institutional_type' => array_key_exists('institutional_type', $validated)
                        ? $validated['institutional_type']
                        : $member->institutional_type,
                    'institutional_number' => array_key_exists('institutional_number', $validated)
                        ? $validated['institutional_number']
                        : $member->institutional_number,
                ], $memberType);

                MemberIdentity::assertSchoolFields([
                    'nisn' => array_key_exists('nisn', $validated)
                        ? $validated['nisn']
                        : $member->nisn,
                    'institution_name' => array_key_exists('institution_name', $validated)
                        ? $validated['institution_name']
                        : $member->institution_name,
                ], $memberType);
            }

            if (array_key_exists('nik', $validated)) {
                $updateData['nik'] = $validated['nik'];
            }

            // Jenis dokumen & nomor identitas hanya diubah bila dikirim, agar
            // pembaruan alamat saja tidak menghapus data lama.
            foreach (['identity_type', 'identity_number'] as $identityField) {
                if (array_key_exists($identityField, $validated)) {
                    $updateData[$identityField] = $validated[$identityField];
                }
            }

            // Bila jenis dokumen berpindah ke KTP/KIA, NIK harus ada (nilai
            // lama boleh dipakai). Berlaku hanya saat identitas disentuh.
            if (array_key_exists('identity_type', $validated)) {
                MemberIdentity::assertIdentityDocument([
                    'identity_type' => $validated['identity_type'],
                    'identity_number' => $validated['identity_number']
                        ?? $member->identity_number,
                    'nik' => $validated['nik'] ?? $member->nik,
                ]);
            }

            if ($memberType !== $member->type) {
                // Ganti tipe anggota: nomor institusi lama tidak lagi berlaku.
                $updateData['institutional_type'] = MemberIdentity::defaultType($memberType);
                $updateData['institutional_number'] = $validated['institutional_number']
                    ?? null;
                // NISN dan nama institusi juga milik tipe lama.
                $updateData['nisn'] = $validated['nisn'] ?? null;
                $updateData['institution_name'] = $validated['institution_name'] ?? null;
            } else {
                if ($request->has('institutional_number') || $request->has('institutional_type')) {
                    $updateData['institutional_type'] = $validated['institutional_type']
                        ?? MemberIdentity::defaultType($memberType);
                    $updateData['institutional_number'] = $validated['institutional_number'] ?? null;
                }

                if (array_key_exists('nisn', $validated)) {
                    $updateData['nisn'] = $validated['nisn'];
                }

                if (array_key_exists('institution_name', $validated)) {
                    $updateData['institution_name'] = $validated['institution_name'];
                }
            }

            if ($identityPath !== $member->identity_card) {
                $updateData['identity_card'] = $identityPath;
            }

            $before = $this->auditSnapshot($member);

            $member->update($updateData);

            $after = $this->auditSnapshot($member->fresh());
            $changed = array_keys(array_filter(
                $after,
                fn ($value, $key) => ($before[$key] ?? null) !== $value,
                ARRAY_FILTER_USE_BOTH
            ));

            if ($changed !== []) {
                $this->audit->log(
                    action: 'member.updated',
                    subject: $member,
                    before: $before,
                    after: $after,
                    notes: 'Perubahan: '.implode(', ', $changed),
                );
            }

            if ($member->user) {
                $member->user->update($request->only(['name', 'email', 'phone', 'photo']));
            }

            $member->load(['membershipType', 'user']);

            $responsePayload = $member->toArray();
            if ($member->identity_card) {
                $responsePayload['identity_card_url'] = url('/api/identities/'.basename($member->identity_card));
            }

            return $this->successResponse($responsePayload, 'Data anggota berhasil diperbarui');
        });
    }

    /**
     * Kolom yang dicatat di audit log perubahan anggota.
     *
     * NIK sengaja tidak pernah disimpan utuh di log; snapshot menampilkan
     * versi tersamar saja (lihat auditSnapshot).
     *
     * @var list<string>
     */
    private const AUDIT_FIELDS = [
        'name', 'email', 'phone', 'address',
        'type', 'status', 'membership_type_id',
        'nik', 'identity_type', 'identity_number',
        'date_of_birth', 'gender',
        'province_code', 'city_code', 'district_code', 'village_code', 'postal_code',
        'institutional_type', 'institutional_number', 'nisn', 'institution_name',
        'membership_expires_at',
        'identity_verified_at', 'identity_verified_by',
        'identity_verification_method', 'identity_checked_type',
    ];

    /**
     * Snapshot anggota untuk audit log, dengan NIK tersamar.
     *
     * @return array<string,mixed>
     */
    private function auditSnapshot(Member $member): array
    {
        $snapshot = $member->only(self::AUDIT_FIELDS);

        if (array_key_exists('nik', $snapshot)) {
            $snapshot['nik'] = MemberIdentity::maskNik($snapshot['nik']);
        }

        return $snapshot;
    }

    /**
     * Catat verifikasi identitas fisik oleh petugas (R4).
     *
     * Yang disimpan hanya hasil pemeriksaan: jenis dokumen yang dilihat,
     * petugas, waktu, dan metodenya. Tidak ada foto dokumen (keputusan
     * revisi keanggotaan).
     */
    public function verifyIdentity(Request $request, Member $member)
    {
        // Terima "ktp"/"Kia" dari petugas, lalu validasi nilai kanoniknya.
        if ($request->filled('identity_checked_type')) {
            $request->merge([
                'identity_checked_type' => MemberIdentity::normalizeIdentityType((string) $request->input('identity_checked_type')),
            ]);
        }

        $validated = $request->validate([
            'identity_checked_type' => ['required', 'string', Rule::in(MemberIdentity::IDENTITY_TYPES)],
            'identity_verification_method' => [
                'nullable', 'string', Rule::in(MemberIdentity::VERIFICATION_METHODS),
            ],
            // R18: petugas harus menyatakan dokumen ASLI sudah diperiksa.
            'identity_check_confirmed' => 'required|accepted',
            'note' => 'nullable|string|max:255',
        ], [
            'identity_check_confirmed.required' => 'Konfirmasi bahwa dokumen asli sudah diperiksa wajib dicentang.',
            'identity_check_confirmed.accepted' => 'Konfirmasi bahwa dokumen asli sudah diperiksa wajib dicentang.',
        ]);

        $checkedType = $validated['identity_checked_type'];

        // Dokumen KTP/KIA diverifikasi terhadap NIK; dokumen lain terhadap
        // nomor dokumennya. Jangan biarkan petugas menandai "terverifikasi"
        // untuk nomor yang belum ada.
        if (MemberIdentity::requiresNik($checkedType) && blank($member->nik)) {
            return $this->errorResponse(
                'NIK anggota belum diisi. Lengkapi NIK sebelum memverifikasi KTP/KIA.',
                422
            );
        }

        MemberIdentity::assertIdentityDocument([
            'identity_type' => $checkedType,
            'identity_number' => $member->identity_number,
            'institutional_number' => $member->institutional_number,
            'nik' => $member->nik,
        ]);

        $before = $this->auditSnapshot($member);

        return DB::transaction(function () use ($request, $member, $validated, $checkedType, $before) {
            $member->update([
                'identity_checked_type' => $checkedType,
                'identity_verification_method' => $validated['identity_verification_method']
                    ?? MemberIdentity::VERIFICATION_METHODS[0],
                'identity_verified_at' => now(),
                'identity_verified_by' => $request->user()->id,
            ]);

            $after = $this->auditSnapshot($member->fresh());

            $this->audit->log(
                action: 'member.identity_verified',
                subject: $member,
                before: $before,
                after: $after,
                notes: $validated['note'] ?? null,
            );

            $member->load(['membershipType', 'user']);

            return $this->successResponse($member->toArray(), 'Verifikasi identitas berhasil dicatat');
        });
    }

    /**
     * Riwayat perubahan & verifikasi anggota (R22).
     *
     * Sumber: transaction_audit_logs dengan subject Member. NIK di snapshot
     * sudah tersamar sejak ditulis, jadi aman ditampilkan.
     */
    public function auditLogs(Member $member)
    {
        $logs = TransactionAuditLog::query()
            ->where('subject_type', 'Member')
            ->where('subject_id', $member->id)
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $actorIds = $logs->pluck('actor_id')->filter()->unique()->values();
        $actorNames = User::whereIn('id', $actorIds)->pluck('name', 'id');

        $items = $logs->map(function (TransactionAuditLog $log) use ($actorNames) {
            $before = $log->before ?? [];
            $after = $log->after ?? [];
            $changed = [];

            foreach ($after as $key => $value) {
                if (($before[$key] ?? null) !== $value) {
                    $changed[] = $key;
                }
            }

            return [
                'id' => $log->id,
                'action' => $log->action,
                'channel' => $log->channel,
                'actor_type' => $log->actor_type,
                'actor_name' => $log->actor_id ? ($actorNames[$log->actor_id] ?? null) : null,
                'notes' => $log->notes,
                'changed_fields' => $changed,
                'created_at' => $log->created_at?->toIso8601String(),
            ];
        });

        return $this->successResponse([
            'member_id' => $member->id,
            'logs' => $items,
        ], 'Riwayat anggota berhasil diambil');
    }

    /**
     * Delete a member
     */
    public function destroy(Member $member)
    {
        // Check if member has active borrowings
        $activeBorrowings = $member->borrowings()
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->count();

        if ($activeBorrowings > 0) {
            return $this->errorResponse('Tidak dapat menghapus anggota yang masih memiliki peminjaman aktif', 422);
        }

        // Check if member has unpaid fines
        if ($member->fines > 0) {
            return $this->errorResponse('Tidak dapat menghapus anggota yang masih memiliki denda belum dibayar', 422);
        }

        DB::transaction(function () use ($member) {
            $user = $member->user;
            if ($member->identity_card) {
                $this->identityStorage->deleteIdentity($member->identity_card);
            }
            $member->delete();
            if ($user && $user->role === 'member') {
                $user->delete();
            }
        });

        return $this->successResponse(null, 'Anggota berhasil dihapus');
    }

    /**
     * Toggle member status (activate/block)
     */
    public function toggleStatus(Request $request, Member $member)
    {
        $request->validate([
            'status' => 'required|in:active,blocked',
            'reason' => 'nullable|string',
        ]);

        $oldStatus = $member->status;
        $member->update(['status' => $request->status]);

        if ($member->user) {
            $member->user->update(['status' => $request->status]);
        }

        // Send notification
        if ($request->status === 'active' && $oldStatus !== 'active') {
            Notification::createForMember(
                $member->id,
                'Akun Diaktifkan',
                'Akun Anda telah diaktifkan. Sekarang Anda dapat menggunakan layanan perpustakaan.',
                'general'
            );
        } elseif ($request->status === 'blocked') {
            $message = 'Akun Anda telah diblokir.';
            if ($request->reason) {
                $message .= ' Alasan: '.$request->reason;
            }
            Notification::createForMember(
                $member->id,
                'Akun Diblokir',
                $message,
                'warning'
            );
        }

        return $this->successResponse($member, 'Status anggota berhasil diperbarui');
    }

    /**
     * Approve pending registration
     */
    public function approve(Member $member)
    {
        if ($member->account_type !== 'member') {
            return $this->errorResponse('Akun ini belum mengajukan menjadi member', 422);
        }

        if ($member->status !== 'pending') {
            return $this->errorResponse('Hanya anggota dengan status pending yang dapat disetujui', 422);
        }

        DB::transaction(function () use ($member) {
            $member->update([
                'status' => 'active',
                'member_id' => $member->member_id ?: Member::generateMemberId(),
                'membership_rejection_reason' => null,
            ]);

            if ($member->user) {
                // Jangan turunkan akun staff menjadi member (F-02).
                $member->user->update([
                    'role' => $member->user->hasStaffDomainRole() ? $member->user->role : 'member',
                    'status' => 'active',
                ]);
            }

            // Synchronize corresponding MembershipApplication if exists
            MembershipApplication::where('user_id', $member->user_id)
                ->whereIn('status', ['pending', 'under_review', 'revision_required'])
                ->update([
                    'status' => 'approved',
                    'reviewed_by' => request()->user()?->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => null,
                ]);

            // Send notification
            Notification::createForMember(
                $member->id,
                'Pendaftaran Disetujui',
                'Selamat! Pendaftaran Anda telah disetujui. Sekarang Anda dapat menggunakan layanan perpustakaan.',
                'general',
                ['member_id' => $member->member_id]
            );
        });

        $member->load(['membershipType', 'user']);

        return $this->successResponse($member, 'Pendaftaran anggota berhasil disetujui');
    }

    /**
     * Reject pending registration
     */
    public function reject(Request $request, Member $member)
    {
        if ($member->account_type !== 'member') {
            return $this->errorResponse('Akun ini belum mengajukan menjadi member', 422);
        }

        if ($member->status !== 'pending') {
            return $this->errorResponse('Hanya anggota dengan status pending yang dapat ditolak', 422);
        }

        $request->validate([
            'reason' => 'required|string',
        ]);

        DB::transaction(function () use ($member, $request) {
            $reason = (string) $request->reason;

            // Send notification before status change
            Notification::createForMember(
                $member->id,
                'Pendaftaran Ditolak',
                'Maaf, pendaftaran Anda ditolak. Alasan: '.$reason,
                'warning'
            );

            $member->update([
                'status' => 'active',
                'account_type' => 'guest',
                'member_id' => null,
                'membership_rejection_reason' => $reason,
            ]);

            if ($member->user && ! $member->user->hasStaffDomainRole()) {
                $member->user->update(['role' => 'guest']);
            }

            // Synchronize corresponding MembershipApplication if exists
            MembershipApplication::where('user_id', $member->user_id)
                ->whereIn('status', ['pending', 'under_review', 'revision_required'])
                ->update([
                    'status' => 'rejected',
                    'rejection_reason' => $reason,
                    'reviewed_by' => request()->user()?->id,
                    'reviewed_at' => now(),
                ]);
        });

        return $this->successResponse(null, 'Pendaftaran anggota ditolak');
    }

    /**
     * Pay member fines
     */
    public function payFines(Request $request, Member $member)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'sometimes|string|max:60',
            'notes' => 'sometimes|string|max:255',
        ]);

        $this->fineManagement->syncMemberOutstandingFines($member);

        if ($request->amount > $member->fines) {
            return $this->errorResponse('Jumlah pembayaran melebihi total denda', 422);
        }

        $remaining = (int) $request->amount;
        $payments = [];

        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\FineCase> $openFineCases */
        $openFineCases = FineCase::where('member_id', $member->id)
            ->where('outstanding_amount', '>', 0)
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get();

        foreach ($openFineCases as $fineCase) {
            if ($remaining <= 0) {
                break;
            }

            $payAmount = min($remaining, $fineCase->outstanding_amount);
            $payments[] = $this->fineManagement->applyManualPayment(
                $fineCase,
                $payAmount,
                $request->get('payment_method', 'cash'),
                $request->user()->id,
                $request->get('notes')
            );

            $remaining -= $payAmount;
        }

        $member = $member->fresh();

        // Send notification
        Notification::createForMember(
            $member->id,
            'Pembayaran Denda',
            'Pembayaran denda sebesar Rp '.number_format($request->amount, 0, ',', '.').' berhasil. Sisa denda: Rp '.number_format($member->fines, 0, ',', '.'),
            'fine'
        );

        return $this->successResponse([
            'payments' => collect($payments)->map(fn ($tx) => $tx->load('processedByUser:id,name')),
            'member' => $member,
            'paid_amount' => $request->amount,
            'remaining_fines' => $member->fines,
        ], 'Pembayaran denda berhasil');
    }

    /**
     * Get member fine details: outstanding fines, borrowing fines, payment history
     */
    public function fineDetails(Request $request, Member $member)
    {
        $this->fineManagement->syncMemberOutstandingFines($member);

        $fineCases = FineCase::where('member_id', $member->id)
            ->with(['borrowing.book:id,title,author,cover', 'charges'])
            ->orderByDesc('issued_at')
            ->get()
            ->map(function ($fineCase) {
                return [
                    'id' => $fineCase->id,
                    'code' => $fineCase->code,
                    'book_title' => $fineCase->borrowing?->book?->title ?? 'Denda manual',
                    'book_author' => $fineCase->borrowing?->book?->author ?? '',
                    'borrow_date' => $fineCase->borrowing?->borrow_date?->format('Y-m-d'),
                    'return_date' => $fineCase->borrowing?->return_date?->format('Y-m-d'),
                    'fine' => $fineCase->subtotal_amount,
                    'outstanding' => $fineCase->outstanding_amount,
                    'book_condition' => $fineCase->borrowing?->book_condition,
                    'status' => $fineCase->status,
                    'charges' => $fineCase->charges,
                ];
            });

        // Payment history
        $payments = FineTransaction::where('member_id', $member->id)
            ->with('processedByUser:id,name')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'payment_code' => $payment->payment_code,
                    'amount' => $payment->paid_amount,
                    'payment_method' => $payment->method === 'manual' ? ($payment->manual_method ?? 'manual') : $payment->method,
                    'status' => $payment->status,
                    'notes' => $payment->notes,
                    'processed_by' => $payment->processedByUser->name ?? 'System',
                    'created_at' => $payment->created_at->format('Y-m-d H:i:s'),
                ];
            });

        $totalFinesCharged = (int) FineCase::where('member_id', $member->id)->sum('subtotal_amount');
        $totalFinesPaid = (int) FineTransaction::where('member_id', $member->id)->where('status', 'paid')->sum('paid_amount');

        return $this->successResponse([
            'member_id' => $member->id,
            'member_name' => $member->name,
            'outstanding_fines' => $member->fines,
            'total_fines_charged' => $totalFinesCharged,
            'total_fines_paid' => $totalFinesPaid,
            'borrowings_with_fines' => $fineCases,
            'payment_history' => $payments,
        ], 'Detail denda member');
    }

    /**
     * Get pending registrations
     */
    public function pending(Request $request)
    {
        $query = Member::pending()->where('account_type', 'member');

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 15);
        $members = $query->paginate($perPage);

        return $this->paginatedResponse($members);
    }

    /**
     * Get member borrowing history
     */
    public function borrowings(Request $request, Member $member)
    {
        $query = $member->borrowings()->with(['book:id,title,author,cover', 'bookCopy:id,copy_code']);

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 15);
        $borrowings = $query->paginate($perPage);

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Reset member password (by staff)
     */
    /**
     * Reset password anggota oleh petugas.
     *
     * Login anggota memverifikasi users.password, BUKAN members.password.
     * Versi lama hanya menulis members.password sehingga reset tidak
     * berefek apa pun (BE-26). Sekarang kredensial ditulis ke akun
     * users yang tertaut, dan anggota tanpa akun ditolak dengan jelas.
     */
    public function resetPassword(Request $request, Member $member)
    {
        $request->validate([
            'new_password' => 'required|string|min:8',
        ]);

        if ($member->user_id === null || $member->user === null) {
            return $this->errorResponse(
                'Anggota ini belum memiliki akun aplikasi. Tautkan akun terlebih dahulu.',
                422
            );
        }

        return DB::transaction(function () use ($request, $member) {
            $member->user->update([
                'password' => Hash::make($request->new_password),
            ]);

            // Jaga kolom legacy tetap sinkron agar tidak menyesatkan.
            $member->update([
                'password' => $member->user->password,
            ]);

            $this->audit->log(
                action: 'member.password_reset',
                subject: $member,
                after: ['user_id' => $member->user_id],
                notes: 'Password direset oleh petugas',
            );

            Notification::createForMember(
                $member->id,
                'Password Direset',
                'Password Anda telah direset oleh petugas. Silakan login dengan password baru.',
                'general'
            );

            return $this->successResponse(null, 'Password anggota berhasil direset');
        });
    }
}
