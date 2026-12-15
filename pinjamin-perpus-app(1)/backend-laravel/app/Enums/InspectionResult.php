<?php

namespace App\Enums;

enum InspectionResult: string
{
    case FOUND = 'found';
    case NOT_FOUND = 'not_found';
    case SKIPPED = 'skipped';
    case DAMAGED = 'damaged';
    /** Blueprint v1.0 §11.3: ditemukan di rak yang salah. */
    case WRONG_LOCATION = 'wrong_location';

    /** Nilai blueprint — `skipped` dihapus (D-Q4). */
    public static function blueprintValues(): array
    {
        return [
            self::FOUND->value,
            self::NOT_FOUND->value,
            self::DAMAGED->value,
            self::WRONG_LOCATION->value,
        ];
    }

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
