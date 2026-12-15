<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moderasi komunitas (Phase 5): kasus, aksi, restriksi, banding.
 * Urutan pembuatan mengikuti dependensi FK: cases → actions → restrictions → appeals → reports.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('moderation_cases')) {
            Schema::create('moderation_cases', function (Blueprint $table) {
                $table->id();
                $table->string('case_code', 20)->unique();
                $table->string('subject_type', 32);
                $table->unsignedBigInteger('subject_id');
                $table->foreignId('subject_owner_id')->nullable()
                    ->constrained('users')->nullOnDelete();
                $table->enum('status', ['open', 'in_review', 'resolved', 'dismissed'])->default('open');
                $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal');
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('reports_count')->default(0);
                $table->timestamp('opened_at')->useCurrent();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->index(['subject_type', 'subject_id', 'status'], 'idx_cases_active_target');
                $table->index(['status', 'priority', 'opened_at'], 'idx_cases_queue');
            });
        }

        if (! Schema::hasTable('moderation_actions')) {
            Schema::create('moderation_actions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('case_id')->nullable()->constrained('moderation_cases')->nullOnDelete();
                $table->foreignId('moderator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->enum('action', [
                    'no_violation',
                    'warning',
                    'hide_content',
                    'delete_content',
                    'restrict_feature',
                    'suspend_account',
                    'reverse_action',
                ]);
                $table->string('target_type', 32);
                $table->unsignedBigInteger('target_id');
                $table->foreignId('target_owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reason_code', 32);
                $table->string('reason_text', 1000);
                $table->json('target_snapshot')->nullable();
                $table->json('previous_state')->nullable();
                $table->json('new_state')->nullable();
                $table->unsignedBigInteger('reversed_action_id')->nullable();
                $table->unsignedBigInteger('restriction_id')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['case_id', 'created_at'], 'idx_actions_case');
                $table->index(['target_type', 'target_id'], 'idx_actions_target');
            });
        }

        if (! Schema::hasTable('user_restrictions')) {
            Schema::create('user_restrictions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->enum('type', ['warning', 'comment', 'social_interaction', 'account_suspend']);
                $table->string('reason_code', 32);
                $table->string('reason_text', 500)->nullable();
                $table->unsignedBigInteger('moderation_action_id')->nullable();
                $table->foreignId('imposed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('starts_at')->useCurrent();
                $table->timestamp('ends_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['user_id', 'is_active', 'ends_at'], 'idx_restrictions_effective');
                $table->index(['type', 'is_active'], 'idx_restrictions_type');
            });
        }

        if (! Schema::hasTable('moderation_appeals')) {
            Schema::create('moderation_appeals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('moderation_action_id');
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->text('message');
                $table->enum('status', ['pending', 'accepted', 'rejected'])->default('pending');
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('decision_note', 1000)->nullable();
                $table->timestamps();

                $table->unique(['moderation_action_id', 'user_id'], 'uq_appeals_action_user');
                $table->index(['status', 'created_at'], 'idx_appeals_queue');
            });
        }

        if (! Schema::hasTable('content_reports')) {
            Schema::create('content_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
                $table->string('reportable_type', 32);
                $table->unsignedBigInteger('reportable_id');
                $table->string('reason_code', 32);
                $table->string('reason_text', 500)->nullable();
                $table->enum('status', ['pending', 'triaged', 'resolved', 'rejected'])->default('pending');
                $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal');
                $table->foreignId('case_id')->nullable()->constrained('moderation_cases')->nullOnDelete();
                $table->timestamps();

                $table->unique(['reporter_id', 'reportable_type', 'reportable_id'], 'uq_reports_once');
                $table->index(['status', 'priority', 'created_at'], 'idx_reports_queue');
                $table->index(['reportable_type', 'reportable_id'], 'idx_reports_target');
            });
        } else {
            // Tabel lama (jika ada) tanpa case_id: tambahkan kolom yang hilang.
            Schema::table('content_reports', function (Blueprint $table) {
                if (! Schema::hasColumn('content_reports', 'case_id')) {
                    $table->unsignedBigInteger('case_id')->nullable()->after('priority');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_reports');
        Schema::dropIfExists('moderation_appeals');
        Schema::dropIfExists('user_restrictions');
        Schema::dropIfExists('moderation_actions');
        Schema::dropIfExists('moderation_cases');
    }
};
