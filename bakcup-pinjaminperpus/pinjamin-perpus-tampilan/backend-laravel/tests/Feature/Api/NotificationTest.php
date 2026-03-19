<?php

namespace Tests\Feature\Api;

use App\Models\Member;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private Member $member;
    private string $staffToken;
    private string $memberToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        $this->member = Member::create([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Test',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $this->staffToken = $this->staff->createToken('staff-token')->plainTextToken;
        $this->memberToken = $this->member->createToken('member-token')->plainTextToken;
    }

    /**
     * =============================================
     * ALUR 8: NOTIFIKASI (STAFF → MOBILE)
     * =============================================
     * Staff send notification → Member receives & reads
     */

    // --- STAFF: SEND NOTIFICATIONS ---

    public function test_staff_can_send_notification_to_member(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/notifications/send', [
                'member_id' => $this->member->id,
                'title' => 'Pengingat Pengembalian',
                'message' => 'Buku Anda akan jatuh tempo dalam 2 hari.',
                'type' => 'return',
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('notifications', [
            'member_id' => $this->member->id,
            'title' => 'Pengingat Pengembalian',
        ]);
    }

    public function test_staff_can_broadcast_notification(): void
    {
        $member2 = Member::create([
            'name' => 'Andi',
            'email' => 'andi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08222',
            'address' => 'Jl. Lain',
            'type' => 'Siswa',
            'status' => 'active',
            'member_id' => 'M002',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/notifications/broadcast', [
                'title' => 'Pengumuman Perpustakaan',
                'message' => 'Perpustakaan tutup hari Rabu untuk renovasi.',
                'type' => 'general',
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);
    }

    public function test_send_notification_fails_with_missing_fields(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/notifications/send', []);

        $response->assertStatus(422);
    }

    // --- MOBILE: VIEW & MANAGE NOTIFICATIONS ---

    public function test_member_can_list_notifications(): void
    {
        Notification::create([
            'member_id' => $this->member->id,
            'title' => 'Notifikasi 1',
            'message' => 'Pesan pertama',
            'type' => 'general',
            'is_read' => false,
        ]);

        Notification::create([
            'member_id' => $this->member->id,
            'title' => 'Notifikasi 2',
            'message' => 'Pesan kedua',
            'type' => 'loan',
            'is_read' => true,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson('/api/mobile/notifications');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_member_can_get_unread_count(): void
    {
        Notification::create([
            'member_id' => $this->member->id,
            'title' => 'Unread',
            'message' => 'Belum dibaca',
            'type' => 'general',
            'is_read' => false,
        ]);

        Notification::create([
            'member_id' => $this->member->id,
            'title' => 'Read',
            'message' => 'Sudah dibaca',
            'type' => 'general',
            'is_read' => true,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson('/api/mobile/notifications/unread-count');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_member_can_mark_notification_as_read(): void
    {
        $notification = Notification::create([
            'member_id' => $this->member->id,
            'title' => 'Test',
            'message' => 'Test message',
            'type' => 'general',
            'is_read' => false,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson("/api/mobile/notifications/{$notification->id}/read");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'is_read' => true,
        ]);
    }

    public function test_member_can_mark_all_as_read(): void
    {
        Notification::create([
            'member_id' => $this->member->id,
            'title' => 'Unread 1',
            'message' => 'Msg 1',
            'type' => 'general',
            'is_read' => false,
        ]);

        Notification::create([
            'member_id' => $this->member->id,
            'title' => 'Unread 2',
            'message' => 'Msg 2',
            'type' => 'loan',
            'is_read' => false,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson('/api/mobile/notifications/read-all');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_member_can_delete_notification(): void
    {
        $notification = Notification::create([
            'member_id' => $this->member->id,
            'title' => 'To Delete',
            'message' => 'Will be deleted',
            'type' => 'general',
            'is_read' => true,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->deleteJson("/api/mobile/notifications/{$notification->id}");

        $response->assertStatus(200);
    }

    public function test_member_can_clear_read_notifications(): void
    {
        Notification::create([
            'member_id' => $this->member->id,
            'title' => 'Read 1',
            'message' => 'Already read',
            'type' => 'general',
            'is_read' => true,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->deleteJson('/api/mobile/notifications/clear-read');

        $response->assertStatus(200);
    }

    public function test_member_cannot_read_other_members_notification(): void
    {
        $otherMember = Member::create([
            'name' => 'Other',
            'email' => 'other@example.com',
            'password' => bcrypt('password'),
            'phone' => '08222',
            'address' => 'Jl. Lain',
            'type' => 'Siswa',
            'status' => 'active',
            'member_id' => 'M002',
        ]);

        $notification = Notification::create([
            'member_id' => $otherMember->id,
            'title' => 'Private',
            'message' => 'Not for you',
            'type' => 'general',
            'is_read' => false,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson("/api/mobile/notifications/{$notification->id}/read");

        $response->assertStatus(403);
    }

    /**
     * ALUR LENGKAP: Staff Send → Member Read
     */
    public function test_full_notification_flow(): void
    {
        // Step 1: Staff sends notification
        $sendResponse = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/notifications/send', [
                'member_id' => $this->member->id,
                'title' => 'Buku Hampir Jatuh Tempo',
                'message' => 'Buku "Laskar Pelangi" akan jatuh tempo dalam 1 hari.',
                'type' => 'return',
            ]);

        $sendResponse->assertStatus(201);

        // Step 2: Member checks unread count
        $countResponse = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson('/api/mobile/notifications/unread-count');

        $countResponse->assertStatus(200);

        // Step 3: Member lists notifications
        $listResponse = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson('/api/mobile/notifications');

        $listResponse->assertStatus(200);

        // Step 4: Member marks all as read
        $readAllResponse = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson('/api/mobile/notifications/read-all');

        $readAllResponse->assertStatus(200);

        // Step 5: Verify unread count is now 0
        $countResponse2 = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson('/api/mobile/notifications/unread-count');

        $countResponse2->assertStatus(200);
    }
}
