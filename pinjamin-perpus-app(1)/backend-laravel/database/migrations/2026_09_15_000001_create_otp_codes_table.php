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
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->string('otp_hash', 64)->comment('HMAC-SHA256 hash of 6-digit OTP');
            $table->enum('purpose', ['email_verification', 'password_reset']);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(5);
            $table->timestamp('resend_available_at')->comment('Cooldown timer 60s');
            $table->timestamp('expires_at')->comment('Valid 5 minutes');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['email', 'purpose'], 'idx_otp_email_purpose');
            $table->index(['user_id', 'purpose'], 'idx_otp_user_purpose');
            $table->index('expires_at', 'idx_otp_expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('otp_codes');
    }
};
