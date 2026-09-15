<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Ensure members table has user_id foreign key column
        if (!Schema::hasColumn('members', 'user_id')) {
            Schema::table('members', function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->onDelete('cascade');
            });
        }

        // 2. Data Migration inside a Transaction
        DB::transaction(function () {
            // A. Migrate Existing Staff/Admin users to admins table
            $staffUsers = DB::table('users')->whereIn('role', ['admin', 'petugas', 'staff'])->get();
            foreach ($staffUsers as $staff) {
                $exists = DB::table('admins')->where('user_id', $staff->id)->exists();
                if (!$exists) {
                    DB::table('admins')->insert([
                        'user_id' => $staff->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // B. Migrate Members/Guests from legacy members table to users & profile tables
            $legacyMembers = DB::table('members')->get();
            foreach ($legacyMembers as $member) {
                if ($member->user_id) {
                    continue; // Already migrated
                }

                // Check if user already exists with this email
                $existingUser = DB::table('users')->where('email', $member->email)->first();

                if ($existingUser) {
                    $userId = $existingUser->id;
                } else {
                    // Determine central role
                    $isMemberActive = ($member->account_type === 'member' && $member->status === 'active' && !empty($member->member_id));
                    $role = $isMemberActive ? 'member' : 'guest';

                    $userId = DB::table('users')->insertGetId([
                        'name' => $member->name,
                        'email' => $member->email,
                        'password' => $member->password,
                        'google_id' => $member->google_id ?? null,
                        'phone' => $member->phone ?? null,
                        'photo' => $member->photo ?? null,
                        'role' => $role,
                        'status' => $member->status === 'blocked' ? 'blocked' : 'active',
                        'created_at' => $member->created_at ?? now(),
                        'updated_at' => $member->updated_at ?? now(),
                    ]);
                }

                // Associate user_id on members table
                DB::table('members')->where('id', $member->id)->update([
                    'user_id' => $userId,
                ]);

                // If guest account_type, ensure record exists in guests table
                if ($member->account_type === 'guest') {
                    $guestExists = DB::table('guests')->where('user_id', $userId)->exists();
                    if (!$guestExists) {
                        DB::table('guests')->insert([
                            'user_id' => $userId,
                            'registered_at' => $member->created_at ?? now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('members', 'user_id')) {
            Schema::table('members', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->dropColumn('user_id');
            });
        }
    }
};
