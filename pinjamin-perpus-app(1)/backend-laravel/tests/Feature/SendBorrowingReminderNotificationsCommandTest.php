<?php

namespace Tests\Feature;

use App\Console\Commands\SendBorrowingReminderNotifications;
use App\Enums\NotificationEventType;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SendBorrowingReminderNotificationsCommandTest extends TestCase
{
    use DatabaseTransactions;

    public function test_command_creates_overdue_notifications(): void
    {
        $member = $this->createMember('member-reminder@example.com');
        $category = Category::create([
            'name' => 'Test Category ' . random_int(100, 999),
            'description' => 'Category for reminder command test',
        ]);

        $bookOverdue = Book::create([
            'title' => 'Overdue Book',
            'author' => 'Author B',
            'publisher' => 'Publisher B',
            'publish_year' => 2022,
            'isbn' => 'ISBN-OD-' . random_int(10000, 99999),
            'category_id' => $category->id,
            'stock' => 2,
        ]);

        Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $bookOverdue->id,
            'borrow_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->subDays(2)->toDateString(),
            'status' => 'active',
            'fine' => 0,
        ]);

        $this->artisan(SendBorrowingReminderNotifications::class)
            ->assertSuccessful();

        $this->assertDatabaseHas('notifications', [
            'member_id' => $member->id,
            'event_type' => NotificationEventType::BOOK_OVERDUE,
            'delivery_status' => 'sent',
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'member_id' => $member->id,
            'event_type' => NotificationEventType::BOOK_OVERDUE,
            'channel' => 'in_app',
            'status' => 'sent',
        ]);
    }

    private function createMember(string $email): Member
    {
        return Member::create([
            'member_id' => 'MR' . random_int(100, 999),
            'account_type' => 'member',
            'name' => 'Reminder Test Member',
            'email' => $email,
            'password' => bcrypt('password123'),
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ]);
    }
}
