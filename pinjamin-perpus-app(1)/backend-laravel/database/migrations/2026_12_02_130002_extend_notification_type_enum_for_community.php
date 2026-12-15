<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perluas enum `type` untuk notifikasi komunitas & moderasi.
 * SQLite (dipakai test) menyimpan enum sebagai varchar sehingga dilewati.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("
            ALTER TABLE `notifications`
            MODIFY `type` ENUM(
                'due_reminder',
                'borrow_success',
                'return_success',
                'new_book',
                'promo',
                'system',
                'announcement',
                'extension_approved',
                'extension_rejected',
                'registration_approved',
                'registration_rejected',
                'general',
                'warning',
                'fine',
                'loan',
                'community',
                'moderation'
            ) NOT NULL
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("
            ALTER TABLE `notifications`
            MODIFY `type` ENUM(
                'due_reminder',
                'borrow_success',
                'return_success',
                'new_book',
                'promo',
                'system',
                'announcement',
                'extension_approved',
                'extension_rejected',
                'registration_approved',
                'registration_rejected',
                'general',
                'warning',
                'fine',
                'loan'
            ) NOT NULL
        ");
    }
};
