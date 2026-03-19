<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\Category;
use App\Models\BookReview;
use App\Models\Member;
use App\Models\Banner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;
    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create([
            'name' => 'Fiksi',
            'description' => 'Buku-buku fiksi',
            'icon' => 'book',
            'color' => '#FF5733',
        ]);

        $this->book = Book::create([
            'title' => 'Laskar Pelangi',
            'author' => 'Andrea Hirata',
            'publisher' => 'Bentang Pustaka',
            'publish_year' => 2005,
            'isbn' => '9789793062792',
            'category_id' => $this->category->id,
            'stock' => 5,
            'description' => 'Novel tentang kehidupan anak-anak Belitung',
            'pages' => 529,
            'language' => 'Indonesia',
        ]);
    }

    /**
     * =============================================
     * ALUR 3: KATALOG BUKU (MOBILE - PUBLIC)
     * =============================================
     * Mobile user bisa browse buku tanpa login
     */

    // --- CATEGORIES ---

    public function test_can_get_categories_list(): void
    {
        Category::create(['name' => 'Non-Fiksi', 'description' => 'Non fiction']);
        Category::create(['name' => 'Sains', 'description' => 'Science books']);

        $response = $this->getJson('/api/categories');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_get_category_detail(): void
    {
        $response = $this->getJson("/api/categories/{$this->category->id}");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_get_books_by_category(): void
    {
        $response = $this->getJson("/api/categories/{$this->category->id}/books");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    // --- BOOKS (PUBLIC) ---

    public function test_can_get_books_list(): void
    {
        $response = $this->getJson('/api/books');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_search_books(): void
    {
        Book::create([
            'title' => 'Sang Pemimpi',
            'author' => 'Andrea Hirata',
            'publisher' => 'Bentang Pustaka',
            'publish_year' => 2006,
            'isbn' => '9789793062808',
            'category_id' => $this->category->id,
            'stock' => 3,
        ]);

        $response = $this->getJson('/api/books?search=Pemimpi');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_filter_books_by_category(): void
    {
        $response = $this->getJson("/api/books?category_id={$this->category->id}");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_filter_available_books(): void
    {
        $response = $this->getJson('/api/books?available=true');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_get_book_detail(): void
    {
        $response = $this->getJson("/api/books/{$this->book->id}");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_get_book_reviews(): void
    {
        $member = Member::create([
            'name' => 'Reviewer',
            'email' => 'reviewer@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. Test',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        BookReview::create([
            'book_id' => $this->book->id,
            'member_id' => $member->id,
            'rating' => 5,
            'comment' => 'Buku yang sangat bagus!',
        ]);

        $response = $this->getJson("/api/books/{$this->book->id}/reviews");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_get_popular_books(): void
    {
        $response = $this->getJson('/api/books/popular');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_get_new_arrivals(): void
    {
        $response = $this->getJson('/api/books/new-arrivals');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_find_book_by_qr(): void
    {
        $response = $this->postJson('/api/books/find-by-qr', [
            'qr_data' => '9789793062792',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_find_by_qr_fails_with_invalid_data(): void
    {
        $response = $this->postJson('/api/books/find-by-qr', [
            'qr_data' => 'NONEXISTENT_CODE',
        ]);

        $response->assertStatus(404);
    }

    // --- MOBILE CATALOG ENDPOINTS ---

    public function test_mobile_catalog_categories(): void
    {
        $response = $this->getJson('/api/mobile/catalog/categories');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_mobile_catalog_search(): void
    {
        $response = $this->getJson('/api/mobile/catalog/search?q=Laskar');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_mobile_catalog_search_requires_min_2_chars(): void
    {
        $response = $this->getJson('/api/mobile/catalog/search?q=A');

        $response->assertStatus(422);
    }

    public function test_mobile_catalog_book_detail(): void
    {
        $response = $this->getJson("/api/mobile/catalog/books/{$this->book->id}");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_mobile_catalog_book_reviews(): void
    {
        $response = $this->getJson("/api/mobile/catalog/books/{$this->book->id}/reviews");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_mobile_catalog_popular(): void
    {
        $response = $this->getJson('/api/mobile/catalog/popular');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_mobile_catalog_new_arrivals(): void
    {
        $response = $this->getJson('/api/mobile/catalog/new-arrivals');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_mobile_catalog_find_by_qr(): void
    {
        $response = $this->postJson('/api/mobile/catalog/find-by-qr', [
            'qr_data' => '9789793062792',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_mobile_catalog_books_by_category(): void
    {
        $response = $this->getJson("/api/mobile/catalog/categories/{$this->category->id}/books");

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    // --- MOBILE HOME ---

    public function test_mobile_home(): void
    {
        $response = $this->getJson('/api/mobile/home');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_mobile_home_authenticated(): void
    {
        $member = Member::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
            'phone' => '08111',
            'address' => 'Jl. Test',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);

        $token = $member->createToken('member-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/mobile/home/authenticated');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    // --- BANNERS ---

    public function test_can_get_active_banners(): void
    {
        Banner::create([
            'title' => 'Promo Baca',
            'subtitle' => 'Baca sepuasnya',
            'image' => 'https://example.com/banner.jpg',
            'is_active' => true,
            'order' => 1,
        ]);

        $response = $this->getJson('/api/banners/active');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    // --- LIBRARY INFO ---

    public function test_can_get_library_info(): void
    {
        $response = $this->getJson('/api/library-info');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_can_get_borrowing_rules(): void
    {
        $response = $this->getJson('/api/borrowing-rules');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    // --- STAFF BOOK MANAGEMENT ---

    public function test_staff_can_create_book(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/books', [
                'title' => 'Bumi Manusia',
                'author' => 'Pramoedya Ananta Toer',
                'publisher' => 'Hasta Mitra',
                'publish_year' => 1980,
                'isbn' => '9789799731234',
                'category_id' => $this->category->id,
                'stock' => 10,
                'description' => 'Novel sejarah Indonesia',
                'pages' => 535,
                'language' => 'Indonesia',
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('books', [
            'title' => 'Bumi Manusia',
            'isbn' => '9789799731234',
        ]);
    }

    public function test_staff_can_update_book(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->putJson("/api/books/{$this->book->id}", [
                'stock' => 10,
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('books', [
            'id' => $this->book->id,
            'stock' => 10,
        ]);
    }

    public function test_staff_can_delete_book(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->deleteJson("/api/books/{$this->book->id}");

        $response->assertStatus(200);
    }

    public function test_staff_can_get_book_qr_code(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->getJson("/api/books/{$this->book->id}/qr-code");

        $response->assertStatus(200);
    }

    // --- STAFF CATEGORY MANAGEMENT ---

    public function test_staff_can_create_category(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/categories', [
                'name' => 'Sejarah',
                'description' => 'Buku-buku sejarah',
            ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);
    }

    public function test_staff_can_update_category(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->putJson("/api/categories/{$this->category->id}", [
                'description' => 'Updated description',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_cannot_delete_category_with_books(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $token = $staff->createToken('staff-token')->plainTextToken;

        // Category has a book, should fail
        $response = $this->withHeader('Authorization', "Bearer $token")
            ->deleteJson("/api/categories/{$this->category->id}");

        $response->assertStatus(400);
    }
}
