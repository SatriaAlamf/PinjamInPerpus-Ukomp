<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Salinan fisik buku (BookCopy).
     *
     * Tiga dimensi terpisah: circulation_status, condition, label_status.
     * TIDAK ada status `reserved` dan TIDAK ada kolom reservasi (keputusan D-09).
     * Identitas (ulid, copy_code, copy_seq) imutabel di level aplikasi.
     */
    public function up(): void
    {
        if (Schema::hasTable('book_copies')) {
            return;
        }

        Schema::create('book_copies', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique('uq_book_copies_ulid');
            $table->string('copy_code', 24)->unique('uq_book_copies_code');
            $table->unsignedBigInteger('book_id');
            $table->unsignedSmallInteger('copy_seq');
            $table->unsignedBigInteger('location_id')->nullable();

            $table->enum('circulation_status', [
                'pending_label', 'available', 'on_loan', 'maintenance', 'lost', 'retired',
            ])->default('pending_label');

            $table->enum('condition', [
                'excellent', 'good', 'fair', 'poor', 'damaged',
            ])->default('good');

            $table->enum('label_status', [
                'pending', 'printed', 'applied', 'damaged',
            ])->default('pending');

            $table->date('acquired_at')->nullable();
            $table->enum('acquisition_source', [
                'purchase', 'donation', 'transfer', 'other',
            ])->nullable();
            $table->unsignedInteger('acquisition_price')->nullable();
            $table->unsignedInteger('replacement_price')->nullable();

            $table->boolean('needs_investigation')->default(false);
            $table->timestamp('investigation_opened_at')->nullable();

            $table->timestamp('lost_reported_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->string('retired_reason', 255)->nullable();
            $table->timestamp('last_inspected_at')->nullable();
            $table->text('notes')->nullable();

            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['book_id', 'copy_seq'], 'uq_book_copies_book_seq');
            $table->index(['book_id', 'circulation_status'], 'idx_book_copies_book_status');
            $table->index('circulation_status', 'idx_book_copies_status');
            $table->index('condition', 'idx_book_copies_condition');
            $table->index('location_id', 'idx_book_copies_location');
            $table->index('label_status', 'idx_book_copies_label');
            $table->index('needs_investigation', 'idx_book_copies_investigation');

            $table->foreign('book_id', 'fk_book_copies_book')
                ->references('id')->on('books')
                ->restrictOnDelete();

            $table->foreign('location_id', 'fk_book_copies_location')
                ->references('id')->on('locations')
                ->nullOnDelete();

            $table->foreign('created_by', 'fk_book_copies_created_by')
                ->references('id')->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_copies');
    }
};
