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
            // SQLite does not support MODIFY COLUMN ENUM syntax.
            return;
        }

        // Update the status enum to include 'waiting_return' and 'cancelled'
        DB::statement("ALTER TABLE borrowings MODIFY COLUMN status ENUM('pending', 'active', 'returned', 'overdue', 'waiting_return', 'cancelled') DEFAULT 'pending'");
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

        // Revert back to original status values
        DB::statement("ALTER TABLE borrowings MODIFY COLUMN status ENUM('pending', 'active', 'returned', 'overdue') DEFAULT 'pending'");
    }
};
