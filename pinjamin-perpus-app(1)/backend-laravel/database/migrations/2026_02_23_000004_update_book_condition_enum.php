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
        DB::statement("
            ALTER TABLE `borrowings`
            MODIFY `book_condition` ENUM('good', 'damaged', 'lost') NULL DEFAULT NULL
        ");
    }
};
