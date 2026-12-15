<?php

use Illuminate\Database\Migrations\Migration;
use App\Services\Circulation\BlueprintDataMigrator;

return new class extends Migration
{
    /**
     * Blueprint Eksemplar v1.0 — Fase 2: migrasi data.
     *
     * Menjalankan BlueprintDataMigrator (kondisi 5->3, pemetaan
     * pending_label per kasus, sinkronisasi cache stok). Idempoten:
     * dijalankan ulang pada data yang sudah termigrasi = no-op.
     * Laporan dry-run tersedia via `php artisan copies:migrate-blueprint --dry-run`.
     */
    public function up(): void
    {
        app(BlueprintDataMigrator::class)->migrate();
    }

    public function down(): void
    {
        // Migrasi data sengaja tidak dibalik otomatis: status asli tersimpan
        // di metadata event (migration=blueprint-v1) sehingga pemulihan
        // manual tetap memungkinkan, tetapi rollback butuh keputusan pemilik.
    }
};
