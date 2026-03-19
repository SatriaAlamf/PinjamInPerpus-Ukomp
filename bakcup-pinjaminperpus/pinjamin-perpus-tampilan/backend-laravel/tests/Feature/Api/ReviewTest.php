<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\BookReview;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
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
        ]);

        $this->staffToken = $this->staff->createToken('staff-token')->plainTextToken;
        $this->memberToken = $this->member->createToken('member-token')->plainTextToken;
    }

    /**
     * =============================================
     * ALUR 7: ULASAN/REVIEW BUKU (MOBILE → STAFF)
     * =============================================
     * Member submit review → Staff can moderate
     */

    public function test_member_can_submit_review(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson('/api/mobile/reviews', [
                'book_id' => $this->book->id,
                'rating' => 5,
                'comment' => 'Buku yang sangat bagus dan menginspirasi!',
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('book_reviews', [
            'book_id' => $this->book->id,
            'member_id' => $this->member->id,
            'rating' => 5,
        ]);
    }

    public function test_member_cannot_submit_duplicate_review(): void
    {
        BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $this->member->id,
            'rating' => 4,
            'comment' => 'Sudah di-review',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson('/api/mobile/reviews', [
                'book_id' => $this->book->id,
                'rating' => 5,
                'comment' => 'Review kedua',
            ]);

        // Should fail (unique constraint book_id + member_id)
        $response->assertStatus(400);
    }

    public function test_member_can_update_own_review(): void
    {
        $review = BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $this->member->id,
            'rating' => 3,
            'comment' => 'Lumayan',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->putJson("/api/mobile/reviews/{$review->id}", [
                'rating' => 5,
                'comment' => 'Ternyata sangat bagus setelah dibaca ulang!',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('book_reviews', [
            'id' => $review->id,
            'rating' => 5,
        ]);
    }

    public function test_member_can_delete_own_review(): void
    {
        $review = BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $this->member->id,
            'rating' => 3,
            'comment' => 'Will delete this',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->deleteJson("/api/mobile/reviews/{$review->id}");

        $response->assertStatus(200);
    }

    public function test_member_cannot_update_other_members_review(): void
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

        $review = BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $otherMember->id,
            'rating' => 4,
            'comment' => 'Review orang lain',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->putJson("/api/mobile/reviews/{$review->id}", [
                'rating' => 1,
                'comment' => 'Hacked!',
            ]);

        $response->assertStatus(403);
    }

    public function test_member_can_report_review(): void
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

        $review = BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $otherMember->id,
            'rating' => 1,
            'comment' => 'Konten tidak pantas',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson("/api/mobile/reviews/{$review->id}/report", [
                'reason' => 'Mengandung kata-kata tidak sopan',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('book_reviews', [
            'id' => $review->id,
            'is_reported' => true,
        ]);
    }

    public function test_member_can_get_own_review_for_book(): void
    {
        BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $this->member->id,
            'rating' => 4,
            'comment' => 'My review',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->getJson("/api/mobile/reviews/book/{$this->book->id}/my-review");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    // --- STAFF: REVIEW MODERATION ---

    public function test_staff_can_list_all_reviews(): void
    {
        BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $this->member->id,
            'rating' => 5,
            'comment' => 'Bagus',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/reviews');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_list_reported_reviews(): void
    {
        BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $this->member->id,
            'rating' => 1,
            'comment' => 'Reported content',
            'is_reported' => true,
            'report_reason' => 'Spam',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/reviews/reported');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_delete_review(): void
    {
        $review = BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $this->member->id,
            'rating' => 1,
            'comment' => 'Spam review',
            'is_reported' => true,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->deleteJson("/api/reviews/{$review->id}");

        $response->assertStatus(200);
    }

    public function test_staff_can_unreport_review(): void
    {
        $review = BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $this->member->id,
            'rating' => 4,
            'comment' => 'Valid review wrongly reported',
            'is_reported' => true,
            'report_reason' => 'False report',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/reviews/{$review->id}/unreport");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('book_reviews', [
            'id' => $review->id,
            'is_reported' => false,
        ]);
    }

    /**
     * ALUR LENGKAP: Submit → Report → Staff Moderate
     */
    public function test_full_review_flow(): void
    {
        // Step 1: Member submits review
        $submitResponse = $this->withHeader('Authorization', "Bearer {$this->memberToken}")
            ->postJson('/api/mobile/reviews', [
                'book_id' => $this->book->id,
                'rating' => 2,
                'comment' => 'Buku ini jelek, banyak kesalahan cetak',
            ]);

        $submitResponse->assertStatus(201);
        $reviewId = $submitResponse->json('data.id');

        // Step 2: Another member reports it
        $reporter = Member::create([
            'name' => 'Reporter',
            'email' => 'reporter@example.com',
            'password' => bcrypt('password'),
            'phone' => '08333',
            'address' => 'Jl. Report',
            'type' => 'Umum',
            'status' => 'active',
            'member_id' => 'M002',
        ]);

        $reporterToken = $reporter->createToken('member-token')->plainTextToken;

        $reportResponse = $this->withHeader('Authorization', "Bearer $reporterToken")
            ->postJson("/api/mobile/reviews/{$reviewId}/report", [
                'reason' => 'Review tidak membangun',
            ]);

        $reportResponse->assertStatus(200);

        // Step 3: Staff sees reported reviews
        $reportedResponse = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->getJson('/api/reviews/reported');

        $reportedResponse->assertStatus(200);

        // Step 4: Staff decides it's valid and unreports
        $unreportResponse = $this->withHeader('Authorization', "Bearer {$this->staffToken}")
            ->postJson("/api/reviews/{$reviewId}/unreport");

        $unreportResponse->assertStatus(200);
    }
}
