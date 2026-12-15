<?php

namespace Database\Seeders\Dummy;

use App\Models\Borrowing;
use App\Models\FineCase;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Social\ReadingCollectionService;
use Database\Seeders\Dummy\Concerns\UsesDummyData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Aktivitas turunan: notifikasi in-app yang benar-benar terkait transaksi,
 * waktu aktif terakhir yang bervariasi, dan sinkronisasi statistik profil.
 */
class DummyActivitySeeder extends Seeder
{
    use UsesDummyData;

    public function run(): void
    {
        mt_srand(606060);

        $members = $this->dummyMembers();

        $this->seedLoanNotifications();
        $this->seedFineNotifications();
        $this->refreshProfileStats($members);
        $this->spreadLastActive($members);
    }

    private function seedLoanNotifications(): void
    {
        $borrowings = Borrowing::query()
            ->whereIn('member_id', $this->dummyMembers()->pluck('member.id')->filter())
            ->orderBy('id')
            ->get();

        foreach ($borrowings as $borrowing) {
            $borrowAt = Carbon::parse($borrowing->borrow_date)->setTime(mt_rand(9, 16), mt_rand(0, 59));

            $this->notify(
                key: 'borrow:'.$borrowing->id,
                memberId: $borrowing->member_id,
                userId: $borrowing->member?->user_id,
                title: 'Peminjaman Berhasil',
                message: 'Buku "'.$this->bookTitle($borrowing).'" berhasil dipinjam. Jatuh tempo '.$this->dateLabel($borrowing->due_date).'.',
                type: 'borrow_success',
                action: 'borrow_detail',
                subjectType: 'borrowing',
                subjectId: $borrowing->id,
                category: 'loan',
                eventType: 'book_borrowed',
                when: $borrowAt,
            );

            if ($borrowing->status === 'returned' && $borrowing->return_date !== null) {
                $returnedAt = Carbon::parse($borrowing->return_date)->setTime(mt_rand(9, 17), mt_rand(0, 59));

                $this->notify(
                    key: 'return:'.$borrowing->id,
                    memberId: $borrowing->member_id,
                    userId: $borrowing->member?->user_id,
                    title: 'Pengembalian Selesai',
                    message: 'Buku "'.$this->bookTitle($borrowing).'" telah dikembalikan dan diperiksa petugas.',
                    type: 'return_success',
                    action: 'borrow_detail',
                    subjectType: 'borrowing',
                    subjectId: $borrowing->id,
                    category: 'loan',
                    eventType: 'book_returned',
                    when: $returnedAt,
                );
            }

            if (in_array($borrowing->status, ['active', 'overdue', 'waiting_return'], true)
                && $user = $borrowing->member?->user_id) {
                $this->notify(
                    key: 'due:'.$borrowing->id,
                    memberId: $borrowing->member_id,
                    userId: $user,
                    title: $borrowing->status === 'overdue' ? 'Peminjaman Terlambat' : 'Pengingat Jatuh Tempo',
                    message: 'Buku "'.$this->bookTitle($borrowing).'" jatuh tempo '.$this->dateLabel($borrowing->due_date).'.',
                    type: 'due_reminder',
                    action: 'borrow_detail',
                    subjectType: 'borrowing',
                    subjectId: $borrowing->id,
                    category: 'loan',
                    eventType: 'book_due_reminder',
                    when: now()->subDays(mt_rand(1, 4)),
                );
            }
        }
    }

    private function seedFineNotifications(): void
    {
        $cases = FineCase::query()
            ->whereIn('member_id', $this->dummyMembers()->pluck('member.id')->filter())
            ->orderBy('id')
            ->get();

        foreach ($cases as $case) {
            if ((int) $case->subtotal_amount <= 0) {
                continue;
            }

            $member = $this->dummyMembers()->firstWhere('member.id', $case->member_id);

            $this->notify(
                key: 'fine:'.$case->id,
                memberId: $case->member_id,
                userId: $member?->id,
                title: 'Tagihan Denda',
                message: 'Ada denda sebesar Rp '.number_format((int) $case->subtotal_amount, 0, ',', '.').
                    ' untuk kasus '.$case->code.'. Silakan cek detail denda.',
                type: 'fine',
                action: 'fine_detail',
                subjectType: 'fine_case',
                subjectId: $case->id,
                category: 'fine',
                eventType: 'fine_issued',
                when: $case->issued_at !== null ? Carbon::parse($case->issued_at) : now()->subDays(mt_rand(3, 30)),
            );

            if ($case->status === 'paid' && $case->paid_at !== null) {
                $this->notify(
                    key: 'fine-paid:'.$case->id,
                    memberId: $case->member_id,
                    userId: $member?->id,
                    title: 'Pembayaran Denda Diterima',
                    message: 'Pembayaran denda '.$case->code.' telah diterima. Terima kasih.',
                    type: 'fine',
                    action: 'fine_detail',
                    subjectType: 'fine_case',
                    subjectId: $case->id,
                    category: 'fine',
                    eventType: 'fine_paid',
                    when: Carbon::parse($case->paid_at),
                );
            }
        }
    }

    private function notify(
        string $key,
        int $memberId,
        ?int $userId,
        string $title,
        string $message,
        string $type,
        string $action,
        string $subjectType,
        int $subjectId,
        string $category,
        string $eventType,
        Carbon $when,
    ): void {
        $idempotency = 'dummy:'.$key;

        if (Notification::query()->where('idempotency_key', $idempotency)->exists()) {
            return;
        }

        $read = $this->chance(55);

        $notification = Notification::create([
            'user_id' => $userId,
            'member_id' => $memberId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'category' => $category,
            'event_type' => $eventType,
            'channel' => 'in_app',
            'delivery_status' => 'sent',
            'sent_at' => $when,
            'idempotency_key' => $idempotency,
            'is_read' => $read,
            'read_at' => $read ? $when->copy()->addHours(mt_rand(1, 30)) : null,
            'created_at' => $when,
            'updated_at' => $when,
        ]);

        // Notification::create memakai timestamp otomatis; samakan waktunya.
        Notification::query()->whereKey($notification->id)->update([
            'created_at' => $when,
            'updated_at' => $when,
            'sent_at' => $when,
            'read_at' => $read ? $when->copy()->addHours(mt_rand(1, 30)) : null,
        ]);
    }

    private function bookTitle(Borrowing $borrowing): string
    {
        return (string) ($borrowing->book?->title ?? 'Buku Perpustakaan');
    }

    private function dateLabel($date): string
    {
        return $date !== null
            ? Carbon::parse($date)->translatedFormat('d F Y')
            : '-';
    }

    /** @param \Illuminate\Support\Collection<int,User> $members */
    private function refreshProfileStats($members): void
    {
        /** @var ReadingCollectionService $collection */
        $collection = app(ReadingCollectionService::class);

        foreach ($members as $user) {
            $collection->refreshBooksRead($user);
        }
    }

    /** @param \Illuminate\Support\Collection<int,User> $members */
    private function spreadLastActive($members): void
    {
        foreach ($members as $user) {
            $activity = (int) $this->personaConfig($user)['activity'];

            $lastActive = match (true) {
                $activity >= 2 => now()->subHours(mt_rand(1, 72)),
                $activity === 1 => now()->subDays(mt_rand(1, 12)),
                default => now()->subDays(mt_rand(10, 60)),
            };

            UserProfile::query()->where('user_id', $user->id)->update([
                'last_active_at' => $lastActive,
            ]);
        }
    }
}
