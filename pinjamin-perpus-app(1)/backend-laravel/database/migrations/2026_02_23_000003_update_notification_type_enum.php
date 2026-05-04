<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // SQLite does not support MODIFY ENUM syntax.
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

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // No-op for sqlite.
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
                'registration_rejected'
            ) NOT NULL
        ");
    }
};
