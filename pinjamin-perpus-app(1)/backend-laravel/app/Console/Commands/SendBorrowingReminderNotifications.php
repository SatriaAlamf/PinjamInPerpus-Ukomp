<?php

namespace App\Console\Commands;

use App\Enums\NotificationEventType;
use App\Models\Borrowing;
use App\Models\Setting;
use App\Services\Notifications\NotificationEventPublisher;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendBorrowingReminderNotifications extends Command
{
    protected $signature = 'notifications:borrowing-reminders';

    protected $description = 'Kirim reminder peminjaman H-1, hari H, dan overdue';

    public function __construct(private readonly NotificationEventPublisher $publisher)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $today = Carbon::today();

        $borrowings = Borrowing::with(['member', 'book'])
            ->whereIn('status', ['active', 'overdue'])
            ->get();

        $count = 0;
        foreach ($borrowings as $borrowing) {
            if (! $borrowing->member || ! $borrowing->book) {
                continue;
            }

            $dueDate = Carbon::parse($borrowing->due_date)->startOfDay();
            $daysLeft = $today->diffInDays($dueDate, false);

            if ($daysLeft === 1 || $daysLeft === 0) {
                $phase = $daysLeft === 1 ? 'H-1' : 'H';
                $this->publisher->publish(
                    memberId: $borrowing->member_id,
                    eventType: NotificationEventType::BOOK_DUE_REMINDER,
                    payload: [
                        'borrowing_id' => $borrowing->id,
                        'book_id' => $borrowing->book_id,
                        'book_title' => $borrowing->book->title,
                        'due_date' => $borrowing->due_date->toDateString(),
                        'phase' => $phase,
                    ],
                    idempotencyKey: "due-reminder:{$borrowing->id}:{$today->toDateString()}:{$phase}"
                );
                $count++;
            }

            if ($daysLeft < 0) {
                $daysOverdue = abs($daysLeft);
                $finePerDay = (int) Setting::get('fine_per_day', 1000);
                $maxOverdueFine = (int) Setting::get('max_fine_per_book', 50000);
                $fine = min($daysOverdue * $finePerDay, $maxOverdueFine);
                $this->publisher->publish(
                    memberId: $borrowing->member_id,
                    eventType: NotificationEventType::BOOK_OVERDUE,
                    payload: [
                        'borrowing_id' => $borrowing->id,
                        'book_id' => $borrowing->book_id,
                        'book_title' => $borrowing->book->title,
                        'due_date' => $borrowing->due_date->toDateString(),
                        'days_overdue' => $daysOverdue,
                        'fine' => $fine,
                    ],
                    idempotencyKey: "overdue:{$borrowing->id}:{$today->toDateString()}"
                );
                $count++;
            }
        }

        $this->info("Reminder notifications processed: {$count}");

        return self::SUCCESS;
    }
}
