<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // SQLite doesn't support MODIFY COLUMN or ENUM - skip for testing
        if (DB::getDriverName() === 'sqlite') {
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
            return;
        }
        // Revert back to original status values
        DB::statement("ALTER TABLE borrowings MODIFY COLUMN status ENUM('pending', 'active', 'returned', 'overdue') DEFAULT 'pending'");
    }
};
