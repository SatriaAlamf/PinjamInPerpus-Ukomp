<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds FCM token fields to members table for Firebase Cloud Messaging.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('fcm_token', 500)->nullable()->after('fines');
            $table->string('device_type', 20)->nullable()->after('fcm_token');
            $table->timestamp('fcm_token_updated_at')->nullable()->after('device_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['fcm_token', 'device_type', 'fcm_token_updated_at']);
        });
    }
};
