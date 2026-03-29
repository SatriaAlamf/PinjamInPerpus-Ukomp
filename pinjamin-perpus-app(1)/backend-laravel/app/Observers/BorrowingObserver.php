<?php

namespace App\Observers;

use App\Enums\NotificationEventType;
use App\Models\BookFavorite;
use App\Models\Borrowing;
use App\Services\Notifications\NotificationEventPublisher;

class BorrowingObserver
{
    public function __construct(private readonly NotificationEventPublisher $publisher)
    {
    }

    public function updated(Borrowing $borrowing): void
    {
        if (!$borrowing->wasChanged('status')) {
            return;
        }

        $newStatus = $borrowing->status;
        if ($newStatus === 'returned') {
            if ($borrowing->book && $borrowing->book->available_stock > 0) {
                $memberIds = BookFavorite::where('book_id', $borrowing->book_id)
                    ->where('member_id', '!=', $borrowing->member_id)
                    ->pluck('member_id');

                foreach ($memberIds as $memberId) {
                    $this->publisher->publish(
                        memberId: $memberId,
                        eventType: NotificationEventType::BOOK_AVAILABLE,
                        payload: [
                            'book_id' => $borrowing->book_id,
                            'book_title' => $borrowing->book->title,
                        ],
                        idempotencyKey: "book-available:{$borrowing->book_id}:{$memberId}"
                    );
                }
            }
        }
    }
}
