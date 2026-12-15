<?php

namespace App\Models;

use App\Support\MemberIdentity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Member extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_PENDING = 'pending';

    /** Masa keanggotaan berakhir; akun tetap bisa login sebagai guest. */
    public const STATUS_EXPIRED = 'expired';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'membership_type_id',
        'member_id',
        'account_type',
        'name',
        'email',
        'google_id',
        'password',
        'phone',
        'address',
        'type',
        'status',
        'is_blocked_by_fine',
        'photo',
        'identity_card',
        'nik',
        'identity_type',
        'identity_number',
        'date_of_birth',
        'gender',
        'province_code',
        'province_name',
        'city_code',
        'city_name',
        'district_code',
        'district_name',
        'village_code',
        'village_name',
        'postal_code',
        'membership_expires_at',
        'identity_verified_at',
        'identity_verified_by',
        'identity_verification_method',
        'identity_checked_type',
        'institutional_type',
        'institutional_number',
        'nisn',
        'institution_name',
        'membership_contact_email',
        'membership_requested_at',
        'membership_rejection_reason',
        'fines',
        'fcm_token',
        'device_type',
        'fcm_token_updated_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
        'fcm_token',
    ];

    /**
     * NIK tersamar selalu tersedia agar UI tetap bisa menampilkan identitas
     * tanpa membuka nomor lengkap.
     *
     * @var list<string>
     */
    protected $appends = ['nik_masked'];

    /**
     * NIK penuh hanya dikirim ke pemegang izin `members.identity.view`.
     *
     * Disaring di titik serialisasi agar semua endpoint (daftar, detail,
     * pencarian, relasi sirkulasi) ikut aman tanpa perlu diingat satu per satu.
     */
    public function toArray(): array
    {
        $data = parent::toArray();

        if (! $this->viewerCanSeeNik()) {
            unset($data['nik']);
        }

        return $data;
    }

    /**
     * NIK tersamar untuk ditampilkan.
     */
    public function getNikMaskedAttribute(): ?string
    {
        return MemberIdentity::maskNik($this->attributes['nik'] ?? null);
    }

    /**
     * Apakah pengguna yang sedang meminta berhak melihat NIK lengkap.
     */
    protected function viewerCanSeeNik(): bool
    {
        $user = request()?->user();

        return $user instanceof User && $user->hasPermission('members.identity.view');
    }

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'fines' => 'integer',
            'date_of_birth' => 'date',
            'membership_expires_at' => 'date',
            'identity_verified_at' => 'datetime',
            'is_blocked_by_fine' => 'boolean',
            'fcm_token_updated_at' => 'datetime',
            'membership_requested_at' => 'datetime',
        ];
    }

    /**
     * Get the central user entity that owns this member profile
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the configured membership type and loan policies
     */
    public function membershipType()
    {
        return $this->belongsTo(MembershipType::class, 'membership_type_id');
    }

    /**
     * Check whether account can use member-only features
     */
    public function canUseMemberFeatures(): bool
    {
        // Tester hanya boleh memakai fitur member di non-produksi (F-03).
        if ($this->user && $this->user->isTester() && User::testerEnabled()) {
            return true;
        }

        // Check central user role if user relation exists, or fallback to account_type
        $roleCheck = $this->user ? $this->user->role === 'member' : ($this->account_type === 'member');

        return $roleCheck
            && $this->status === 'active'
            && ! empty($this->member_id)
            && ! empty($this->type);
    }

    /**
     * Apakah masa keanggotaan sudah berakhir (R6).
     */
    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    /**
     * Check whether account is currently requesting membership
     */
    public function isMembershipPending(): bool
    {
        return ($this->account_type === 'member' || ($this->user && $this->user->role === 'guest'))
            && $this->status === 'pending';
    }

    /**
     * Get borrowings for this member
     */
    public function borrowings()
    {
        return $this->hasMany(Borrowing::class);
    }

    /**
     * Get extension requests for this member
     */
    public function extensionRequests()
    {
        return $this->hasMany(ExtensionRequest::class);
    }

    /**
     * Get notifications for this member
     */
    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    /**
     * Get favorite books for this member
     */
    public function favorites()
    {
        return $this->hasMany(BookFavorite::class);
    }

    /**
     * Get structured fine cases for this member
     */
    public function fineCases()
    {
        return $this->hasMany(FineCase::class);
    }

    /**
     * Get fine payment transactions for this member
     */
    public function fineTransactions()
    {
        return $this->hasMany(FineTransaction::class);
    }

    /**
     * Get active borrowings count
     */
    public function getActiveBorrowingsCountAttribute(): int
    {
        return $this->borrowings()
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->count();
    }

    /**
     * Check if member has overdue books
     *
     * Klause OR dibungkus grup agar tidak "bocor" ke query luar saat
     * accessor dipakai di dalam scope atau filter (BE-22).
     */
    public function getHasOverdueAttribute(): bool
    {
        return $this->borrowings()
            ->where(function ($query) {
                $query->where('status', 'overdue')
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'active')
                            ->where('due_date', '<', now()->toDateString());
                    });
            })
            ->exists();
    }

    /**
     * Scope for active members
     */
    public function scopeActive(\Illuminate\Database\Eloquent\Builder $query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for active member accounts only (approved memberships)
     */
    public function scopeApprovedMembers(\Illuminate\Database\Eloquent\Builder $query)
    {
        return $query->where('account_type', 'member')
            ->where('status', 'active')
            ->whereNotNull('member_id');
    }

    /**
     * Scope for guest accounts
     */
    public function scopeGuests(\Illuminate\Database\Eloquent\Builder $query)
    {
        return $query->where('account_type', 'guest');
    }

    /**
     * Scope for blocked members
     */
    public function scopeBlocked(\Illuminate\Database\Eloquent\Builder $query)
    {
        return $query->where('status', 'blocked');
    }

    /**
     * Scope for pending members
     */
    public function scopePending(\Illuminate\Database\Eloquent\Builder $query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Generate new member ID.
     *
     * MAX+1 murni rawan duplikat saat dua pendaftaran berjalan bersamaan
     * (BE-12). Ditambahkan retry dengan backoff acak; pemanggil tetap
     * sebaiknya berada di dalam lock saat menulis.
     */
    public static function generateMemberId(): string
    {
        return 'M'.str_pad((string) self::nextMemberNumber(), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Nomor urut anggota berikutnya, portable antar-driver.
     */
    private static function nextMemberNumber(): int
    {
        $max = 0;

        // Ambil hanya kolom member_id lalu hitung di PHP agar tidak
        // bergantung pada SUBSTRING/CAST yang berbeda antar-database.
        self::whereNotNull('member_id')
            ->select('member_id')
            ->orderBy('id')
            ->chunk(500, function ($rows) use (&$max) {
                foreach ($rows as $row) {
                    $numeric = (int) substr((string) $row->member_id, 1);
                    if ($numeric > $max) {
                        $max = $numeric;
                    }
                }
            });

        return $max + 1;
    }

    /**
     * Buat anggota dengan nomor unik, mencoba ulang bila bentrok.
     *
     * @param  array<string,mixed>  $attributes
     */
    public static function createWithGeneratedId(array $attributes, int $attempts = 5): self
    {
        $lastException = null;

        for ($i = 0; $i < $attempts; $i++) {
            try {
                return self::create($attributes + ['member_id' => self::generateMemberId()]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                $lastException = $e;
                usleep(random_int(10_000, 50_000));
            }
        }

        throw $lastException ?? new \RuntimeException('Gagal membuat nomor anggota unik.');
    }

    /**
     * Get max books allowed based on member type
     */
    public function getMaxBooksAllowed(): int
    {
        if ($this->membershipType) {
            return (int) $this->membershipType->max_books;
        }

        return match ($this->type) {
            'Siswa' => 2,
            'Mahasiswa' => 3,
            'Dosen' => 5,
            'Umum' => 2,
            default => 2,
        };
    }

    /**
     * Get borrow duration in days based on member type
     */
    public function getBorrowDuration(): int
    {
        if ($this->membershipType) {
            return (int) $this->membershipType->loan_duration_days;
        }

        return match ($this->type) {
            'Siswa' => 7,
            'Mahasiswa' => 14,
            'Dosen' => 30,
            'Umum' => 7,
            default => 7,
        };
    }

    /**
     * Get max renewals allowed based on member type
     */
    public function getMaxRenewals(): int
    {
        if ($this->membershipType) {
            return (int) $this->membershipType->max_renewals;
        }

        return match ($this->type) {
            'Mahasiswa' => 2,
            'Dosen' => 3,
            default => 1,
        };
    }

    /**
     * Get renewal duration in days based on member type
     */
    public function getRenewalDuration(): int
    {
        if ($this->membershipType) {
            return (int) $this->membershipType->renewal_duration_days;
        }

        return match ($this->type) {
            'Dosen' => 14,
            default => 7,
        };
    }

    /**
     * Get fine per day in rupiah based on member type
     */
    public function getFinePerDay(): int
    {
        if ($this->membershipType) {
            return (int) $this->membershipType->fine_per_day;
        }

        return 1000;
    }
}
