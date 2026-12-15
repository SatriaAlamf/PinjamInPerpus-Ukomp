<?php

namespace App\Enums;

enum CopyCondition: string
{
    case EXCELLENT = 'excellent';
    case GOOD = 'good';
    case FAIR = 'fair';
    case POOR = 'poor';
    case DAMAGED = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::EXCELLENT => 'Sangat Baik',
            self::GOOD => 'Baik',
            self::FAIR => 'Cukup',
            self::POOR => 'Buruk',
            self::DAMAGED => 'Rusak',
        };
    }

    /**
     * Blueprint v1.0: kondisi 3 nilai. Nilai lama dipetakan:
     * excellent -> good, poor -> damaged. Dipakai saat penulisan
     * selagi kolom database masih memuat 5 nilai (sebelum Fase 2).
     */
    public function toBlueprint(): self
    {
        return match ($this) {
            self::EXCELLENT => self::GOOD,
            self::POOR => self::DAMAGED,
            default => $this,
        };
    }

    /** Nilai yang sah sebagai input (blueprint v1.0: 3 nilai). */
    public static function blueprintValues(): array
    {
        return ['good', 'fair', 'damaged'];
    }

    /** Nilai kondisi yang boleh dipinjam (blueprint v1.0). */
    public static function loanableValues(): array
    {
        return ['good', 'fair'];
    }

    /** Nilai kondisi yang sah untuk validasi input (blueprint v1.0). */
    public static function acceptableValues(): array
    {
        return self::blueprintValues();
    }

    public function isLoanable(): bool
    {
        return in_array($this, [self::GOOD, self::FAIR], true);
    }

    public function requiresMaintenance(): bool
    {
        return $this === self::DAMAGED;
    }

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
