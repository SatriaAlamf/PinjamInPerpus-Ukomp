<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Role;
use App\Models\StaffNotification;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeStaff(string $slug, string $legacy): User
    {
        $user = User::create([
            'name' => 'Staff '.$slug,
            'email' => 'notif-'.$slug.'-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacy,
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeCopy(): BookCopy
    {
        $category = Category::firstOrCreate(['name' => 'Notif Category']);

        $book = Book::create([
            'title' => 'Buku Notif '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2026,
            'isbn' => 'NOTIF-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);

        return BookCopy::factory()->available()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
        ]);
    }

    public function test_retire_notifies_admin_and_book_manager_only(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $manager = $this->makeStaff('book_manager', 'staff');
        $kasir = $this->makeStaff('kasir', 'petugas');
        $copy = $this->makeCopy();

        $this->retireViaApproval($copy);

        // Actor (admin yang menyetujui) juga menerima notifikasi — pastikan
        // admin & book_manager menerimanya, kasir tidak.
        $this->assertGreaterThan(0, StaffNotification::where('user_id', $admin->id)->where('type', 'copy_retired')->count());
        $this->assertSame(1, StaffNotification::where('user_id', $manager->id)->where('type', 'copy_retired')->count());
        $this->assertSame(0, StaffNotification::where('user_id', $kasir->id)->count());
    }

    public function test_staff_can_list_and_mark_notifications_read(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $this->makeStaff('book_manager', 'staff');
        $copy = $this->makeCopy();

        $this->retireViaApproval($copy);

        $list = $this->actingAs($admin, 'sanctum')->getJson('/api/staff-notifications')->assertOk();
        $this->assertSame(1, $list->json('data.unread_count'));
        $this->assertSame('copy_retired', $list->json('data.notifications.0.type'));

        $id = $list->json('data.notifications.0.id');

        $this->actingAs($admin, 'sanctum')->postJson("/api/staff-notifications/{$id}/read")->assertOk();
        $this->assertSame(0, $this->actingAs($admin, 'sanctum')->getJson('/api/staff-notifications')->json('data.unread_count'));

        $this->actingAs($admin, 'sanctum')->postJson('/api/staff-notifications/read-all')->assertOk();
    }

    public function test_user_cannot_read_another_users_notification(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $manager = $this->makeStaff('book_manager', 'staff');
        $copy = $this->makeCopy();

        $this->retireViaApproval($copy);

        $adminNotification = StaffNotification::where('user_id', $admin->id)->firstOrFail();

        $this->actingAs($manager, 'sanctum')
            ->postJson("/api/staff-notifications/{$adminNotification->id}/read")
            ->assertForbidden();
    }

    public function test_member_cannot_access_staff_notifications(): void
    {
        $member = User::create([
            'name' => 'Anggota',
            'email' => 'notif-member-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($member, 'sanctum')->getJson('/api/staff-notifications')->assertForbidden();
    }

    /** Blueprint §10: retire kini lewat approval pemeliharaan. */
    private function retireViaApproval(BookCopy $copy): void
    {
        $admin = $this->makeStaff('admin', 'admin');

        $case = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/maintenance', [
                'book_copy_id' => $copy->id,
                'severity' => 'severe',
                'description' => 'Rusak berat dan tidak layak pakai.',
            ])
            ->assertCreated()
            ->json('data');

        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/submit", ['severity' => 'severe'])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/approve", ['note' => 'Disetujui.'])->assertOk();
        $this->actingAs($admin, 'sanctum')->putJson("/api/maintenance/{$case['id']}", ['action' => 'start'])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/request-retirement", [
            'notes' => 'Rusak berat, tidak layak dipertahankan.',
        ])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/approve-retirement", [
            'note' => 'Setuju keluarkan dari koleksi.',
        ])->assertOk();
    }
}
