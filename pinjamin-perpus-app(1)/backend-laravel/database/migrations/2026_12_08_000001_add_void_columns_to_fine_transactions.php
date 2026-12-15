<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak pembatalan pembayaran denda.
 *
 * Void tidak menghapus baris `fine_transactions` (uang sungguhan sudah
 * berpindah dan harus tetap bisa diaudit): status diubah menjadi `cancelled`
 * dan alasan + pelaku + waktunya disimpan di kolom di bawah ini.
 * `FineCase::recalculateAmounts()` hanya menjumlah transaksi berstatus `paid`,
 * sehingga sisa tagihan otomatis kembali setelah void.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fine_transactions', function (Blueprint $table) {
            $table->timestamp('voided_at')->nullable()->after('paid_at');
            $table->foreignId('voided_by_user_id')->nullable()->after('voided_at')
                ->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable()->after('voided_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('fine_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voided_by_user_id');
            $table->dropColumn(['voided_at', 'void_reason']);
        });
    }
};
