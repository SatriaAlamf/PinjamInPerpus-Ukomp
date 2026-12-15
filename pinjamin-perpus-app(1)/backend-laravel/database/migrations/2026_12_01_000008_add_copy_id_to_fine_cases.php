<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Denda dapat dikaitkan ke eksemplar tertentu.
     * Nullable agar denda lama tetap valid.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('fine_cases', 'book_copy_id')) {
            Schema::table('fine_cases', function (Blueprint $table) {
                $table->unsignedBigInteger('book_copy_id')->nullable();
            });
        }

        if (!$this->indexExists('fine_cases', 'idx_fine_cases_copy')) {
            Schema::table('fine_cases', function (Blueprint $table) {
                $table->index('book_copy_id', 'idx_fine_cases_copy');
            });
        }

        if (DB::getDriverName() === 'mysql' && !$this->foreignKeyExists('fine_cases', 'fk_fine_cases_copy')) {
            Schema::table('fine_cases', function (Blueprint $table) {
                $table->foreign('book_copy_id', 'fk_fine_cases_copy')
                    ->references('id')->on('book_copies')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' && $this->foreignKeyExists('fine_cases', 'fk_fine_cases_copy')) {
            Schema::table('fine_cases', function (Blueprint $table) {
                $table->dropForeign('fk_fine_cases_copy');
            });
        }

        if ($this->indexExists('fine_cases', 'idx_fine_cases_copy')) {
            Schema::table('fine_cases', function (Blueprint $table) {
                $table->dropIndex('idx_fine_cases_copy');
            });
        }

        if (Schema::hasColumn('fine_cases', 'book_copy_id')) {
            Schema::table('fine_cases', function (Blueprint $table) {
                $table->dropColumn('book_copy_id');
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        try {
            if (DB::getDriverName() === 'sqlite') {
                $rows = DB::select("PRAGMA index_list('{$table}')");
                foreach ($rows as $row) {
                    if (($row->name ?? null) === $index) {
                        return true;
                    }
                }

                return false;
            }

            $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$index]);

            return count($rows) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function foreignKeyExists(string $table, string $fk): bool
    {
        try {
            $rows = DB::select(
                'SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS '
                . 'WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
                [$table, $fk]
            );

            return count($rows) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }
};
