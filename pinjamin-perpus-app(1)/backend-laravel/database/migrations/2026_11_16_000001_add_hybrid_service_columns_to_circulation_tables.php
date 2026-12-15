<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menambahkan kolom yang dibutuhkan Hybrid Library Service tanpa
     * mengubah model stok: books.stock tetap total salinan dan
     * available_stock tetap turunan (tidak ada kolom tersimpan).
     */
    public function up(): void
    {
        Schema::table('borrowings', function (Blueprint $table) {
            // Kanal asal transaksi: web_staff (dibuat staf di meja),
            // mobile (diajukan anggota), system (job/command).
            if (!Schema::hasColumn('borrowings', 'source')) {
                $table->string('source', 20)->default('unknown')->after('status')->index();
            }

            // Kondisi buku saat diserahkan ke anggota. Berbeda dari
            // book_condition yang mencatat kondisi saat dikembalikan.
            // Tanpa baseline ini, sengketa kerusakan tidak bisa dibuktikan.
            if (!Schema::hasColumn('borrowings', 'condition_on_loan')) {
                $table->string('condition_on_loan', 20)->nullable()->after('book_condition');
            }

            // Staf yang menerima pengembalian. Terpisah dari processed_by
            // agar jejak "siapa menyerahkan" vs "siapa menerima" tidak hilang.
            if (!Schema::hasColumn('borrowings', 'received_by')) {
                $table->foreignId('received_by')->nullable()->after('processed_by')
                    ->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('extension_requests', function (Blueprint $table) {
            // Kanal asal pengajuan/perpanjangan. processed_by sudah ada
            // sejak create_extension_requests_table sehingga tidak diulang.
            if (!Schema::hasColumn('extension_requests', 'source')) {
                $table->string('source', 20)->default('unknown')->after('status')->index();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extension_requests', function (Blueprint $table) {
            if (Schema::hasColumn('extension_requests', 'source')) {
                $table->dropIndex(['source']);
                $table->dropColumn('source');
            }
        });

        Schema::table('borrowings', function (Blueprint $table) {
            if (Schema::hasColumn('borrowings', 'received_by')) {
                $table->dropForeign(['received_by']);
                $table->dropColumn('received_by');
            }
            if (Schema::hasColumn('borrowings', 'condition_on_loan')) {
                $table->dropColumn('condition_on_loan');
            }
            if (Schema::hasColumn('borrowings', 'source')) {
                $table->dropIndex(['source']);
                $table->dropColumn('source');
            }
        });
    }
};
