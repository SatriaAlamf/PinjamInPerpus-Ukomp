<?php

namespace App\Enums;

enum LabelStatus: string
{
    case PENDING = 'pending';
    case PRINTED = 'printed';
    case APPLIED = 'applied';
    case DAMAGED = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Belum Dicetak',
            self::PRINTED => 'Sudah Dicetak',
            self::APPLIED => 'Terpasang',
            self::DAMAGED => 'Stiker Rusak',
        };
    }

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
