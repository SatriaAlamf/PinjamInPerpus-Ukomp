<?php

namespace App\Enums;

enum CopyStatus: string
{
    case PENDING_LABEL = 'pending_label';
    case AVAILABLE = 'available';
    case ON_LOAN = 'on_loan';
    case MAINTENANCE = 'maintenance';
    case LOST = 'lost';
    case RETIRED = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::PENDING_LABEL => 'Menunggu Label',
            self::AVAILABLE => 'Tersedia',
            self::ON_LOAN => 'Dipinjam',
            self::MAINTENANCE => 'Pemeliharaan',
            self::LOST => 'Hilang',
            self::RETIRED => 'Keluar Koleksi',
        };
    }

    public function isLoanable(): bool
    {
        return $this === self::AVAILABLE;
    }

    public function isTerminal(): bool
    {
        return $this === self::RETIRED;
    }

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
