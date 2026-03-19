<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffAuthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * =============================================
     * ALUR 2: LOGIN & MANAJEMEN STAFF (WEB)
     * =============================================
     */

    public function test_staff_can_login(): void
    {
        User::create([
            'name' => 'Admin Perpus',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'role' => 'admin',
        ]);

        $response = $this->postJson('/api/staff/login', [
            'email' => 'admin@perpus.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['token', 'user'],
            ]);
    }

    public function test_staff_login_fails_with_wrong_credentials(): void
    {
        User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        $response = $this->postJson('/api/staff/login', [
            'email' => 'admin@perpus.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(401);
    }

    public function test_staff_can_logout(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/staff/logout');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_get_profile(): void
    {
        $staff = User::create([
            'name' => 'Admin Perpus',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'role' => 'admin',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/staff/profile');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    // --- STAFF APPROVES/REJECTS MEMBER REGISTRATION ---

    public function test_staff_can_approve_pending_member(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        $member = Member::create([
            'name' => 'Budi Pending',
            'email' => 'budi@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Test',
            'type' => 'Mahasiswa',
            'status' => 'pending',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->postJson("/api/members/{$member->id}/approve");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'status' => 'active',
        ]);
    }

    public function test_staff_can_reject_pending_member(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        $member = Member::create([
            'name' => 'Bad User',
            'email' => 'bad@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Test',
            'type' => 'Siswa',
            'status' => 'pending',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->postJson("/api/members/{$member->id}/reject", [
                'reason' => 'Data tidak valid',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_list_pending_registrations(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        Member::create([
            'name' => 'Pending 1',
            'email' => 'p1@example.com',
            'password' => bcrypt('password123'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Siswa',
            'status' => 'pending',
        ]);

        Member::create([
            'name' => 'Pending 2',
            'email' => 'p2@example.com',
            'password' => bcrypt('password123'),
            'phone' => '08222',
            'address' => 'Jl. B',
            'type' => 'Mahasiswa',
            'status' => 'pending',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/members/pending');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * ALUR LENGKAP: Register → Staff Approve → Member Login
     */
    public function test_full_flow_register_approve_login(): void
    {
        // Step 1: Member register
        $registerResponse = $this->postJson('/api/member/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10',
            'type' => 'Mahasiswa',
        ]);

        $registerResponse->assertStatus(201);

        // Step 2: Member cannot login yet (pending)
        $loginAttempt = $this->postJson('/api/member/login', [
            'email' => 'budi@example.com',
            'password' => 'password123',
        ]);

        $loginAttempt->assertStatus(403);

        // Step 3: Staff approves the member
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('adminpass'),
            'role' => 'admin',
        ]);

        $staffToken = $staff->createToken('staff-token')->plainTextToken;
        $member = Member::where('email', 'budi@example.com')->first();

        $approveResponse = $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson("/api/members/{$member->id}/approve");

        $approveResponse->assertStatus(200);

        // Step 4: Member can now login
        $loginResponse = $this->postJson('/api/member/login', [
            'email' => 'budi@example.com',
            'password' => 'password123',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure([
                'data' => ['token'],
            ]);
    }
}
