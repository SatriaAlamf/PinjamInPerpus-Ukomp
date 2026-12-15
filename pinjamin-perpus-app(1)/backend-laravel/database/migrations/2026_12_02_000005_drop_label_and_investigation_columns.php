<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Blueprint v1.0 — Fase 10: pemanggasan kolom modul label.
 *
 * - `label_status`      : modul label dihapus; pencetakan QR kini event
 *                         `qr_printed`/`qr_reprinted` dari daftar eksemplar.
 * - `needs_investigation` + `investigation_opened_at`:
 *                         flag otomatis dihapus (K-3) — keputusan hilang
 *                         ditindaklanjuti petugas lewat laporan opname.
 *
 * Nilai historis TIDAK dipindahkan — riwayat tetap terbaca dari event.
 */
return new class extends Migration
{
    public function up(): void
    {
        // SQLite menolak drop kolom yang masih dirujuk index — drop index
        // dulu bila ada (cek eksplisit; Blueprint menunda eksekusi sehingga
        // try/catch di sekitar dropIndex tidak menjangkau error).
        if (Schema::hasColumn('book_copies', 'label_status') && $this->indexExists('book_copies', 'idx_book_copies_label')) {
            Schema::table('book_copies', fn (Blueprint $table) => $table->dropIndex('idx_book_copies_label'));
        }

        if (Schema::hasColumn('book_copies', 'needs_investigation') && $this->indexExists('book_copies', 'idx_book_copies_investigation')) {
            Schema::table('book_copies', fn (Blueprint $table) => $table->dropIndex('idx_book_copies_investigation'));
        }

        Schema::table('book_copies', function (Blueprint $table) {
            foreach (['label_status', 'needs_investigation', 'investigation_opened_at'] as $column) {
                if (Schema::hasColumn('book_copies', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        if (DB::getDriverName() === 'mysql') {
            return DB::selectOne(
                'SELECT COUNT(*) as total FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                [$table, $index]
            )->total > 0;
        }

        return DB::selectOne(
            "SELECT COUNT(*) as total FROM sqlite_master WHERE type = 'index' AND name = ?",
            [$index]
        )->total > 0;
    }

    public function down(): void
    {
        Schema::table('book_copies', function (Blueprint $table) {
            if (! Schema::hasColumn('book_copies', 'label_status')) {
                $table->string('label_status', 20)->default('pending')->after('condition');
            }
            if (! Schema::hasColumn('book_copies', 'needs_investigation')) {
                $table->boolean('needs_investigation')->default(false)->after('replacement_price');
            }
            if (! Schema::hasColumn('book_copies', 'investigation_opened_at')) {
                $table->timestamp('investigation_opened_at')->nullable()->after('needs_investigation');
            }
        });
    }
};
