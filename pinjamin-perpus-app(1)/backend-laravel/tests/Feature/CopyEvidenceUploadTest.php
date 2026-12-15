<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CopyEvidenceUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('public');
    }

    private function makeStaff(string $slug = 'kasir', string $legacy = 'petugas'): User
    {
        $user = User::create([
            'name' => 'Staff '.$slug,
            'email' => 'evidence-'.$slug.'-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacy,
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    public function test_kasir_can_upload_jpeg_evidence(): void
    {
        $kasir = $this->makeStaff();

        $response = $this->actingAs($kasir, 'sanctum')->postJson('/api/copies/evidence', [
            'photo' => UploadedFile::fake()->image('rusak.jpg', 800, 600),
            'label' => 'Kerusakan sampul',
        ])->assertCreated();

        $path = $response->json('data.path');
        $this->assertStringStartsWith('evidence/copies/', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertSame('Kerusakan sampul', $response->json('data.label'));
    }

    public function test_non_image_file_is_rejected(): void
    {
        $kasir = $this->makeStaff();

        $this->actingAs($kasir, 'sanctum')->postJson('/api/copies/evidence', [
            'photo' => UploadedFile::fake()->create('shell.php', 10, 'application/x-php'),
        ])->assertStatus(422);
    }

    public function test_oversized_photo_is_rejected(): void
    {
        $kasir = $this->makeStaff();

        $this->actingAs($kasir, 'sanctum')->postJson('/api/copies/evidence', [
            'photo' => UploadedFile::fake()->image('besar.jpg')->size(3000),
        ])->assertStatus(422);
    }

    public function test_member_cannot_upload_evidence(): void
    {
        $member = User::create([
            'name' => 'Anggota',
            'email' => 'evidence-member-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($member, 'sanctum')->postJson('/api/copies/evidence', [
            'photo' => UploadedFile::fake()->image('foto.jpg'),
        ])->assertForbidden();
    }

    public function test_guest_cannot_upload_evidence(): void
    {
        $this->postJson('/api/copies/evidence', [
            'photo' => UploadedFile::fake()->image('foto.jpg'),
        ])->assertUnauthorized();
    }
}
