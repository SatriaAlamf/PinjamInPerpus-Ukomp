<?php

namespace App\Services\Notifications;

use App\Enums\NotificationEventType;
use App\Models\Member;
use Carbon\Carbon;

class NotificationContentBuilder
{
    public function build(Member $member, string $eventType, array $payload): array
    {
        return match ($eventType) {
            NotificationEventType::BOOK_DUE_REMINDER => $this->buildDueReminder($member, $payload),
            NotificationEventType::BOOK_OVERDUE => $this->buildOverdue($member, $payload),
            NotificationEventType::BOOK_RETURNED => $this->buildReturned($member, $payload),
            NotificationEventType::BOOK_AVAILABLE => $this->buildBookAvailable($member, $payload),
            NotificationEventType::BORROWING_APPROVED => $this->buildBorrowingApproved($member, $payload),
            NotificationEventType::BORROWING_REJECTED => $this->buildBorrowingRejected($member, $payload),
            NotificationEventType::BOOK_BORROWED => $this->buildBookBorrowed($member, $payload),
            default => $this->buildGeneric($member, $payload),
        };
    }

    private function buildDueReminder(Member $member, array $payload): array
    {
        $bookTitle = $payload['book_title'] ?? 'Buku Perpustakaan';
        $dueDate = $this->formatDate($payload['due_date'] ?? null);
        $phase = $payload['phase'] ?? 'H-1';

        return [
            'title' => 'Pengingat Jatuh Tempo Peminjaman',
            'message' => "{$bookTitle} akan jatuh tempo pada {$dueDate} ({$phase}).",
            'email_subject' => "[PinjamInPerpus] Pengingat Jatuh Tempo - {$bookTitle}",
            'cta_text' => 'Lihat Detail Peminjaman',
        ];
    }

    private function buildOverdue(Member $member, array $payload): array
    {
        $bookTitle = $payload['book_title'] ?? 'Buku Perpustakaan';
        $days = (int) ($payload['days_overdue'] ?? 1);
        $fine = (int) ($payload['fine'] ?? 0);

        return [
            'title' => 'Denda Keterlambatan Peminjaman',
            'message' => "{$bookTitle} terlambat {$days} hari. Estimasi denda Rp " . number_format($fine, 0, ',', '.'),
            'email_subject' => "[PinjamInPerpus] Denda Keterlambatan - {$bookTitle}",
            'cta_text' => 'Lihat Detail Denda',
        ];
    }

    private function buildReturned(Member $member, array $payload): array
    {
        $bookTitle = $payload['book_title'] ?? 'Buku Perpustakaan';

        return [
            'title' => 'Buku Berhasil Dikembalikan',
            'message' => "Pengembalian {$bookTitle} berhasil diproses.",
            'email_subject' => "[PinjamInPerpus] Pengembalian Berhasil - {$bookTitle}",
            'cta_text' => 'Lihat Riwayat Peminjaman',
        ];
    }

    private function buildBookAvailable(Member $member, array $payload): array
    {
        $bookTitle = $payload['book_title'] ?? 'Buku Favorit Anda';

        return [
            'title' => 'Buku Tersedia Untuk Dipinjam',
            'message' => "{$bookTitle} sekarang tersedia untuk dipinjam.",
            'email_subject' => "[PinjamInPerpus] Buku Tersedia - {$bookTitle}",
            'cta_text' => 'Pinjam Sekarang',
        ];
    }

    private function buildBorrowingApproved(Member $member, array $payload): array
    {
        $bookTitle = $payload['book_title'] ?? 'Buku';
        $dueDate = $this->formatDate($payload['due_date'] ?? null);

        return [
            'title' => 'Peminjaman Disetujui',
            'message' => "Peminjaman {$bookTitle} disetujui. Batas pengembalian {$dueDate}.",
            'email_subject' => "[PinjamInPerpus] Peminjaman Disetujui - {$bookTitle}",
            'cta_text' => 'Lihat Detail Peminjaman',
        ];
    }

    private function buildBorrowingRejected(Member $member, array $payload): array
    {
        $bookTitle = $payload['book_title'] ?? 'Buku';
        $reason = $payload['reason'] ?? 'Tidak ada alasan tambahan';

        return [
            'title' => 'Peminjaman Ditolak',
            'message' => "Peminjaman {$bookTitle} ditolak. Alasan: {$reason}.",
            'email_subject' => "[PinjamInPerpus] Peminjaman Ditolak - {$bookTitle}",
            'cta_text' => 'Ajukan Peminjaman Lain',
        ];
    }

    private function buildBookBorrowed(Member $member, array $payload): array
    {
        $bookTitle = $payload['book_title'] ?? 'Buku';

        return [
            'title' => 'Peminjaman Sedang Diproses',
            'message' => "Peminjaman {$bookTitle} sedang diproses oleh petugas.",
            'email_subject' => "[PinjamInPerpus] Peminjaman Diproses - {$bookTitle}",
            'cta_text' => 'Lihat Status Peminjaman',
        ];
    }

    private function buildGeneric(Member $member, array $payload): array
    {
        return [
            'title' => $payload['title'] ?? 'Informasi Akun',
            'message' => $payload['message'] ?? 'Ada aktivitas baru pada akun Anda.',
            'email_subject' => '[PinjamInPerpus] Aktivitas Akun',
            'cta_text' => 'Buka Aplikasi',
        ];
    }

    private function formatDate(?string $date): string
    {
        if (!$date) {
            return '-';
        }

        return Carbon::parse($date)->format('d M Y');
    }
}
