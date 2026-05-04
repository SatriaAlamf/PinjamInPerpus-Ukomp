<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('fine_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('payment_code', 50)->unique();
            $table->foreignId('fine_case_id')->constrained('fine_cases')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->enum('method', ['manual', 'midtrans']);
            $table->enum('status', ['pending', 'paid', 'failed', 'expired', 'cancelled'])->default('pending');
            $table->integer('requested_amount')->default(0);
            $table->integer('paid_amount')->default(0);
            $table->string('currency', 3)->default('IDR');
            $table->string('manual_method', 60)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('processed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            // Gateway metadata
            $table->string('gateway_provider', 30)->nullable();
            $table->string('gateway_order_id', 80)->nullable()->unique();
            $table->string('gateway_transaction_id', 100)->nullable();
            $table->string('gateway_payment_type', 60)->nullable();
            $table->json('gateway_raw_response')->nullable();

            $table->timestamps();

            $table->index(['fine_case_id', 'status']);
            $table->index(['member_id', 'status']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fine_transactions');
    }
};
