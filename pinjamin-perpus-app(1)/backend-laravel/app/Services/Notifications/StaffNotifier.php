<?php

namespace App\Services\Notifications;

use App\Models\BookCopy;
use App\Models\Role;
use App\Models\StaffNotification;
use App\Models\User;

/**
 * Notifikasi internal staf (D-03). Disimpan per penerima agar mudah
 * ditandai dibaca dan tidak bergantung pada tabel notifikasi anggota.
 */
class StaffNotifier
{
    /**
     * Beri tahu admin & book_manager saat eksemplar di-retire.
     *
     * @return int jumlah notifikasi yang dibuat
     */
    public function copyRetired(BookCopy $copy, ?string $reason, ?string $actorRole): int
    {
        $roleIds = Role::query()
            ->whereIn('slug', ['admin', 'book_manager'])
            ->pluck('id')
            ->all();

        $recipients = User::query()
            ->where('status', 'active')
            ->where(function ($query) use ($roleIds) {
                if ($roleIds !== []) {
                    $query->whereIn('role_id', $roleIds);
                }
                $query->orWhere('role', 'admin');
            })
            ->get();

        $copy->loadMissing('book:id,title');

        $title = 'Eksemplar di-retire';
        $message = sprintf(
            '%s (%s) di-retire%s.',
            $copy->copy_code,
            $copy->book?->title ?? 'judul tidak dikenal',
            $reason ? ': '.mb_strimwidth($reason, 0, 160, '…') : ''
        );

        $data = [
            'copy_id' => $copy->id,
            'copy_code' => $copy->copy_code,
            'book_id' => $copy->book_id,
            'book_title' => $copy->book?->title,
            'reason' => $reason,
            'actor_role' => $actorRole,
        ];

        $created = 0;

        foreach ($recipients as $user) {
            StaffNotification::create([
                'user_id' => $user->id,
                'type' => 'copy_retired',
                'title' => $title,
                'message' => $message,
                'data' => $data,
            ]);
            $created++;
        }

        return $created;
    }
}
