<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Blueprint Eksemplar v1.0 — Fase 2: penyelarasan skema.
     *
     * Prinsip (rencana revisi §7.6): kolom baru bersifat aditif/nullable,
     * nilai enum lama DIPERTAHANKAN di definisi kolom agar data historis
     * tetap terbaca; penghapusan nilai/kolom lama dilakukan di Fase 10.
     *
     * 1. copy_maintenance  — kolom approval blueprint §16.4.
     * 2. inspection_sessions — started_by/completed_by + scope 'rack'.
     * 3. copy_inspections  — hasil 'wrong_location' (§11.3).
     * 4. borrowings        — return_idempotency_key (§17-14, check-in replay).
     */
    public function up(): void
    {
        // 1. copy_maintenance — struktur persetujuan Admin (K-4).
        Schema::table('copy_maintenance', function (Blueprint $table) {
            if (! Schema::hasColumn('copy_maintenance', 'approval_status')) {
                $table->enum('approval_status', ['pending_approval', 'approved', 'rejected'])
                    ->nullable()->after('severity');
                $table->unsignedBigInteger('approved_by')->nullable()->after('approval_status');
                $table->timestamp('approved_at')->nullable()->after('approved_by');
                $table->string('approval_note', 500)->nullable()->after('approved_at');
                $table->enum('repair_status', ['reported', 'in_progress', 'completed', 'pending_retirement'])
                    ->nullable()->after('approval_note');
                $table->text('repair_notes')->nullable()->after('repair_status');
                $table->enum('final_condition', ['good', 'fair', 'damaged'])->nullable()->after('repair_notes');
                $table->json('evidence_photos')->nullable()->after('final_condition');
                $table->unsignedBigInteger('completed_by')->nullable()->after('evidence_photos');

                $table->index('approval_status', 'idx_copy_maintenance_approval');
                $table->index('repair_status', 'idx_copy_maintenance_repair');
            }
        });

        // 2. inspection_sessions — pelaku sesi + cakupan rak (K-3).
        Schema::table('inspection_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('inspection_sessions', 'started_by')) {
                $table->unsignedBigInteger('started_by')->nullable()->after('assigned_to');
                $table->unsignedBigInteger('completed_by')->nullable()->after('started_by');
            }
        });

        if (Schema::hasTable('inspection_sessions')) {
            // Tambah nilai 'rack' pada scope_type; nilai lama dipertahankan
            // agar sesi historis (category/custom) tetap terbaca.
            // (SQLite pada test tidak menegakkan enum — alter hanya untuk MySQL.)
            if (DB::getDriverName() === 'mysql') {
                DB::statement(
                    "ALTER TABLE inspection_sessions MODIFY scope_type ".
                    "ENUM('all','category','location','custom','rack') NOT NULL DEFAULT 'all'"
                );
            }
        }

        // 3. copy_inspections — tambah hasil wrong_location; 'skipped'
        //    dipertahankan di definisi untuk baris historis (D-Q4: tidak
        //    lagi ditawarkan di UI/baru).
        if (Schema::hasTable('copy_inspections')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement(
                    "ALTER TABLE copy_inspections MODIFY result ".
                    "ENUM('found','not_found','skipped','damaged','wrong_location') NOT NULL"
                );
            }
        }

        // 4. borrowings — kunci idempotensi pengembalian (§17-14).
        Schema::table('borrowings', function (Blueprint $table) {
            if (! Schema::hasColumn('borrowings', 'return_idempotency_key')) {
                $table->string('return_idempotency_key', 64)->nullable()->after('checkout_key');
                $table->index('return_idempotency_key', 'idx_borrowings_return_idem');
            }
        });
    }

    public function down(): void
    {
        Schema::table('borrowings', function (Blueprint $table) {
            if (Schema::hasColumn('borrowings', 'return_idempotency_key')) {
                $table->dropIndex('idx_borrowings_return_idem');
                $table->dropColumn('return_idempotency_key');
            }
        });

        if (Schema::hasTable('copy_inspections') && DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE copy_inspections MODIFY result ".
                "ENUM('found','not_found','skipped','damaged') NOT NULL"
            );
        }

        if (Schema::hasTable('inspection_sessions') && DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE inspection_sessions MODIFY scope_type ".
                "ENUM('all','category','location','custom') NOT NULL DEFAULT 'all'"
            );
        }

        Schema::table('inspection_sessions', function (Blueprint $table) {
            if (Schema::hasColumn('inspection_sessions', 'started_by')) {
                $table->dropColumn(['started_by', 'completed_by']);
            }
        });

        Schema::table('copy_maintenance', function (Blueprint $table) {
            if (Schema::hasColumn('copy_maintenance', 'approval_status')) {
                $table->dropIndex('idx_copy_maintenance_approval');
                $table->dropIndex('idx_copy_maintenance_repair');
                $table->dropColumn([
                    'approval_status', 'approved_by', 'approved_at', 'approval_note',
                    'repair_status', 'repair_notes', 'final_condition',
                    'evidence_photos', 'completed_by',
                ]);
            }
        });
    }
};
