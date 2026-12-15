<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gambar mosaic kategori (Beranda mobile) dan urutan tampilnya.
 *
 * - `cover_path`: berkas gambar yang diunggah staf lewat web-staff (Kategori).
 *   Bila kosong, aplikasi memakai `icon` + `color` sebagai sampul generatif.
 * - `sort_order`: urutan tampil pada grid kategori di Beranda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            if (! Schema::hasColumn('categories', 'cover_path')) {
                $table->string('cover_path')->nullable()->after('color');
            }
            if (! Schema::hasColumn('categories', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(0)->after('cover_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            if (Schema::hasColumn('categories', 'sort_order')) {
                $table->dropColumn('sort_order');
            }
            if (Schema::hasColumn('categories', 'cover_path')) {
                $table->dropColumn('cover_path');
            }
        });
    }
};
