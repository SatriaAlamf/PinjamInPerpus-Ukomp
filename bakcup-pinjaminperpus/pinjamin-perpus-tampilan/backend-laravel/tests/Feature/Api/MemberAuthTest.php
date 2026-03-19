<?php

namespace Tests\Feature\Api;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberAuthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * =============================================
     * ALUR 1: REGISTRASI & LOGIN MEMBER (MOBILE)
     * =============================================
     * Mobile user register → pending → staff approve → member login
     */

    // --- REGISTER ---

    public function test_member_can_register_successfully(): void
    {
        $response = $this->postJson('/api/member/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10, Jakarta',
            'type' => 'Mahasiswa',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
            ]);

        $this->assertDatabaseHas('members', [
            'email' => 'budi@example.com',
            'name' => 'Budi Santoso',
            'status' => 'pending',
            'type' => 'Mahasiswa',
        ]);
    }

    public function test_register_fails_with_missing_fields(): void
    {
        $response = $this->postJson('/api/member/register', []);

        $response->assertStatus(422);
    }

    public function test_register_fails_with_duplicate_email(): void
    {
        Member::create([
            'name' => 'Existing User',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '0812345',
            'address' => 'Jl. Test',
            'type' => 'Siswa',
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/member/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10',
            'type' => 'Mahasiswa',
        ]);

        $response->assertStatus(422);
    }

    public function test_register_fails_with_invalid_type(): void
    {
        $response = $this->postJson('/api/member/register', [
            'name' => 'Test',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'phone' => '081234567890',
            'address' => 'Jl. Test',
            'type' => 'InvalidType',
        ]);

        $response->assertStatus(422);
    }

    // --- LOGIN ---

    public function test_member_can_login_with_active_status(): void
    {
        $member = Member::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $response = $this->postJson('/api/member/login', [
            'email' => 'budi@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['token'],
            ]);
    }

    public function test_pending_member_cannot_login(): void
    {
        Member::create([
            'name' => 'Pending User',
            'email' => 'pending@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Test',
            'type' => 'Siswa',
            'status' => 'pending',
        ]);

        $response = $this->postJson('/api/member/login', [
            'email' => 'pending@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(403);
    }

    public function test_blocked_member_cannot_login(): void
    {
        Member::create([
            'name' => 'Blocked User',
            'email' => 'blocked@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Test',
            'type' => 'Siswa',
            'status' => 'blocked',
        ]);

        $response = $this->postJson('/api/member/login', [
            'email' => 'blocked@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(403);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        Member::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Test',
            'type' => 'Siswa',
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/member/login', [
            'email' => 'test@example.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(401);
    }

    public function test_login_fails_with_nonexistent_email(): void
    {
        $response = $this->postJson('/api/member/login', [
            'email' => 'nonexistent@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(401);
    }

    // --- LOGOUT ---

    public function test_member_can_logout(): void
    {
        $member = Member::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Test',
            'type' => 'Siswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $token = $member->createToken('member-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/member/logout');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_logout_fails_without_token(): void
    {
        $response = $this->postJson('/api/member/logout');

        $response->assertStatus(401);
    }

    // --- PROFILE ---

    public function test_member_can_get_profile(): void
    {
        $member = Member::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $token = $member->createToken('member-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/member/profile');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    public function test_member_can_update_profile(): void
    {
        $member = Member::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $token = $member->createToken('member-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->putJson('/api/member/profile', [
                'name' => 'Budi Updated',
                'phone' => '089876543210',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'name' => 'Budi Updated',
            'phone' => '089876543210',
        ]);
    }

    public function test_member_can_change_password(): void
    {
        $member = Member::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $token = $member->createToken('member-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/member/change-password', [
                'current_password' => 'password123',
                'new_password' => 'newpassword456',
                'new_password_confirmation' => 'newpassword456',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }
}
