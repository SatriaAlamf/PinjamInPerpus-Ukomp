<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileCopyRequestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0:User,1:Member}
     */
    private function makeMember(array $overrides = []): array
    {
        $type = MembershipType::firstOrCreate(
            ['code' => 'UMUM'],
            [
                'name' => 'Umum',
                'max_books' => 2,
                'loan_duration_days' => 7,
                'max_renewals' => 1,
                'renewal_duration_days' => 7,
                'fine_per_day' => 1000,
                'is_active' => true,
            ]
        );

        $email = $overrides['email'] ?? 'mobile'.uniqid().'@example.test';

        $user = User::create([
            'name' => 'Anggota Mobile',
            'email' => $email,
            'password' => bcrypt('Password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $member = Member::createWithGeneratedId(array_merge([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'account_type' => 'member',
            'name' => 'Anggota Mobile',
            'email' => $email,
            'phone' => '081200001111',
            'address' => 'Jl. Mobile 1',
            'type' => 'Umum',
            'status' => 'active',
            'is_blocked_by_fine' => false,
            'fines' => 0,
        ], $overrides));

        return [$user, $member];
    }

    private function makeBookWithCopy(string $status = 'available', int $seq = 1, int $stock = 1): array
    {
        $category = Category::firstOrCreate(['name' => 'Mobile Category']);
        $book = Book::create([
            'title' => 'Buku Mobile '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'MOB-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => $stock,
        ]);

        $copy = BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => $seq,
            'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $seq),
            'circulation_status' => $status,
        ]);

        return [$book, $copy];
    }

    public function test_eligibility_returns_loanable_for_available_copy(): void
    {
        [$user, $member] = $this->makeMember();
        [$book, $copy] = $this->makeBookWithCopy();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/mobile/copies/eligibility', ['code' => $copy->copy_code])
            ->assertOk();

        $this->assertTrue($response->json('data.loanable'));
        $this->assertSame($copy->copy_code, $response->json('data.copy.copy_code'));
        $this->assertSame(2, $response->json('data.quota_left'));
        $this->assertSame($book->id, $response->json('data.book.id'));
        $this->assertNull($response->json('data.reason_code'));
    }

    public function test_eligibility_reports_reason_for_unavailable_copy(): void
    {
        [$user, $member] = $this->makeMember();
        [, $copy] = $this->makeBookWithCopy('on_loan', 1, 0);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/mobile/copies/eligibility', ['code' => $copy->copy_code])
            ->assertOk();

        $this->assertFalse($response->json('data.loanable'));
        $this->assertSame('ON_LOAN', $response->json('data.reason_code'));
        $this->assertSame('Sedang dipinjam', $response->json('data.reason_text'));
    }

    public function test_eligibility_unknown_code_returns_404(): void
    {
        [$user, $member] = $this->makeMember();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/mobile/copies/eligibility', ['code' => 'PIP-EX-9999-9999'])
            ->assertStatus(404)
            ->assertJsonPath('errors.code', 'COPY_NOT_FOUND');
    }

    public function test_request_borrow_records_copy_code_as_preference_only(): void
    {
        [$user, $member] = $this->makeMember();
        [$book, $copy] = $this->makeBookWithCopy();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/mobile/borrowings/request', [
                'book_id' => $book->id,
                'copy_code' => $copy->copy_code,
            ])
            ->assertCreated();

        $this->assertSame($copy->copy_code, $response->json('data.borrowing.requested_copy_code'));
        $this->assertNull($response->json('data.borrowing.book_copy_id'));

        $borrowing = Borrowing::query()->findOrFail($response->json('data.borrowing.id'));
        $this->assertSame($copy->copy_code, $borrowing->requested_copy_code);
        $this->assertSame('available', $copy->fresh()->circulation_status);
    }

    public function test_request_borrow_rejects_copy_from_another_title(): void
    {
        [$user, $member] = $this->makeMember();
        [$book] = $this->makeBookWithCopy();
        [, $otherCopy] = $this->makeBookWithCopy('available', 1, 1);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/mobile/borrowings/request', [
                'book_id' => $book->id,
                'copy_code' => $otherCopy->copy_code,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.code', 'COPY_NOT_LOANABLE');
    }

    public function test_cancel_pending_request(): void
    {
        [$user, $member] = $this->makeMember();
        [$book] = $this->makeBookWithCopy();

        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(7),
            'status' => 'pending',
            'requested_copy_code' => 'PIP-EX-0001-0001',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mobile/borrowings/{$borrowing->id}/cancel")
            ->assertOk();

        $borrowing->refresh();
        $this->assertSame('cancelled', $borrowing->status);
        $this->assertNull($borrowing->requested_copy_code);
    }

    public function test_cancel_rejects_non_pending_and_foreign_borrowings(): void
    {
        [$user, $member] = $this->makeMember();
        [$otherUser, $other] = $this->makeMember(['email' => 'other'.uniqid().'@example.test']);
        [$book] = $this->makeBookWithCopy();

        $active = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(7),
            'status' => 'active',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mobile/borrowings/{$active->id}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('errors.code', 'INVALID_CANCEL_STATUS');

        $foreign = Borrowing::create([
            'member_id' => $other->id,
            'book_id' => $book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(7),
            'status' => 'pending',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mobile/borrowings/{$foreign->id}/cancel")
            ->assertForbidden();
    }

    public function test_book_detail_includes_copy_availability_without_unit_codes(): void
    {
        [$book, $copy] = $this->makeBookWithCopy();

        $response = $this->getJson("/api/mobile/catalog/books/{$book->id}")->assertOk();

        $this->assertSame(1, $response->json('data.copies_availability.total'));
        $this->assertSame(1, $response->json('data.copies_availability.available'));
        $this->assertSame(1, $response->json('data.book.copies_total'));

        $this->assertStringNotContainsString($copy->copy_code, $response->getContent());
    }

    /**
     * Blueprint Fase 8: payload ketersediaan +on_loan (aditif) — aplikasi
     * lama tetap jalan, badge tunggal memakai data eksemplar.
     */
    public function test_book_detail_includes_on_loan_count(): void
    {
        [$book, $copy] = $this->makeBookWithCopy();
        $copy->forceFill(['circulation_status' => 'on_loan'])->save();

        $this->getJson("/api/mobile/catalog/books/{$book->id}")->assertOk()
            ->assertJsonPath('data.book.copies_on_loan', 1)
            ->assertJsonPath('data.book.copies_total', 1)
            ->assertJsonPath('data.book.copies_available', 0);
    }

    /**
     * Detail ketersediaan kini memuat lokasi rak tiap eksemplar, tanpa
     * membocorkan copy_code unit (API-01 tetap: angka + rak, bukan kode).
     */
    public function test_book_detail_lists_rack_location_for_each_copy(): void
    {
        [$book, $copy] = $this->makeBookWithCopy();

        $location = \App\Models\Location::create([
            'code' => 'A-01-03',
            'name' => 'Rak Fiksi',
            'floor' => '1',
            'zone' => 'A',
            'shelf' => '01-03',
            'is_active' => true,
        ]);
        $copy->forceFill(['location_id' => $location->id])->save();

        $response = $this->getJson("/api/mobile/catalog/books/{$book->id}")->assertOk();

        $response->assertJsonPath('data.copies_availability.items.0.seq', 1)
            ->assertJsonPath('data.copies_availability.items.0.status', 'available')
            ->assertJsonPath('data.copies_availability.items.0.status_label', 'Tersedia')
            ->assertJsonPath('data.copies_availability.items.0.loanable', true)
            ->assertJsonPath('data.copies_availability.items.0.location.code', 'A-01-03')
            ->assertJsonPath('data.copies_availability.items.0.location.name', 'Rak Fiksi')
            ->assertJsonPath('data.copies_availability.items.0.location.shelf', '01-03')
            ->assertJsonPath('data.copies_availability.by_location.0.code', 'A-01-03')
            ->assertJsonPath('data.copies_availability.by_location.0.available', 1);

        $this->assertStringNotContainsString($copy->copy_code, $response->getContent());
    }
}
