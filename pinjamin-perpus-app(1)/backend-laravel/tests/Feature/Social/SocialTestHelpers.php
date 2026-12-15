<?php

namespace Tests\Feature\Social;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Social\ProfileService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait SocialTestHelpers
{
    protected function makeUser(string $role = 'guest', array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'User '.Str::upper(Str::random(5)),
            'email' => Str::lower(Str::random(10)).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ], $overrides));
    }

    protected function makeMemberUser(array $overrides = []): User
    {
        $user = $this->makeUser('member', $overrides);

        $type = MembershipType::firstOrCreate(
            ['code' => 'UMUM'],
            [
                'name' => 'Umum',
                'description' => 'Keanggotaan umum',
                'max_books' => 2,
                'loan_duration_days' => 7,
                'max_renewals' => 1,
                'renewal_duration_days' => 7,
                'fine_per_day' => 1000,
                'is_active' => true,
            ],
        );

        Member::create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'member_id' => 'M'.str_pad((string) $user->id, 5, '0', STR_PAD_LEFT),
            'account_type' => 'member',
            'name' => $user->name,
            'email' => 'member'.$user->id.'@perpus.test',
            'phone' => '08123456789',
            'type' => 'Umum',
            'status' => 'active',
        ]);

        return $user->fresh();
    }

    protected function usernameOf(User $user): string
    {
        return app(ProfileService::class)->ensureFor($user)->username;
    }

    protected function apiHeaders(User $user): array
    {
        // Laravel memoizes the resolved guard user across requests dalam satu test.
        // Reset agar token user berikutnya benar-benar dipakai.
        $this->app['auth']->forgetGuards();

        return [
            'Authorization' => 'Bearer '.$user->createToken('social-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    protected function ensureProfile(User $user, array $attributes = []): UserProfile
    {
        $profile = app(ProfileService::class)->ensureFor($user);

        if ($attributes !== []) {
            $profile->update($attributes);
            $profile->refresh();
        }

        return $profile;
    }
}
