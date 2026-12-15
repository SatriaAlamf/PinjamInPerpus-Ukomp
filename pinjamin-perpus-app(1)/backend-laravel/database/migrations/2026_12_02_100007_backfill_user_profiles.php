<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Backfill profil sosial + pengaturan privasi untuk seluruh user.
     *
     * Idempoten: user yang sudah punya profil dilewati. Username dibuat
     * deterministik dari nama, dengan suffix numerik bila bentrok dan
     * pengecekan daftar terlarang (case-insensitive).
     */
    public function up(): void
    {
        $reserved = array_map('strtolower', config('social.username.reserved', []));

        DB::table('users')
            ->select(['id', 'name', 'email', 'photo', 'created_at'])
            ->orderBy('id')
            ->chunkById(500, function ($users) use ($reserved) {
                foreach ($users as $user) {
                    $exists = DB::table('user_profiles')->where('user_id', $user->id)->exists();
                    if ($exists) {
                        continue;
                    }

                    $base = $this->slugBase($user->name ?: $user->email);
                    $username = $this->uniqueUsername($base, $reserved);

                    DB::table('user_profiles')->insertOrIgnore([
                        'user_id' => $user->id,
                        'username' => $username,
                        'display_name' => Str::limit(trim((string) $user->name) ?: 'Pembaca', 60),
                        'bio' => null,
                        'avatar_path' => $this->normalizeAvatar($user->photo),
                        'profile_visibility' => 'public',
                        'followers_count' => 0,
                        'following_count' => 0,
                        'books_read_count' => 0,
                        'lists_count' => 0,
                        'created_at' => $user->created_at ?: now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('user_privacy_settings')->insertOrIgnore([
                        'user_id' => $user->id,
                        'collection_visibility' => 'followers',
                        'ratings_visibility' => 'followers',
                        'followers_list_visibility' => 'public',
                        'following_list_visibility' => 'public',
                        'lists_default_visibility' => 'public',
                        'allow_mentions' => true,
                        'hide_from_search' => false,
                        'privacy_epoch' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Sengaja tidak menghapus data profil: rollback skema dilakukan oleh
        // migration tabel. Backfill hanya aditif.
    }

    private function slugBase(?string $value): string
    {
        $value = Str::ascii((string) $value);
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/', '.', $value) ?? '';
        $value = trim($value, '.');
        $value = substr($value, 0, 24);
        $value = rtrim($value, '._');

        if (strlen($value) < 3) {
            $value = 'pembaca';
        }

        return $value;
    }

    /**
     * @param  array<int,string>  $reserved
     */
    private function uniqueUsername(string $base, array $reserved): string
    {
        $candidate = $this->sanitizeCandidate($base, $reserved);
        if (! $this->usernameExists($candidate)) {
            return $candidate;
        }

        for ($i = 2; $i <= 100; $i++) {
            $suffix = (string) $i;
            $root = substr($base, 0, 30 - strlen($suffix));
            $root = rtrim($root, '._');
            $candidate = $this->sanitizeCandidate($root.$suffix, $reserved);

            if (! $this->usernameExists($candidate)) {
                return $candidate;
            }
        }

        return 'pembaca'.Str::lower(Str::random(6));
    }

    /**
     * @param  array<int,string>  $reserved
     */
    private function sanitizeCandidate(string $candidate, array $reserved): string
    {
        $candidate = trim($candidate, '._');
        if (strlen($candidate) < 3) {
            $candidate = 'pembaca';
        }

        $stripped = rtrim($candidate, '0123456789._');
        if (in_array(strtolower($stripped), $reserved, true) || in_array(strtolower($candidate), $reserved, true)) {
            return $candidate.'_'.Str::lower(Str::random(4));
        }

        return $candidate;
    }

    private function usernameExists(string $username): bool
    {
        return DB::table('user_profiles')->whereRaw('LOWER(username) = ?', [strtolower($username)])->exists();
    }

    private function normalizeAvatar(?string $photo): ?string
    {
        $photo = trim((string) $photo);
        if ($photo === '') {
            return null;
        }

        // Hanya path internal; URL eksternal tidak dipublikasikan otomatis.
        if (preg_match('#^https?://#i', $photo)) {
            return null;
        }

        return Str::limit($photo, 250, '');
    }
};
