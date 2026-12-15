<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fine_transactions', function (Blueprint $table) {
            $table->enum('method', ['manual', 'midtrans', 'xendit'])->change();
        });
    }

    public function down(): void
    {
        Schema::table('fine_transactions', function (Blueprint $table) {
            $table->enum('method', ['manual', 'midtrans'])->change();
        });
    }
};
