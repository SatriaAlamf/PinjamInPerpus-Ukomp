<?php

namespace App\Services\Social;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Aturan username (BR-07..BR-11).
 *
 * Semua pengecekan keunikan case-insensitive (LOWER) agar konsisten di
 * MySQL maupun SQLite; username selalu disimpan lowercase.
 */
class UsernameService
{
    private const PATTERN = '/^[a-z0-9](?:[a-z0-9._]{1,28})[a-z0-9]$/';

    public function normalize(string $value): string
    {
        return strtolower(trim($value));
    }

    /**
     * @throws ValidationException
     */
    public function validate(string $raw, ?User $except = null): string
    {
        $username = $this->normalize($raw);

        $errors = [];

        $min = (int) config('social.username.min', 3);
        $max = (int) config('social.username.max', 30);

        if (strlen($username) < $min || strlen($username) > $max) {
            $errors[] = "Username harus {$min}–{$max} karakter.";
        } elseif (! preg_match(self::PATTERN, $username)) {
            $errors[] = 'Username hanya boleh huruf kecil, angka, titik, dan garis bawah; tidak diawali/diakhiri titik atau garis bawah.';
        }

        if (str_contains($username, '..')) {
            $errors[] = 'Username tidak boleh mengandung dua titik berurutan.';
        }

        if ($this->isReserved($username)) {
            $errors[] = 'Username ini tidak dapat digunakan.';
        }

        if ($errors === [] && $this->exists($username, $except)) {
            throw ValidationException::withMessages([
                'username' => ['Username sudah digunakan.'],
            ])->status(409);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['username' => $errors]);
        }

        return $username;
    }

    public function isReserved(string $username): bool
    {
        $reserved = array_map('strtolower', (array) config('social.username.reserved', []));
        if ($reserved === []) {
            return false;
        }

        $stripped = rtrim($username, '0123456789._');

        return in_array($username, $reserved, true) || in_array($stripped, $reserved, true);
    }

    public function exists(string $username, ?User $except = null): bool
    {
        return UserProfile::query()
            ->whereRaw('LOWER(username) = ?', [strtolower($username)])
            ->when($except, fn ($q) => $q->where('user_id', '!=', $except->id))
            ->exists();
    }

    /**
     * Buat username unik dari nama tampilan/email.
     */
    public function generateFrom(?string $value): string
    {
        $base = $this->slugBase($value);

        $candidate = $this->makeCandidate($base, 0);
        if (! $this->exists($candidate)) {
            return $candidate;
        }

        for ($i = 2; $i <= 100; $i++) {
            $candidate = $this->makeCandidate($base, $i);
            if (! $this->exists($candidate)) {
                return $candidate;
            }
        }

        return 'pembaca'.strtolower(Str::random(6));
    }

    /**
     * Ganti username dengan cooldown 30 hari (BR-11).
     *
     * @throws ValidationException|TooManyRequestsHttpException
     */
    public function change(User $user, string $raw): UserProfile
    {
        $username = $this->validate($raw, $user);
        $user->loadMissing('socialProfile');

        $profile = $user->socialProfile;
        if (! $profile) {
            throw ValidationException::withMessages([
                'username' => ['Profil sosial belum tersedia.'],
            ]);
        }

        $cooldownDays = (int) config('social.username.change_cooldown_days', 30);
        if ($profile->username_changed_at !== null) {
            $nextAllowed = $profile->username_changed_at->copy()->addDays($cooldownDays);
            if ($nextAllowed->isFuture()) {
                throw new TooManyRequestsHttpException(
                    (int) now()->diffInSeconds($nextAllowed),
                    'Username hanya dapat diubah sekali setiap '.$cooldownDays.' hari.',
                );
            }
        }

        $before = ['username' => $profile->username];

        $profile->update([
            'username' => $username,
            'username_changed_at' => now(),
        ]);

        app(\App\Services\Audit\AuditLogger::class)->log(
            'profile.username.changed',
            $user,
            $before,
            ['username' => $username],
        );

        return $profile->refresh();
    }

    private function slugBase(?string $value): string
    {
        $value = Str::ascii((string) $value);
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/', '.', $value) ?? '';
        $value = trim($value, '.');
        $value = substr($value, 0, 24);
        $value = rtrim($value, '._');

        return strlen($value) >= 3 ? $value : 'pembaca';
    }

    private function makeCandidate(string $base, int $suffix): string
    {
        $suffix = $suffix > 0 ? (string) $suffix : '';
        $root = substr($base, 0, 30 - strlen($suffix));
        $root = rtrim($root, '._');
        $candidate = trim($root.$suffix, '._');

        if (strlen($candidate) < 3) {
            $candidate = 'pembaca'.$suffix;
        }

        if ($this->isReserved($candidate)) {
            $candidate = $candidate.'_'.($suffix !== '' ? $suffix : 'x');
        }

        return $candidate;
    }
}
