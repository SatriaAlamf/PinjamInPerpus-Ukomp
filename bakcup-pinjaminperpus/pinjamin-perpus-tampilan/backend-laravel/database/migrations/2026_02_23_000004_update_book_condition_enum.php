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
        // SQLite doesn't support MODIFY COLUMN or ENUM - skip for testing
        if (DB::getDriverName() === 'sqlite') {
            return;
        }
        DB::statement("
            ALTER TABLE `borrowings`
            MODIFY `book_condition` ENUM('good', 'fair', 'poor', 'damaged', 'lost') NULL DEFAULT NULL
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }
        DB::statement("
            ALTER TABLE `borrowings`
            MODIFY `book_condition` ENUM('good', 'damaged', 'lost') NULL DEFAULT NULL
        ");
    }
};
