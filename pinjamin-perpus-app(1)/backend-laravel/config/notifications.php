<?php

use App\Enums\NotificationChannel;
use App\Enums\NotificationEventType;

return [
    'defaults' => [
        'channels' => [
            NotificationChannel::IN_APP,
            NotificationChannel::PUSH,
            NotificationChannel::EMAIL,
        ],
        'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),
    ],

    'dispatch' => [
        // auto: sync on local env, queue elsewhere
        // sync: always synchronous (useful for local debugging)
        // queue: always queued
        'mode' => env('NOTIFICATION_DISPATCH_MODE', 'auto'),
        'queue' => env('NOTIFICATION_QUEUE', 'notifications'),
    ],

    'rate_limit' => [
        NotificationEventType::BOOK_DUE_REMINDER => 720,
        NotificationEventType::BOOK_OVERDUE => 1440,
        NotificationEventType::BOOK_AVAILABLE => 360,
        NotificationEventType::BOOK_BORROWED => 5,
        NotificationEventType::BOOK_RETURNED => 5,
        NotificationEventType::BORROWING_APPROVED => 5,
        NotificationEventType::BORROWING_REJECTED => 5,
        NotificationEventType::ACCOUNT_ACTIVITY => 5,
    ],

    'event_type_map' => [
        NotificationEventType::BOOK_DUE_REMINDER => 'due_reminder',
        NotificationEventType::BOOK_OVERDUE => 'fine',
        NotificationEventType::BOOK_AVAILABLE => 'announcement',
        NotificationEventType::BOOK_BORROWED => 'loan',
        NotificationEventType::BOOK_RETURNED => 'return_success',
        NotificationEventType::BORROWING_APPROVED => 'borrow_success',
        NotificationEventType::BORROWING_REJECTED => 'warning',
        NotificationEventType::ACCOUNT_ACTIVITY => 'system',
    ],
];
