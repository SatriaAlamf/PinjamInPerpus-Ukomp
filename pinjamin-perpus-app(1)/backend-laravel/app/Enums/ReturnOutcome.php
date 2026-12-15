<?php

namespace App\Enums;

enum ReturnOutcome: string
{
    case RETURNED_GOOD = 'returned_good';
    case RETURNED_DAMAGED = 'returned_damaged';
    case LOST = 'lost';

    public function targetStatus(): CopyStatus
    {
        return match ($this) {
            self::RETURNED_GOOD => CopyStatus::AVAILABLE,
            self::RETURNED_DAMAGED => CopyStatus::MAINTENANCE,
            self::LOST => CopyStatus::LOST,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::RETURNED_GOOD => 'Kembali Baik',
            self::RETURNED_DAMAGED => 'Kembali Rusak',
            self::LOST => 'Hilang',
        };
    }

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
