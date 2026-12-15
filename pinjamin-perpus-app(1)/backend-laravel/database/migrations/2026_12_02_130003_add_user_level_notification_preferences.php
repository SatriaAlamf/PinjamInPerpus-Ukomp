<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Preferensi channel user-level + matriks preferensi per kategori.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table) {
            if (! Schema::hasColumn('notification_preferences', 'user_id')) {
                $table->foreignId('user_id')->nullable()->after('id')
                    ->constrained('users')->nullOnDelete();
                $table->unique('user_id', 'uq_notif_prefs_user');
            }
        });

        if (Schema::hasTable('members')) {
            DB::table('notification_preferences')
                ->whereNull('user_id')
                ->whereNotNull('member_id')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        $userId = DB::table('members')->where('id', $row->member_id)->value('user_id');

                        if ($userId) {
                            DB::table('notification_preferences')
                                ->where('id', $row->id)
                                ->update(['user_id' => $userId]);
                        }
                    }
                });
        }

        if (! Schema::hasTable('notification_category_preferences')) {
            Schema::create('notification_category_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('category', 20);
                $table->boolean('in_app')->default(true);
                $table->boolean('push')->default(true);
                $table->boolean('email')->default(false);
                $table->timestamps();

                $table->unique(['user_id', 'category'], 'uq_notif_category_user');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_category_preferences');

        Schema::table('notification_preferences', function (Blueprint $table) {
            $table->dropUnique('uq_notif_prefs_user');
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
