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
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->onDelete('cascade');
            $table->string('title');
            $table->text('message');
            // Use string for SQLite compatibility, enum for MySQL
            if (DB::getDriverName() === 'sqlite') {
                $table->string('type');
            } else {
                $table->enum('type', [
                    'due_reminder',
                    'borrow_success',
                    'return_success',
                    'new_book',
                    'promo',
                    'system',
                    'announcement',
                    'extension_approved',
                    'extension_rejected',
                    'registration_approved',
                    'registration_rejected',
                    'general',
                    'warning',
                    'fine',
                    'loan',
                    'return',
                ]);
            }
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
            
            $table->index('is_read');
            $table->index('type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
