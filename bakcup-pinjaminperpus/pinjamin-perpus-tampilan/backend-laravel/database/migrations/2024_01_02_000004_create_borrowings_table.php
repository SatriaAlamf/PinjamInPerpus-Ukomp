<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('borrowings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->onDelete('cascade');
            $table->foreignId('book_id')->constrained('books')->onDelete('cascade');
            $table->date('borrow_date');
            $table->date('due_date');
            $table->date('return_date')->nullable();
            // Include all status values for SQLite compatibility
            if (DB::getDriverName() === 'sqlite') {
                $table->string('status')->default('pending');
            } else {
                $table->enum('status', ['pending', 'active', 'returned', 'overdue', 'waiting_return', 'cancelled'])->default('pending');
            }
            $table->integer('fine')->default(0);
            if (DB::getDriverName() === 'sqlite') {
                $table->string('book_condition')->nullable();
            } else {
                $table->enum('book_condition', ['good', 'fair', 'poor', 'damaged', 'lost'])->nullable();
            }
            $table->foreignId('processed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->text('notes')->nullable();
            $table->timestamps();
            
            $table->index('status');
            $table->index('borrow_date');
            $table->index('due_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('borrowings');
    }
};
