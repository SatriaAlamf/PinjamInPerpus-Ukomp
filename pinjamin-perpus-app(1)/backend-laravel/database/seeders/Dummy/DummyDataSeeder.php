<?php

namespace Database\Seeders\Dummy;

use App\Models\Book;
use App\Models\BookRating;
use App\Models\ContentReport;
use App\Models\DeviceToken;
use App\Models\Member;
use App\Models\ModerationAction;
use App\Models\ModerationCase;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Master seeder ekosistem dummy PinjamIn Perpus.
 *
 * Aman dijalankan berulang: seluruh data dummy lama dibersihkan lebih dulu,
 * lalu dibuat ulang. Data pengguna asli tidak pernah disentuh karena
 * penanda data dummy adalah domain email `@dummy.example.com`.
 */
class DummyDataSeeder extends Seeder
{
    public const EMAIL_DOMAIN = DummyPersonas::EMAIL_DOMAIN;

    public function run(): void
    {
        $this->command?->info('Membersihkan data dummy lama...');
        $purged = self::purge();
        $this->command?->line("  dihapus: {$purged['users']} akun dummy, {$purged['cases']} kasus moderasi");

        $this->call(DummyUserSeeder::class);
        $this->call(DummyLoanSeeder::class);
        $this->call(DummyCollectionSeeder::class);
        $this->call(DummySocialSeeder::class);
        $this->call(DummyFollowSeeder::class);
        $this->call(DummyReportSeeder::class);
        $this->call(DummyActivitySeeder::class);

        $guests = User::where('role', 'guest')->where('email', 'like', '%@'.self::EMAIL_DOMAIN)->count();
        $members = User::where('role', 'member')->where('email', 'like', '%@'.self::EMAIL_DOMAIN)->count();

        $this->command?->info("Selesai: {$guests} guest + {$members} member dummy.");
    }

    /**
     * Hapus hanya data dummy.
     *
     * @return array{users:int,cases:int}
     */
    public static function purge(): array
    {
        $ids = User::query()
            ->where('email', 'like', '%@'.self::EMAIL_DOMAIN)
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return ['users' => 0, 'cases' => 0];
        }

        $memberIds = Member::query()->whereIn('user_id', $ids)->pluck('id')->all();

        $caseIds = ModerationCase::query()
            ->whereIn('subject_owner_id', $ids)
            ->pluck('id')
            ->all();

        $affectedBooks = BookRating::query()
            ->whereIn('user_id', $ids)
            ->distinct()
            ->pluck('book_id')
            ->all();

        DB::transaction(function () use ($ids, $memberIds, $caseIds) {
            // Moderasi lebih dulu: kasus tidak punya FK ke konten.
            ModerationAction::query()
                ->where(fn ($q) => $q->whereIn('case_id', $caseIds)->orWhereIn('target_owner_id', $ids))
                ->delete();

            ContentReport::query()
                ->where(fn ($q) => $q->whereIn('reporter_id', $ids)->orWhereIn('case_id', $caseIds))
                ->delete();

            ModerationCase::query()->whereIn('id', $caseIds)->delete();

            // Notifikasi level user tidak cascade saat user dihapus.
            Notification::query()
                ->where(fn ($q) => $q->whereIn('user_id', $ids)->orWhereIn('actor_id', $ids))
                ->delete();

            DeviceToken::query()->whereIn('user_id', $ids)->delete();

            DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->whereIn('tokenable_id', $ids)
                ->delete();

            DB::table('sessions')->whereIn('user_id', $ids)->delete();

            // Sisanya cascade: member, guest, komentar, rating, koleksi,
            // follow, peminjaman, denda, OTP, profil, dan privasi.
            User::query()->whereIn('id', $ids)->delete();
        });

        // Agregat rating buku ikut disesuaikan setelah rating dummy hilang.
        foreach (array_unique($affectedBooks) as $bookId) {
            $avg = BookRating::query()->where('book_id', $bookId)->avg('rating');
            $count = BookRating::query()->where('book_id', $bookId)->count();
            Book::query()->whereKey($bookId)->update([
                'rating_avg' => $count > 0 ? round((float) $avg, 2) : 0,
                'rating_count' => $count,
            ]);
        }

        return ['users' => count($ids), 'cases' => count($caseIds)];
    }
}
