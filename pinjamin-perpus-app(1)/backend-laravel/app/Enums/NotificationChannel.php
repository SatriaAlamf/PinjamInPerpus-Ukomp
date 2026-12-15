<?php

namespace App\Enums;

class NotificationChannel
{
    public const EMAIL = 'email';

    public const PUSH = 'push';

    public const IN_APP = 'in_app';

    public static function all(): array
    {
        return [self::EMAIL, self::PUSH, self::IN_APP];
    }
}
