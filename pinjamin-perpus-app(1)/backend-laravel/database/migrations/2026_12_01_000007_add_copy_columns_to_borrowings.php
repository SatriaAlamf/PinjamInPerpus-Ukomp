<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom eksemplar pada borrowings.
     *
     * Aditif dan nullable: data lama tetap valid (book_copy_id NULL).
     * Anti double-loan dijaga generated column `active_copy_id` + unique index
     * (MySQL). Pada SQLite, generated column dilewati dan aturan dijaga service.
     *
     * Tidak ada kolom reservasi (keputusan D-09).
     */
    public function up(): void
    {
        Schema::table('borrowings', function (Blueprint $table) {
            if (!Schema::hasColumn('borrowings', 'book_copy_id')) {
                $table->unsignedBigInteger('book_copy_id')->nullable();
            }
            if (!Schema::hasColumn('borrowings', 'loan_batch_id')) {
                $table->char('loan_batch_id', 26)->nullable();
            }
            if (!Schema::hasColumn('borrowings', 'checkout_key')) {
                $table->string('checkout_key', 64)->nullable();
            }
            if (!Schema::hasColumn('borrowings', 'requested_copy_code')) {
                $table->string('requested_copy_code', 24)->nullable();
            }
            if (!Schema::hasColumn('borrowings', 'outcome')) {
                $table->enum('outcome', [
                    'returned_good', 'returned_damaged', 'lost', 'cancelled',
                ])->nullable();
            }
        });

        if ($this->isMySql() && !Schema::hasColumn('borrowings', 'active_copy_id')) {
            DB::statement(
                "ALTER TABLE `borrowings` ADD COLUMN `active_copy_id` BIGINT UNSIGNED "
                . "GENERATED ALWAYS AS (CASE WHEN `status` IN "
                . "('pending','active','overdue','waiting_return') "
                . "THEN `book_copy_id` ELSE NULL END) STORED"
            );
            DB::statement(
                'ALTER TABLE `borrowings` ADD UNIQUE KEY `uq_borrowings_active_copy` (`active_copy_id`)'
            );
        }

        if (!$this->indexExists('borrowings', 'idx_borrowings_copy')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->index('book_copy_id', 'idx_borrowings_copy');
            });
        }

        if (!$this->indexExists('borrowings', 'idx_borrowings_batch')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->index('loan_batch_id', 'idx_borrowings_batch');
            });
        }

        if (!$this->indexExists('borrowings', 'uq_borrowings_checkout_item')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->unique(['checkout_key', 'book_copy_id'], 'uq_borrowings_checkout_item');
            });
        }

        if ($this->isMySql() && !$this->foreignKeyExists('borrowings', 'fk_borrowings_copy')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->foreign('book_copy_id', 'fk_borrowings_copy')
                    ->references('id')->on('book_copies')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if ($this->isMySql() && $this->foreignKeyExists('borrowings', 'fk_borrowings_copy')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->dropForeign('fk_borrowings_copy');
            });
        }

        if ($this->indexExists('borrowings', 'uq_borrowings_checkout_item')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->dropUnique('uq_borrowings_checkout_item');
            });
        }

        if ($this->indexExists('borrowings', 'idx_borrowings_copy')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->dropIndex('idx_borrowings_copy');
            });
        }

        if ($this->indexExists('borrowings', 'idx_borrowings_batch')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->dropIndex('idx_borrowings_batch');
            });
        }

        if ($this->isMySql() && $this->indexExists('borrowings', 'uq_borrowings_active_copy')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->dropUnique('uq_borrowings_active_copy');
            });
        }

        // active_copy_id harus dihapus SEBELUM book_copy_id (dependency generated column).
        $columns = ['loan_batch_id', 'checkout_key', 'requested_copy_code', 'outcome'];
        if ($this->isMySql()) {
            $columns[] = 'active_copy_id';
        }
        $columns[] = 'book_copy_id';

        foreach ($columns as $column) {
            if (!Schema::hasColumn('borrowings', $column)) {
                continue;
            }
            Schema::table('borrowings', function (Blueprint $table) use ($column) {
                $table->dropColumn($column);
            });
        }
    }

    private function isMySql(): bool
    {
        return DB::getDriverName() === 'mysql';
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
        if (! $this->isMySql()) {
            return false;
        }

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
