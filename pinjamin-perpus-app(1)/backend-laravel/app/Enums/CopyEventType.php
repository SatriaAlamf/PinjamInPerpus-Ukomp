<?php

namespace App\Enums;

enum CopyEventType: string
{
    case REGISTERED = 'registered';
    case UPDATED = 'updated';
    case LOCATION_CHANGED = 'location_changed';
    case CONDITION_CHANGED = 'condition_changed';
    case LABEL_PRINTED = 'label_printed';
    case LABEL_REPRINTED = 'label_reprinted';
    case LABEL_VERIFIED = 'label_verified';
    case BORROW_REQUESTED = 'borrow_requested';
    case REQUEST_CANCELLED = 'request_cancelled';
    case RETURN_REQUESTED = 'return_requested';
    case EXTENSION_REQUESTED = 'extension_requested';
    case LOANED = 'loaned';
    case RETURNED = 'returned';
    case LOAN_EXTENDED = 'loan_extended';
    case RENEWED = 'renewed';
    case INSPECTED = 'inspected';
    case MAINTENANCE_OPENED = 'maintenance_opened';
    case MAINTENANCE_UPDATED = 'maintenance_updated';
    case MAINTENANCE_COMPLETED = 'maintenance_completed';
    case MARKED_LOST = 'marked_lost';
    case FOUND = 'found';
    case RETIRED = 'retired';
    case SCAN_MISMATCH = 'scan_mismatch';
    case MANUAL_CORRECTION = 'manual_correction';

    // Blueprint v1.0 — nilai baru (kolom DB bertipe varchar, aman ditambah).
    case QR_PRINTED = 'qr_printed';
    case QR_REPRINTED = 'qr_reprinted';
    case MAINTENANCE_APPROVED = 'maintenance_approved';
    case MAINTENANCE_REJECTED = 'maintenance_rejected';

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
