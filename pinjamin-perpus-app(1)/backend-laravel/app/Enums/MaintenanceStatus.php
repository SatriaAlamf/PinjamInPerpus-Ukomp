<?php

namespace App\Enums;

enum MaintenanceStatus: string
{
    // Alur legacy (flag off) — tetap dikenal untuk data historis.
    case REPORTED = 'reported';
    case ASSESSED = 'assessed';
    case IN_PROGRESS = 'in_progress';
    case COMPLETED = 'completed';
    case UNREPAIRABLE = 'unrepairable';
    case CANCELLED = 'cancelled';

    // Blueprint v1.0 §10 (K-4): alur approval Admin.
    case PENDING_APPROVAL = 'pending_approval';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case PENDING_RETIREMENT = 'pending_retirement';

    public function isOpen(): bool
    {
        return in_array($this, [
            self::REPORTED,
            self::PENDING_APPROVAL,
            self::APPROVED,
            self::IN_PROGRESS,
            self::PENDING_RETIREMENT,
        ], true);
    }

    /** Status yang masih dapat dijalankan petugas (bukan menunggu Admin). */
    public function isWorkable(): bool
    {
        return in_array($this, [self::REPORTED, self::APPROVED, self::IN_PROGRESS], true);
    }

    /** Status blueprint yang aktif hanya saat COPIES_BLUEPRINT_V2. */
    public function isBlueprintOnly(): bool
    {
        return in_array($this, [
            self::PENDING_APPROVAL,
            self::APPROVED,
            self::REJECTED,
            self::PENDING_RETIREMENT,
        ], true);
    }

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
