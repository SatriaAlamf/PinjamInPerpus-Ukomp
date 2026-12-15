<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Device token user-level agar Guest dapat menerima push (Phase 4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            if (! Schema::hasColumn('device_tokens', 'user_id')) {
                $table->foreignId('user_id')->nullable()->after('id')
                    ->constrained('users')->nullOnDelete();
                $table->index(['user_id', 'is_active'], 'idx_device_tokens_user');
            }
        });

        if (Schema::hasTable('members')) {
            DB::table('device_tokens')
                ->whereNull('user_id')
                ->whereNotNull('member_id')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        $userId = DB::table('members')->where('id', $row->member_id)->value('user_id');

                        if ($userId) {
                            DB::table('device_tokens')
                                ->where('id', $row->id)
                                ->update(['user_id' => $userId]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->dropIndex('idx_device_tokens_user');
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
