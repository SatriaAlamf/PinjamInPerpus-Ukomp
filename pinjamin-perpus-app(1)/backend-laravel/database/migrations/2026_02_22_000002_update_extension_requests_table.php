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
        Schema::table('extension_requests', function (Blueprint $table) {
            // Add new_due_date if not exists (for approved new date)
            if (!Schema::hasColumn('extension_requests', 'new_due_date')) {
                $table->date('new_due_date')->nullable()->after('requested_due_date');
            }
            // Add requested_days column for explicit days requested
            if (!Schema::hasColumn('extension_requests', 'requested_days')) {
                $table->integer('requested_days')->default(7)->after('extension_days');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extension_requests', function (Blueprint $table) {
            $table->dropColumn(['new_due_date', 'requested_days']);
        });
    }
};
