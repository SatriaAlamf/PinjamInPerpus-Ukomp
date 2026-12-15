<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi user-level (Phase 4, D-6).
 *
 * `user_id` menjadi pemilik kanonik baru agar Guest (tanpa baris members)
 * dapat menerima notifikasi sosial. `member_id` dipertahankan nullable
 * selama transisi supaya klien lama tetap bekerja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            if (! Schema::hasColumn('notifications', 'user_id')) {
                $table->foreignId('user_id')->nullable()->after('id')
                    ->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('notifications', 'category')) {
                $table->string('category', 20)->default('system')->after('type');
            }

            if (! Schema::hasColumn('notifications', 'group_key')) {
                $table->string('group_key', 64)->nullable()->after('category');
            }

            if (! Schema::hasColumn('notifications', 'deep_link')) {
                $table->string('deep_link', 255)->nullable()->after('group_key');
            }
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->foreignId('member_id')->nullable()->change();
        });

        if (! $this->indexExists('notifications', 'idx_notifications_user_category')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->index(['user_id', 'category', 'is_read', 'created_at'], 'idx_notifications_user_category');
                $table->index(['user_id', 'group_key'], 'idx_notifications_user_group');
            });
        }

        $this->backfillUsers();
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('idx_notifications_user_category');
            $table->dropIndex('idx_notifications_user_group');
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['category', 'group_key', 'deep_link']);
        });
    }

    private function backfillUsers(): void
    {
        if (! Schema::hasTable('members')) {
            return;
        }

        DB::table('notifications')
            ->whereNull('user_id')
            ->whereNotNull('member_id')
            ->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $userId = DB::table('members')->where('id', $row->member_id)->value('user_id');

                    if ($userId) {
                        DB::table('notifications')
                            ->where('id', $row->id)
                            ->update(['user_id' => $userId]);
                    }
                }
            });
    }

    private function indexExists(string $table, string $index): bool
    {
        $connection = Schema::getConnection();

        if ($connection->getDriverName() !== 'mysql') {
            return false;
        }

        $database = $connection->getDatabaseName();

        return DB::table('information_schema.statistics')
            ->where('table_schema', $database)
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};
