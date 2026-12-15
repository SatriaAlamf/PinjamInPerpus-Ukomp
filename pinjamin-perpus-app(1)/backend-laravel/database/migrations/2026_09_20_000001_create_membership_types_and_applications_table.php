<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Create membership_types table
        if (!Schema::hasTable('membership_types')) {
            Schema::create('membership_types', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('code', 50)->unique();
                $table->text('description')->nullable();
                $table->unsignedInteger('max_books')->default(2);
                $table->unsignedInteger('loan_duration_days')->default(7);
                $table->unsignedInteger('max_renewals')->default(1);
                $table->unsignedInteger('renewal_duration_days')->default(7);
                $table->unsignedInteger('fine_per_day')->default(1000);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            // Seed standard library membership types
            DB::table('membership_types')->insert([
                [
                    'name' => 'Pelajar',
                    'code' => 'SISWA',
                    'description' => 'Keanggotaan siswa SD/SMP/SMA dengan hak pinjam 2 buku selama 7 hari.',
                    'max_books' => 2,
                    'loan_duration_days' => 7,
                    'max_renewals' => 1,
                    'renewal_duration_days' => 7,
                    'fine_per_day' => 1000,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'name' => 'Mahasiswa',
                    'code' => 'MAHASISWA',
                    'description' => 'Keanggotaan mahasiswa perguruan tinggi dengan hak pinjam 3 buku selama 14 hari.',
                    'max_books' => 3,
                    'loan_duration_days' => 14,
                    'max_renewals' => 2,
                    'renewal_duration_days' => 7,
                    'fine_per_day' => 1000,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'name' => 'Dosen / Peneliti',
                    'code' => 'DOSEN',
                    'description' => 'Keanggotaan tenaga pendidik dan periset dengan hak pinjam 5 buku selama 30 hari.',
                    'max_books' => 5,
                    'loan_duration_days' => 30,
                    'max_renewals' => 3,
                    'renewal_duration_days' => 14,
                    'fine_per_day' => 1000,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'name' => 'Umum',
                    'code' => 'UMUM',
                    'description' => 'Keanggotaan masyarakat umum dengan hak pinjam 2 buku selama 7 hari.',
                    'max_books' => 2,
                    'loan_duration_days' => 7,
                    'max_renewals' => 1,
                    'renewal_duration_days' => 7,
                    'fine_per_day' => 1000,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        // 2. Resolve orphaned members without user_id before applying constraints
        $orphanedMembers = DB::table('members')->whereNull('user_id')->get();
        foreach ($orphanedMembers as $member) {
            $user = DB::table('users')->where('email', $member->email)->first();
            if (!$user) {
                $userId = DB::table('users')->insertGetId([
                    'name' => $member->name,
                    'email' => $member->email,
                    'password' => $member->password ?: Hash::make('password123'),
                    'phone' => $member->phone,
                    'photo' => $member->photo,
                    'role' => ($member->account_type === 'member' && $member->status === 'active') ? 'member' : 'guest',
                    'status' => $member->status === 'blocked' ? 'blocked' : 'active',
                    'email_verified_at' => now(),
                    'created_at' => $member->created_at ?: now(),
                    'updated_at' => $member->updated_at ?: now(),
                ]);
            } else {
                $userId = $user->id;
            }

            DB::table('members')->where('id', $member->id)->update([
                'user_id' => $userId,
            ]);
        }

        // 3. Add membership_type_id and unique constraint on members.user_id
        Schema::table('members', function (Blueprint $table) {
            if (!Schema::hasColumn('members', 'membership_type_id')) {
                $table->foreignId('membership_type_id')
                    ->nullable()
                    ->after('type')
                    ->constrained('membership_types')
                    ->nullOnDelete();
            }

            // Ensure 1 user has at most 1 member record
            $table->unique('user_id', 'members_user_id_unique');
        });

        // Map existing members.type enum to membership_type_id
        $typeMapping = [
            'Siswa' => DB::table('membership_types')->where('code', 'SISWA')->value('id'),
            'Mahasiswa' => DB::table('membership_types')->where('code', 'MAHASISWA')->value('id'),
            'Dosen' => DB::table('membership_types')->where('code', 'DOSEN')->value('id'),
            'Umum' => DB::table('membership_types')->where('code', 'UMUM')->value('id'),
        ];

        foreach ($typeMapping as $legacyType => $typeId) {
            if ($typeId) {
                DB::table('members')
                    ->where('type', $legacyType)
                    ->whereNull('membership_type_id')
                    ->update(['membership_type_id' => $typeId]);
            }
        }

        // 4. Create membership_applications table
        if (!Schema::hasTable('membership_applications')) {
            Schema::create('membership_applications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('membership_type_id')->constrained('membership_types')->onDelete('restrict');
                $table->string('full_name');
                $table->string('phone', 25);
                $table->text('address');
                $table->string('identity_type', 50)->default('KTP');
                $table->string('identity_number', 100)->nullable();
                $table->string('identity_photo_path')->nullable();
                $table->enum('status', ['pending', 'under_review', 'revision_required', 'approved', 'rejected'])
                    ->default('pending');
                $table->text('rejection_reason')->nullable();
                $table->text('revision_notes')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'status']);
                $table->index('status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('membership_applications');

        if (Schema::hasColumn('members', 'membership_type_id')) {
            Schema::table('members', function (Blueprint $table) {
                $table->dropForeign(['membership_type_id']);
                $table->dropColumn('membership_type_id');
                $table->dropUnique('members_user_id_unique');
            });
        }

        Schema::dropIfExists('membership_types');
    }
};
