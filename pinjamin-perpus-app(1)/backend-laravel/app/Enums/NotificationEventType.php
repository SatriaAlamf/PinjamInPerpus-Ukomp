<?php

namespace App\Enums;

class NotificationEventType
{
    public const BOOK_BORROWED = 'BOOK_BORROWED';

    public const BOOK_DUE_REMINDER = 'BOOK_DUE_REMINDER';

    public const BOOK_OVERDUE = 'BOOK_OVERDUE';

    public const BOOK_RETURNED = 'BOOK_RETURNED';

    public const BOOK_AVAILABLE = 'BOOK_AVAILABLE';

    public const BORROWING_APPROVED = 'BORROWING_APPROVED';

    public const BORROWING_REJECTED = 'BORROWING_REJECTED';

    public const ACCOUNT_ACTIVITY = 'ACCOUNT_ACTIVITY';

    public static function all(): array
    {
        return [
            self::BOOK_BORROWED,
            self::BOOK_DUE_REMINDER,
            self::BOOK_OVERDUE,
            self::BOOK_RETURNED,
            self::BOOK_AVAILABLE,
            self::BORROWING_APPROVED,
            self::BORROWING_REJECTED,
            self::ACCOUNT_ACTIVITY,
        ];
    }
}
