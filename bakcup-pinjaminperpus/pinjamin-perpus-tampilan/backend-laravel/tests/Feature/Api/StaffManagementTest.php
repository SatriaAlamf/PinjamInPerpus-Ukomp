<?php

namespace Tests\Feature\Api;

use App\Models\Banner;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private string $staffToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::create([
            'name' => 'Admin Perpus',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        $this->staffToken = $this->staff->createToken('staff-token')->plainTextToken;
    }

    /**
     * =============================================
     * ALUR 9: MANAJEMEN ANGGOTA (STAFF WEB)
     * =============================================
     */

    public function test_staff_can_list_members(): void
    {
        Member::create([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/members');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_search_members(): void
    {
        Member::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/members?search=Budi');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_create_member(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/members', [
                'name' => 'Andi Pratama',
                'email' => 'andi@example.com',
                'password' => 'password123',
                'phone' => '081234567890',
                'address' => 'Jl. Sudirman No. 5',
                'type' => 'Dosen',
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('members', [
            'email' => 'andi@example.com',
            'type' => 'Dosen',
        ]);
    }

    public function test_staff_can_view_member_detail(): void
    {
        $member = Member::create([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson("/api/members/{$member->id}");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_update_member(): void
    {
        $member = Member::create([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->putJson("/api/members/{$member->id}", [
                'phone' => '089999999999',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'phone' => '089999999999',
        ]);
    }

    public function test_staff_can_toggle_member_status(): void
    {
        $member = Member::create([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/members/{$member->id}/toggle-status", [
                'status' => 'blocked',
                'reason' => 'Melanggar aturan perpustakaan',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'status' => 'blocked',
        ]);
    }

    public function test_staff_can_reset_member_password(): void
    {
        $member = Member::create([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/members/{$member->id}/reset-password", [
                'new_password' => 'newpassword123',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_pay_member_fines(): void
    {
        $member = Member::create([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
            'fines' => 10000,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/members/{$member->id}/pay-fines", [
                'amount' => 5000,
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_member_borrowings(): void
    {
        $member = Member::create([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson("/api/members/{$member->id}/borrowings");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_cannot_delete_member_with_active_borrowings(): void
    {
        $category = Category::create(['name' => 'Test', 'description' => 'Test']);
        $book = Book::create([
            'title' => 'Test Book',
            'author' => 'Author',
            'publisher' => 'Publisher',
            'publish_year' => 2020,
            'isbn' => '1234567890',
            'category_id' => $category->id,
            'stock' => 5,
        ]);

        $member = Member::create([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. A',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->deleteJson("/api/members/{$member->id}");

        $response->assertStatus(400);
    }

    /**
     * =============================================
     * ALUR 10: DASHBOARD STAFF
     * =============================================
     */

    public function test_staff_can_view_dashboard(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/dashboard');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_borrowing_chart(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/dashboard/borrowing-chart');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_popular_books(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/dashboard/popular-books');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_active_members(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/dashboard/active-members');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_category_distribution(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/dashboard/category-distribution');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_member_type_distribution(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/dashboard/member-type-distribution');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_upcoming_due(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/dashboard/upcoming-due');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_fines_summary(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/dashboard/fines-summary');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * =============================================
     * ALUR 11: KONFIRMASI (STAFF WEB)
     * =============================================
     */

    public function test_staff_can_view_confirmation_counts(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/confirmations/counts');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_pending_registrations(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/confirmations/registrations');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_pending_borrowings(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/confirmations/borrowings');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_pending_returns(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/confirmations/returns');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_pending_extensions(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/confirmations/extensions');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * =============================================
     * ALUR 12: BANNER MANAGEMENT (STAFF WEB)
     * =============================================
     */

    public function test_staff_can_create_banner(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/banners', [
                'title' => 'Event Baca Bersama',
                'subtitle' => 'Yuk ikut membaca bersama!',
                'image' => 'https://example.com/banner.jpg',
                'is_active' => true,
                'order' => 1,
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_list_banners(): void
    {
        Banner::create([
            'title' => 'Banner 1',
            'image' => 'https://example.com/1.jpg',
            'is_active' => true,
            'order' => 1,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/banners');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_update_banner(): void
    {
        $banner = Banner::create([
            'title' => 'Banner Old',
            'image' => 'https://example.com/old.jpg',
            'is_active' => true,
            'order' => 1,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->putJson("/api/banners/{$banner->id}", [
                'title' => 'Banner Updated',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_delete_banner(): void
    {
        $banner = Banner::create([
            'title' => 'To Delete',
            'image' => 'https://example.com/delete.jpg',
            'is_active' => false,
            'order' => 1,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->deleteJson("/api/banners/{$banner->id}");

        $response->assertStatus(200);
    }

    public function test_staff_can_toggle_banner_active(): void
    {
        $banner = Banner::create([
            'title' => 'Toggle Me',
            'image' => 'https://example.com/toggle.jpg',
            'is_active' => true,
            'order' => 1,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/banners/{$banner->id}/toggle-active");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_reorder_banners(): void
    {
        $b1 = Banner::create(['title' => 'B1', 'image' => 'a.jpg', 'is_active' => true, 'order' => 1]);
        $b2 = Banner::create(['title' => 'B2', 'image' => 'b.jpg', 'is_active' => true, 'order' => 2]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/banners/reorder', [
                'orders' => [
                    ['id' => $b1->id, 'order' => 2],
                    ['id' => $b2->id, 'order' => 1],
                ],
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * =============================================
     * ALUR 13: SETTINGS MANAGEMENT (STAFF WEB)
     * =============================================
     */

    public function test_staff_can_view_settings(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/settings');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_update_setting(): void
    {
        Setting::create(['key' => 'library_name', 'value' => 'Perpustakaan Kota']);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->putJson('/api/settings/library_name', [
                'value' => 'Perpustakaan Nasional',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_bulk_update_settings(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/settings/bulk', [
                'settings' => [
                    ['key' => 'library_name', 'value' => 'Perpus Baru'],
                    ['key' => 'library_phone', 'value' => '021-12345'],
                ],
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * =============================================
     * ALUR 14: REPORTS (STAFF WEB)
     * =============================================
     */

    public function test_staff_can_get_borrowing_report(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/reports/borrowings?start_date=2026-01-01&end_date=2026-12-31');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_get_members_report(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/reports/members');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_get_books_report(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/reports/books');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_get_fines_report(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/reports/fines?start_date=2026-01-01&end_date=2026-12-31');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_get_overdue_report(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/reports/overdue');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * UNAUTHORIZED ACCESS TEST
     */
    public function test_unauthenticated_cannot_access_staff_routes(): void
    {
        $this->getJson('/api/dashboard')->assertStatus(401);
        $this->getJson('/api/members')->assertStatus(401);
        $this->getJson('/api/borrowings')->assertStatus(401);
        $this->getJson('/api/settings')->assertStatus(401);
        $this->getJson('/api/banners')->assertStatus(401);
    }
}
