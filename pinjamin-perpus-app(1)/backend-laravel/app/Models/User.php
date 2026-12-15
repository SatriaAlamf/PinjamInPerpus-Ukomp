<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'phone',
        'photo',
        'role',
        'role_id',
        'status',
        'email_verified_at',
        'must_change_password',
        'last_login_at',
        'created_by',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * NIK lengkap hanya untuk pemegang izin `members.identity.view`.
     */
    public function canViewFullNik(): bool
    {
        $user = request()?->user();

        return $user instanceof User && $user->hasPermission('members.identity.view');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * RBAC role of this account (null for mobile accounts).
     *
     * Sengaja tidak dinamai `role()` karena `users.role` masih ada sebagai
     * penanda domain legacy dan akan menutupi (shadow) relasi Eloquent.
     */
    public function rbacRole()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * Staff account that created this account.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * OTP codes associated with this user
     */
    public function otpCodes()
    {
        return $this->hasMany(OtpCode::class, 'user_id');
    }

    /**
     * Member domain profile (1:1)
     */
    public function member()
    {
        return $this->hasOne(Member::class, 'user_id');
    }

    /**
     * Guest domain profile (1:1)
     */
    public function guest()
    {
        return $this->hasOne(Guest::class, 'user_id');
    }

    /**
     * Admin/Staff domain profile (1:1)
     */
    public function adminProfile()
    {
        return $this->hasOne(Admin::class, 'user_id');
    }

    /**
     * Membership applications submitted by this user
     */
    public function membershipApplications()
    {
        return $this->hasMany(MembershipApplication::class, 'user_id');
    }

    /**
     * Latest membership application
     */
    public function latestMembershipApplication()
    {
        return $this->hasOne(MembershipApplication::class, 'user_id')->latestOfMany();
    }

    /**
     * Get borrowings processed by this staff user
     */
    public function processedBorrowings()
    {
        return $this->hasMany(Borrowing::class, 'processed_by');
    }

    /**
     * Get extension requests processed by this staff user
     */
    public function processedExtensionRequests()
    {
        return $this->hasMany(ExtensionRequest::class, 'processed_by');
    }

    /**
     * Check if user has a legacy staff domain role.
     *
     * `users.role` remains the domain marker. Tester only counts as staff
     * when the controlled non-production switch is enabled.
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'petugas', 'staff'], true);
    }

    /**
     * Check if user is a tester (can use all roles for testing)
     */
    public function isTester(): bool
    {
        return $this->role === 'tester';
    }

    /**
     * Account belongs to the staff domain (any legacy staff role).
     *
     * Dipakai untuk mencegah alur membership menimpa identitas domain staff.
     */
    public function hasStaffDomainRole(): bool
    {
        return in_array($this->role, ['admin', 'petugas', 'staff', 'tester'], true);
    }

    /**
     * Tester bypass is only available outside production.
     */
    public static function testerEnabled(): bool
    {
        return (bool) config('rbac.tester_enabled', false);
    }

    /**
     * Check if user is a library member
     */
    public function isMember(): bool
    {
        return $this->role === 'member' || ($this->isTester() && $this->testerEnabled());
    }

    /**
     * RBAC role slug, or null when the account has no role assigned.
     */
    public function roleSlug(): ?string
    {
        return $this->rbacRole?->slug;
    }

    /**
     * Super administrator bypasses all permission checks.
     */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->rbacRole?->is_admin;
    }

    /**
     * All permission slugs granted through the assigned role.
     *
     * @return list<string>
     */
    public function permissionSlugs(): array
    {
        if (! $this->isAdmin() || ! $this->rbacRole) {
            return [];
        }

        return $this->rbacRole->permissions->pluck('slug')->all();
    }

    /**
     * Check a single permission. Backend is the source of truth.
     */
    public function hasPermission(string $slug): bool
    {
        if (! $this->isAdmin() || $this->status !== 'active') {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->rbacRole?->permissions->contains('slug', $slug) ?? false;
    }

    /**
     * Check whether the user holds at least one of the given permissions.
     *
     * @param  array<int, string>  $slugs
     */
    public function hasAnyPermission(array $slugs): bool
    {
        foreach ($slugs as $slug) {
            if ($this->hasPermission($slug)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Staff account must have a valid RBAC role before using staff features.
     */
    public function hasRbacRole(): bool
    {
        return $this->role_id !== null && $this->rbacRole !== null;
    }

    /**
     * Check if user is a guest
     */
    public function isGuest(): bool
    {
        return $this->role === 'guest';
    }

    // ========================================================================
    // Social Reading (Phase 1)
    // ========================================================================

    /**
     * Identitas sosial 1:1 (dibuat lazy oleh ProfileService).
     */
    public function socialProfile()
    {
        return $this->hasOne(UserProfile::class);
    }

    public function privacySettings()
    {
        return $this->hasOne(UserPrivacySettings::class);
    }

    public function following()
    {
        return $this->belongsToMany(User::class, 'user_follows', 'follower_id', 'following_id');
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'user_follows', 'following_id', 'follower_id');
    }

    /**
     * Definisi tunggal "Active Member" (BR-02).
     *
     * Akun aktif + baris members aktif + member_id + membership_type_id.
     * Status blokir denda TIDAK dipakai di sini (BR-04).
     */
    public function hasActiveMembership(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        $member = $this->member;

        return $member !== null
            && $member->status === 'active'
            && ! empty($member->member_id)
            && ! empty($member->membership_type_id);
    }

    public function hasBlocked(User $other): bool
    {
        if ($this->id === $other->id) {
            return false;
        }

        return UserBlock::where('blocker_id', $this->id)
            ->where('blocked_id', $other->id)
            ->exists();
    }

    public function isBlockedBy(User $other): bool
    {
        return $other->hasBlocked($this);
    }

    public function isBlockedWith(User $other): bool
    {
        return $this->hasBlocked($other) || $this->isBlockedBy($other);
    }

    public function isMutedBy(?User $viewer): bool
    {
        if ($viewer === null || $viewer->id === $this->id) {
            return false;
        }

        return UserMute::where('muter_id', $viewer->id)
            ->where('muted_id', $this->id)
            ->exists();
    }
}
