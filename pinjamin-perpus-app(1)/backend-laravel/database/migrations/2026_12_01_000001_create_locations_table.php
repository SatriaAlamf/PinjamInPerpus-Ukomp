<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master data lokasi rak.
     *
     * Aditif: tidak menyentuh tabel lain. Kode rak bebas (keputusan D-04),
     * sehingga hanya dibatasi panjang dan keunikan.
     */
    public function up(): void
    {
        if (Schema::hasTable('locations')) {
            return;
        }

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('floor', 20)->nullable();
            $table->string('zone', 20)->nullable();
            $table->string('shelf', 20)->nullable();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active', 'idx_locations_active');
            $table->index('parent_id', 'idx_locations_parent');

            $table->foreign('parent_id', 'fk_locations_parent')
                ->references('id')->on('locations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
