<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CopyVerificationCommandTest extends TestCase
{
    use RefreshDatabase;

    private function makeBook(int $stock = 1, string $isbn = 'VER-0001'): Book
    {
        $category = Category::firstOrCreate(
            ['name' => 'Verify Category'],
            ['description' => 'Kategori uji verifikasi']
        );

        return Book::create([
            'title' => 'Buku Verifikasi '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => $isbn.'-'.random_int(1000, 9999),
            'category_id' => $category->id,
            'stock' => $stock,
        ]);
    }

    private function registeredCopy(Book $book, int $seq = 1): BookCopy
    {
        $copy = BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => $seq,
            'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $seq),
        ]);

        \App\Models\BookCopyEvent::create([
            'book_copy_id' => $copy->id,
            'event_type' => 'registered',
            'to_status' => 'pending_label',
            'actor_role' => 'system',
            'created_at' => now(),
        ]);

        return $copy;
    }

    private function makeMember(): Member
    {
        return Member::create([
            'member_id' => 'VER-M-'.random_int(100, 999),
            'account_type' => 'member',
            'name' => 'Anggota Verifikasi',
            'email' => 'ver'.random_int(100, 999).'@example.test',
            'password' => bcrypt('password123'),
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ]);
    }

    public function test_clean_data_passes_gate(): void
    {
        $book = $this->makeBook(2);
        $this->registeredCopy($book, 1);
        $this->registeredCopy($book, 2);

        $this->artisan('copies:verify')
            ->expectsOutputToContain('G-1 lulus')
            ->assertSuccessful();
    }

    public function test_stock_drift_fails_v1(): void
    {
        $book = $this->makeBook(3);
        $this->registeredCopy($book, 1);
        // Simulasikan cache basi: stok judul 3, salinan baru 1.
        Book::query()->whereKey($book->id)->update(['stock' => 3]);

        $this->artisan('copies:verify')
            ->expectsOutputToContain('G-1 BELUM lulus')
            ->assertFailed();
    }

    public function test_active_loan_without_copy_fails_v2(): void
    {
        $book = $this->makeBook(1);
        $this->registeredCopy($book, 1);

        Borrowing::create([
            'member_id' => $this->makeMember()->id,
            'book_id' => $book->id,
            'borrow_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'active',
            'fine' => 0,
        ]);

        $this->artisan('copies:verify')
            ->expectsOutputToContain('G-1 BELUM lulus')
            ->assertFailed();
    }

    public function test_copy_without_registered_event_fails_v5(): void
    {
        $book = $this->makeBook(1);
        BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
        ]);

        $this->artisan('copies:verify')
            ->expectsOutputToContain('G-1 BELUM lulus')
            ->assertFailed();
    }

    public function test_generated_column_check_is_skipped_on_sqlite(): void
    {
        $book = $this->makeBook(1);
        $this->registeredCopy($book, 1);

        $this->artisan('copies:verify')
            ->expectsOutputToContain('generated column hanya ada di MySQL')
            ->assertSuccessful();
    }
}
