<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Blueprint Eksemplar v1.0 §10 (K-4): perluas enum status kasus
 * pemeliharaan dengan nilai alur approval Admin.
 *
 * SQLite (test) sudah tercakup oleh perubahan migrasi create asli;
 * ALTER hanya untuk MySQL produksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::getConnection()->statement(
            "ALTER TABLE copy_maintenance MODIFY status ENUM(
                'reported', 'assessed', 'in_progress', 'completed', 'unrepairable', 'cancelled',
                'pending_approval', 'approved', 'rejected', 'pending_retirement'
            ) NOT NULL DEFAULT 'reported'"
        );
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::getConnection()->statement(
            "ALTER TABLE copy_maintenance MODIFY status ENUM(
                'reported', 'assessed', 'in_progress', 'completed', 'unrepairable', 'cancelled'
            ) NOT NULL DEFAULT 'reported'"
        );
    }
};
