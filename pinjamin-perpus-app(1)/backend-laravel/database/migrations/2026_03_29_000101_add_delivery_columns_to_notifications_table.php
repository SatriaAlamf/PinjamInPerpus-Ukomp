<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('event_type', 80)->nullable()->after('type');
            $table->string('channel', 100)->nullable()->after('event_type');
            $table->enum('delivery_status', ['pending', 'sent', 'failed'])->default('pending')->after('channel');
            $table->timestamp('sent_at')->nullable()->after('delivery_status');
            $table->timestamp('failed_at')->nullable()->after('sent_at');
            $table->text('error_message')->nullable()->after('failed_at');
            $table->string('idempotency_key', 191)->nullable()->after('error_message');

            $table->index(['member_id', 'delivery_status']);
            $table->index('event_type');
            $table->unique('idempotency_key');
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropIndex(['member_id', 'delivery_status']);
            $table->dropIndex(['event_type']);
            $table->dropColumn([
                'event_type',
                'channel',
                'delivery_status',
                'sent_at',
                'failed_at',
                'error_message',
                'idempotency_key',
            ]);
        });
    }
};
