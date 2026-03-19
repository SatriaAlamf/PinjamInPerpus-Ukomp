<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\ExtensionRequest;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowingFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private Member $member;
    private Book $book;
    private string $staffToken;
    private string $memberToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::create([
            'name' => 'Admin Perpus',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        $this->member = Member::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => bcrypt('password123'),
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
            'fines' => 0,
        ]);

        $category = Category::create([
            'name' => 'Fiksi',
            'description' => 'Buku fiksi',
        ]);

        $this->book = Book::create([
            'title' => 'Laskar Pelangi',
            'author' => 'Andrea Hirata',
            'publisher' => 'Bentang Pustaka',
            'publish_year' => 2005,
            'isbn' => '9789793062792',
            'category_id' => $category->id,
            'stock' => 5,
            'description' => 'Novel tentang anak-anak Belitung',
        ]);

        $this->staffToken = $this->staff->createToken('staff-token')->plainTextToken;
        $this->memberToken = $this->member->createToken('member-token')->plainTextToken;
    }

    /**
     * =============================================
     * ALUR 4: PEMINJAMAN BUKU (MOBILE → STAFF)
     * =============================================
     * Member request borrow → Staff confirm → Active → Due date
     */

    // --- MOBILE: REQUEST BORROW ---

    public function test_member_can_request_borrow_book(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson('/api/mobile/borrowings/request', [
                'book_id' => $this->book->id,
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('borrowings', [
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'status' => 'pending',
        ]);
    }

    public function test_member_cannot_borrow_unavailable_book(): void
    {
        // Set stock to 0
        $this->book->update(['stock' => 0]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson('/api/mobile/borrowings/request', [
                'book_id' => $this->book->id,
            ]);

        $response->assertStatus(400);
    }

    public function test_member_cannot_borrow_without_auth(): void
    {
        $response = $this->postJson('/api/mobile/borrowings/request', [
            'book_id' => $this->book->id,
        ]);

        $response->assertStatus(401);
    }

    public function test_member_cannot_borrow_nonexistent_book(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson('/api/mobile/borrowings/request', [
                'book_id' => 9999,
            ]);

        $response->assertStatus(422);
    }

    // --- STAFF: CONFIRM/REJECT BORROWING ---

    public function test_staff_can_confirm_borrowing(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'pending',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/borrowings/{$borrowing->id}/confirm");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('borrowings', [
            'id' => $borrowing->id,
            'status' => 'active',
        ]);
    }

    public function test_staff_can_reject_borrowing(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'pending',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/borrowings/{$borrowing->id}/reject", [
                'reason' => 'Buku sedang dalam pemeliharaan',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('borrowings', [
            'id' => $borrowing->id,
            'status' => 'cancelled',
        ]);
    }

    // --- STAFF: VIEW BORROWINGS ---

    public function test_staff_can_list_all_borrowings(): void
    {
        Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/borrowings');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_list_pending_borrowings(): void
    {
        Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'pending',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/borrowings/pending');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_list_active_borrowings(): void
    {
        Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/borrowings/active');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_list_overdue_borrowings(): void
    {
        Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now()->subDays(30),
            'due_date' => now()->subDays(16),
            'status' => 'overdue',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/borrowings/overdue');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_view_borrowing_detail(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson("/api/borrowings/{$borrowing->id}");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    // --- STAFF: CREATE BORROWING DIRECTLY (scan) ---

    public function test_staff_can_create_borrowing_directly(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/borrowings', [
                'member_id' => $this->member->id,
                'book_id' => $this->book->id,
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_scan_borrow(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/borrowings/scan-borrow', [
                'member_id' => $this->member->id,
                'qr_data' => '9789793062792',
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);
    }

    // --- MOBILE: VIEW BORROWINGS ---

    public function test_member_can_view_active_borrowings(): void
    {
        Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson('/api/mobile/borrowings/active');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_member_can_view_borrowing_history(): void
    {
        Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now()->subDays(30),
            'due_date' => now()->subDays(16),
            'return_date' => now()->subDays(17),
            'status' => 'returned',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson('/api/mobile/borrowings/history');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_member_can_view_borrowing_statistics(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson('/api/mobile/borrowings/statistics');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_member_can_view_borrowing_detail(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson("/api/mobile/borrowings/{$borrowing->id}");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_member_cannot_view_other_members_borrowing(): void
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

        $borrowing = Borrowing::create([
            'member_id' => $otherMember->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(7),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson("/api/mobile/borrowings/{$borrowing->id}");

        $response->assertStatus(403);
    }

    /**
     * =============================================
     * ALUR 5: PENGEMBALIAN BUKU (MOBILE → STAFF)
     * =============================================
     * Member request return → Staff confirm return
     */

    public function test_member_can_request_return(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson("/api/mobile/borrowings/{$borrowing->id}/request-return");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('borrowings', [
            'id' => $borrowing->id,
            'status' => 'waiting_return',
        ]);
    }

    public function test_staff_can_confirm_return(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now()->subDays(7),
            'due_date' => now()->addDays(7),
            'status' => 'waiting_return',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/borrowings/{$borrowing->id}/confirm-return", [
                'book_condition' => 'good',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('borrowings', [
            'id' => $borrowing->id,
            'status' => 'returned',
        ]);
    }

    public function test_staff_can_reject_return(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now()->subDays(7),
            'due_date' => now()->addDays(7),
            'status' => 'waiting_return',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/borrowings/{$borrowing->id}/reject-return", [
                'reason' => 'Buku harus dikembalikan langsung ke perpustakaan',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_direct_return_book(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now()->subDays(7),
            'due_date' => now()->addDays(7),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/borrowings/{$borrowing->id}/return", [
                'book_condition' => 'good',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('borrowings', [
            'id' => $borrowing->id,
            'status' => 'returned',
        ]);
    }

    public function test_staff_can_scan_return(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now()->subDays(7),
            'due_date' => now()->addDays(7),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson('/api/borrowings/scan-return', [
                'qr_data' => '9789793062792',
            ]);

        $response->assertStatus(200);
    }

    public function test_staff_can_list_waiting_returns(): void
    {
        Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now()->subDays(7),
            'due_date' => now()->addDays(7),
            'status' => 'waiting_return',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/borrowings/waiting-return');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * =============================================
     * ALUR 6: PERPANJANGAN PEMINJAMAN (MOBILE → STAFF)
     * =============================================
     * Member request extend → Staff approve/reject
     */

    public function test_member_can_request_extension(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson("/api/mobile/borrowings/{$borrowing->id}/extend", [
                'reason' => 'Belum selesai membaca',
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('extension_requests', [
            'borrowing_id' => $borrowing->id,
            'member_id' => $this->member->id,
            'status' => 'pending',
        ]);
    }

    public function test_member_cannot_extend_other_members_borrowing(): void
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

        $borrowing = Borrowing::create([
            'member_id' => $otherMember->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(7),
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson("/api/mobile/borrowings/{$borrowing->id}/extend", [
                'reason' => 'Trying to extend',
            ]);

        $response->assertStatus(403);
    }

    public function test_staff_can_approve_extension(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $extension = ExtensionRequest::create([
            'borrowing_id' => $borrowing->id,
            'member_id' => $this->member->id,
            'request_date' => now(),
            'current_due_date' => $borrowing->due_date,
            'requested_due_date' => now()->addDays(21),
            'requested_days' => 7,
            'reason' => 'Belum selesai membaca',
            'status' => 'pending',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/extensions/{$extension->id}/approve");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('extension_requests', [
            'id' => $extension->id,
            'status' => 'approved',
        ]);
    }

    public function test_staff_can_reject_extension(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        $extension = ExtensionRequest::create([
            'borrowing_id' => $borrowing->id,
            'member_id' => $this->member->id,
            'request_date' => now(),
            'current_due_date' => $borrowing->due_date,
            'requested_due_date' => now()->addDays(21),
            'requested_days' => 7,
            'reason' => 'Mau diperpanjang',
            'status' => 'pending',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/extensions/{$extension->id}/reject", [
                'reason' => 'Sudah pernah diperpanjang sebelumnya',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('extension_requests', [
            'id' => $extension->id,
            'status' => 'rejected',
        ]);
    }

    public function test_staff_can_list_pending_extensions(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        ExtensionRequest::create([
            'borrowing_id' => $borrowing->id,
            'member_id' => $this->member->id,
            'request_date' => now(),
            'current_due_date' => $borrowing->due_date,
            'requested_due_date' => now()->addDays(21),
            'requested_days' => 7,
            'reason' => 'Test',
            'status' => 'pending',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/extensions/pending');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_member_can_view_extension_requests(): void
    {
        $borrowing = Borrowing::create([
            'member_id' => $this->member->id,
            'book_id' => $this->book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(14),
            'status' => 'active',
        ]);

        ExtensionRequest::create([
            'borrowing_id' => $borrowing->id,
            'member_id' => $this->member->id,
            'request_date' => now(),
            'current_due_date' => $borrowing->due_date,
            'requested_due_date' => now()->addDays(21),
            'requested_days' => 7,
            'reason' => 'Test',
            'status' => 'pending',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson("/api/mobile/borrowings/{$borrowing->id}/extensions");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * =============================================
     * ALUR LENGKAP: BORROW → CONFIRM → EXTEND → RETURN
     * =============================================
     */
    public function test_full_borrowing_flow(): void
    {
        // Step 1: Member request borrow
        $borrowResponse = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson('/api/mobile/borrowings/request', [
                'book_id' => $this->book->id,
            ]);

        $borrowResponse->assertStatus(201);
        $borrowingId = $borrowResponse->json('data.id');

        // Step 2: Staff confirms borrowing
        $confirmResponse = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/borrowings/{$borrowingId}/confirm");

        $confirmResponse->assertStatus(200);

        $this->assertDatabaseHas('borrowings', [
            'id' => $borrowingId,
            'status' => 'active',
        ]);

        // Step 3: Member requests extension
        $extendResponse = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson("/api/mobile/borrowings/{$borrowingId}/extend", [
                'reason' => 'Belum selesai membaca, mohon perpanjangan',
            ]);

        $extendResponse->assertStatus(201);

        // Step 4: Staff approves extension
        $extensionId = $extendResponse->json('data.id');
        $approveResponse = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/extensions/{$extensionId}/approve");

        $approveResponse->assertStatus(200);

        // Step 5: Member request return
        $returnResponse = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson("/api/mobile/borrowings/{$borrowingId}/request-return");

        $returnResponse->assertStatus(200);

        $this->assertDatabaseHas('borrowings', [
            'id' => $borrowingId,
            'status' => 'waiting_return',
        ]);

        // Step 6: Staff confirms return
        $confirmReturnResponse = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/borrowings/{$borrowingId}/confirm-return", [
                'book_condition' => 'good',
            ]);

        $confirmReturnResponse->assertStatus(200);

        $this->assertDatabaseHas('borrowings', [
            'id' => $borrowingId,
            'status' => 'returned',
        ]);
    }
}
