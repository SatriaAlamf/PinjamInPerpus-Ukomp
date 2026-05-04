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
        Schema::create('fine_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fine_case_id')->constrained('fine_cases')->cascadeOnDelete();
            $table->enum('type', ['late', 'damage', 'lost', 'additional']);
            $table->enum('calculation_mode', ['per_day', 'fixed', 'percentage', 'replacement_cost', 'custom'])->default('fixed');
            $table->string('description');
            $table->integer('quantity')->default(1);
            $table->integer('unit_amount')->default(0);
            $table->decimal('percentage', 5, 2)->nullable();
            $table->integer('reference_value')->nullable();
            $table->integer('amount')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['fine_case_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fine_charges');
    }
};
