<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Blueprint v1.0 Fase 1 — kolom lokasi pada event eksemplar.
     *
     * Aditif dan nullable: tidak mengubah data maupun perilaku existing.
     * Sengaja TIDAK memakai foreign key karena book_copy_events adalah
     * tabel audit append-only — id lokasi historis harus tetap terbaca
     * meskipun lokasi suatu saat dibersihkan.
     */
    public function up(): void
    {
        Schema::table('book_copy_events', function (Blueprint $table) {
            if (! Schema::hasColumn('book_copy_events', 'old_location_id')) {
                $table->unsignedBigInteger('old_location_id')->nullable()->after('to_condition');
                $table->unsignedBigInteger('new_location_id')->nullable()->after('old_location_id');
                $table->index('new_location_id', 'idx_book_copy_events_new_location');
            }
        });
    }

    public function down(): void
    {
        Schema::table('book_copy_events', function (Blueprint $table) {
            if (Schema::hasColumn('book_copy_events', 'old_location_id')) {
                $table->dropIndex('idx_book_copy_events_new_location');
                $table->dropColumn(['old_location_id', 'new_location_id']);
            }
        });
    }
};
