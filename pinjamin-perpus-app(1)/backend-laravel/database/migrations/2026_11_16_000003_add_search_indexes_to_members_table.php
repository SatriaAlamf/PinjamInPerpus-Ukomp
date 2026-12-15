<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Index untuk pencarian anggota di meja. Tanpa ini, pencarian nama
     * dan telepon melakukan full table scan (lihat AUDIT-DATABASE.md §6).
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            if (!$this->hasIndex('members', 'members_name_index')) {
                $table->index('name', 'members_name_index');
            }
            if (!$this->hasIndex('members', 'members_phone_index')) {
                $table->index('phone', 'members_phone_index');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            if ($this->hasIndex('members', 'members_name_index')) {
                $table->dropIndex('members_name_index');
            }
            if ($this->hasIndex('members', 'members_phone_index')) {
                $table->dropIndex('members_phone_index');
            }
        });
    }

    /**
     * Cek keberadaan index tanpa bergantung pada driver.
     */
    private function hasIndex(string $table, string $index): bool
    {
        try {
            return collect(Schema::getIndexes($table))
                ->contains(fn ($i) => ($i['name'] ?? null) === $index);
        } catch (\Throwable) {
            return false;
        }
    }
};
