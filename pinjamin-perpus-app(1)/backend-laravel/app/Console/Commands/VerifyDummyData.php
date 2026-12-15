<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Models\BookComment;
use App\Models\BookCopy;
use App\Models\BookRating;
use App\Models\Borrowing;
use App\Models\ContentReport;
use App\Models\FineCase;
use App\Models\Notification;
use App\Models\ReadingList;
use App\Models\User;
use App\Models\UserFollow;
use App\Models\UserProfile;
use Database\Seeders\Dummy\DummyPersonas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Audit integritas data dummy setelah seeding.
 */
class VerifyDummyData extends Command
{
    protected $signature = 'dummy:verify';

    protected $description = 'Periksa konsistensi jumlah dan relasi data dummy';

    private int $failures = 0;

    public function handle(): int
    {
        $like = '%@'.DummyPersonas::EMAIL_DOMAIN;

        $userIds = User::query()->where('email', 'like', $like)->pluck('id');
        $memberIds = DB::table('members')->whereIn('user_id', $userIds)->pluck('id');

        $this->info('== Jumlah akun ==');
        $this->table(['Tipe', 'Jumlah'], [
            ['Guest', User::where('email', 'like', $like)->where('role', 'guest')->count()],
            ['Member', User::where('email', 'like', $like)->where('role', 'member')->count()],
            ['Profil sosial', UserProfile::whereIn('user_id', $userIds)->count()],
            ['Baris members aktif', DB::table('members')->whereIn('user_id', $userIds)->where('status', 'active')->count()],
            ['Email belum terverifikasi', User::where('email', 'like', $like)->whereNull('email_verified_at')->count()],
            ['OTP terverifikasi (dummy)', DB::table('otp_codes')->where('email', 'like', $like)->whereNotNull('verified_at')->count()],
        ]);

        $this->info('== Interaksi sosial ==');
        $this->table(['Metrik', 'Jumlah'], [
            ['Rating', BookRating::whereIn('user_id', $userIds)->count()],
            ['Komentar induk', BookComment::whereIn('user_id', $userIds)->whereNull('parent_id')->count()],
            ['Balasan komentar', BookComment::whereIn('user_id', $userIds)->whereNotNull('parent_id')->count()],
            ['Like komentar', DB::table('comment_likes')->whereIn('user_id', $userIds)->count()],
            ['Reading list', ReadingList::whereIn('user_id', $userIds)->count()],
            ['Item reading list', DB::table('reading_list_items')
                ->whereIn('reading_list_id', ReadingList::whereIn('user_id', $userIds)->pluck('id'))->count()],
            ['Follow', UserFollow::whereIn('follower_id', $userIds)->count()],
            ['Permintaan follow pending', DB::table('follow_requests')->whereIn('requester_id', $userIds)->where('status', 'pending')->count()],
            ['Entri rak baca', DB::table('user_book_entries')->whereIn('user_id', $userIds)->count()],
        ]);

        $this->info('== Sirkulasi ==');
        $statusRows = Borrowing::query()
            ->whereIn('member_id', $memberIds)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();
        $this->table(['Status pinjaman', 'Jumlah'], collect($statusRows)
            ->map(fn ($total, $status) => [$status, $total])->values()->all() ?: [['-', 0]]);

        $this->table(['Status denda', 'Jumlah', 'Total tagihan'], FineCase::query()
            ->whereIn('member_id', $memberIds)
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(subtotal_amount),0) as amount')
            ->groupBy('status')
            ->get()
            ->map(fn ($row) => [$row->status, $row->total, 'Rp '.number_format((int) $row->amount, 0, ',', '.')])
            ->all() ?: [['-', 0, 'Rp 0']]);

        $this->info('== Laporan ==');
        $this->table(['Status laporan', 'Jumlah'], ContentReport::query()
            ->whereIn('reporter_id', $userIds)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->get()
            ->map(fn ($row) => [$row->status, $row->total])
            ->all() ?: [['-', 0]]);

        $this->info('== Pemeriksaan integritas ==');
        $this->check('Email dummy unik', User::where('email', 'like', $like)->count() === User::where('email', 'like', $like)->distinct('email')->count('email'));
        $this->check('Username unik', UserProfile::count() === UserProfile::distinct('username')->count('username'));
        $this->check('Semua akun dummy punya profil', UserProfile::whereIn('user_id', $userIds)->count() === $userIds->count());
        $this->check('Guest tidak punya baris member', DB::table('members')->whereIn('user_id', User::where('email', 'like', $like)->where('role', 'guest')->pluck('id'))->count() === 0);
        $this->check('Tidak ada follow ke diri sendiri', UserFollow::whereColumn('follower_id', '=', 'following_id')->count() === 0);

        $counterMismatch = ReadingList::query()
            ->whereIn('user_id', $userIds)
            ->whereRaw('items_count <> (SELECT COUNT(*) FROM reading_list_items WHERE reading_list_id = reading_lists.id)')
            ->count();
        $this->check('items_count reading list konsisten', $counterMismatch === 0);

        $replyMismatch = BookComment::query()
            ->whereIn('user_id', $userIds)
            ->whereNull('parent_id')
            ->whereRaw('replies_count <> (SELECT COUNT(*) FROM book_comments r WHERE r.parent_id = book_comments.id)')
            ->count();
        $this->check('replies_count komentar konsisten', $replyMismatch === 0);

        $likedMismatch = BookComment::query()
            ->whereIn('user_id', $userIds)
            ->whereRaw('liked_count <> (SELECT COUNT(*) FROM comment_likes WHERE comment_id = book_comments.id)')
            ->count();
        $this->check('liked_count komentar konsisten', $likedMismatch === 0);

        $followerMismatch = UserProfile::query()
            ->whereIn('user_id', $userIds)
            ->whereRaw('followers_count <> (SELECT COUNT(*) FROM user_follows WHERE following_id = user_profiles.user_id)')
            ->count();
        $this->check('followers_count profil konsisten', $followerMismatch === 0);

        $activeCopyConflict = BookCopy::query()
            ->where('circulation_status', 'on_loan')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('borrowings')
                    ->whereColumn('borrowings.book_copy_id', 'book_copies.id')
                    ->whereIn('borrowings.status', ['pending', 'active', 'overdue', 'waiting_return']);
            })
            ->count();
        $this->check('Eksemplar on_loan selalu punya pinjaman aktif', $activeCopyConflict === 0);

        $activeLoanWithoutCopy = Borrowing::query()
            ->whereIn('member_id', $memberIds)
            ->whereIn('status', ['active', 'overdue', 'waiting_return'])
            ->where(function ($query) {
                $query->whereNull('book_copy_id')
                    ->orWhereNotExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('book_copies')
                            ->whereColumn('book_copies.id', 'borrowings.book_copy_id')
                            ->where('book_copies.circulation_status', 'on_loan');
                    });
            })
            ->count();
        $this->check('Pinjaman aktif memakai eksemplar berstatus on_loan', $activeLoanWithoutCopy === 0);

        $availableWithLoan = BookCopy::query()
            ->where('circulation_status', 'available')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('borrowings')
                    ->whereColumn('borrowings.book_copy_id', 'book_copies.id')
                    ->whereIn('borrowings.status', ['active', 'overdue', 'waiting_return']);
            })
            ->count();
        $this->check('Eksemplar available tidak sedang dipinjam', $availableWithLoan === 0);

        $aggregateMismatch = Book::query()
            ->whereRaw('rating_count <> (SELECT COUNT(*) FROM book_ratings WHERE book_id = books.id)')
            ->count();
        $this->check('Agregat rating buku konsisten', $aggregateMismatch === 0);

        $fineSumMismatch = FineCase::query()
            ->whereIn('member_id', $memberIds)
            ->whereRaw('subtotal_amount <> (SELECT COALESCE(SUM(amount),0) FROM fine_charges WHERE fine_case_id = fine_cases.id)')
            ->count();
        $this->check('Subtotal denda sama dengan jumlah charge', $fineSumMismatch === 0);

        $orphanNotifications = Notification::query()
            ->whereNull('user_id')
            ->whereNull('member_id')
            ->count();
        $this->check('Tidak ada notifikasi tanpa pemilik', $orphanNotifications === 0);

        $this->newLine();

        if ($this->failures > 0) {
            $this->error("{$this->failures} pemeriksaan gagal.");

            return self::FAILURE;
        }

        $this->info('Semua pemeriksaan integritas lolos.');

        return self::SUCCESS;
    }

    private function check(string $label, bool $passed): void
    {
        if ($passed) {
            $this->line('  <fg=green>OK</>   '.$label);

            return;
        }

        $this->failures++;
        $this->line('  <fg=red>GAGAL</> '.$label);
    }
}
