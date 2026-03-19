<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\BookReview;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\ExtensionRequest;
use App\Models\Member;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FullIntegrationFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * =================================================================
     * TEST INTEGRASI PENUH: ALUR LENGKAP MOBILE USER ↔ WEB STAFF
     * =================================================================
     * Mensimulasikan skenario nyata dari awal sampai akhir:
     * 1. Staff login & setup buku
     * 2. Member register → Staff approve → Member login
     * 3. Member browse katalog & pinjam buku
     * 4. Staff konfirmasi peminjaman
     * 5. Member perpanjang → Staff approve
     * 6. Member kembalikan → Staff konfirmasi
     * 7. Member beri review
     * 8. Staff kirim notifikasi → Member baca
     */
    public function test_complete_library_system_flow(): void
    {
        // ==============================
        // FASE 1: SETUP - Staff Login & Buat Buku
        // ==============================

        // 1.1: Staff login
        $staff = User::create([
            'name' => 'Pustakawan Rina',
            'email' => 'rina@perpus.com',
            'password' => bcrypt('admin123'),
            'phone' => '021-5555555',
            'role' => 'admin',
        ]);

        $staffLoginResponse = $this->postJson('/api/staff/login', [
            'email' => 'rina@perpus.com',
            'password' => 'admin123',
        ]);

        $staffLoginResponse->assertStatus(200);
        $staffToken = $staffLoginResponse->json('data.token');

        // 1.2: Staff buat kategori
        $categoryResponse = $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson('/api/categories', [
                'name' => 'Novel',
                'description' => 'Buku-buku novel fiksi',
                'icon' => 'book-open',
                'color' => '#3B82F6',
            ]);

        $categoryResponse->assertStatus(201);
        $categoryId = $categoryResponse->json('data.id');

        // 1.3: Staff buat buku
        $bookResponse = $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson('/api/books', [
                'title' => 'Perahu Kertas',
                'author' => 'Dee Lestari',
                'publisher' => 'Bentang Pustaka',
                'publish_year' => 2009,
                'isbn' => '9789793062815',
                'category_id' => $categoryId,
                'stock' => 3,
                'description' => 'Novel tentang seni dan cinta',
                'pages' => 444,
                'language' => 'Indonesia',
            ]);

        $bookResponse->assertStatus(201);
        $bookId = $bookResponse->json('data.id');

        // ==============================
        // FASE 2: REGISTRASI MEMBER
        // ==============================

        // 2.1: Member register via mobile
        $registerResponse = $this->postJson('/api/member/register', [
            'name' => 'Dian Pratiwi',
            'email' => 'dian@gmail.com',
            'password' => 'dian2026',
            'password_confirmation' => 'dian2026',
            'phone' => '085678901234',
            'address' => 'Jl. Anggrek No. 15, Bandung',
            'type' => 'Mahasiswa',
        ]);

        $registerResponse->assertStatus(201);

        // 2.2: Member coba login (masih pending, harus ditolak)
        $failedLogin = $this->postJson('/api/member/login', [
            'email' => 'dian@gmail.com',
            'password' => 'dian2026',
        ]);

        $failedLogin->assertStatus(403);

        // 2.3: Staff lihat daftar pending registrations
        $pendingResponse = $this->withHeader('Authorization', "Bearer $staffToken")
            ->getJson('/api/confirmations/registrations');

        $pendingResponse->assertStatus(200);

        // 2.4: Staff approve member
        $member = Member::where('email', 'dian@gmail.com')->first();

        $approveResponse = $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson("/api/members/{$member->id}/approve");

        $approveResponse->assertStatus(200);

        // 2.5: Member login berhasil
        $loginResponse = $this->postJson('/api/member/login', [
            'email' => 'dian@gmail.com',
            'password' => 'dian2026',
        ]);

        $loginResponse->assertStatus(200);
        $memberToken = $loginResponse->json('data.token');

        // ==============================
        // FASE 3: BROWSE & PINJAM BUKU
        // ==============================

        // 3.1: Member browse home
        $homeResponse = $this->withHeader('Authorization', "Bearer $memberToken")
            ->getJson('/api/mobile/home/authenticated');

        $homeResponse->assertStatus(200);

        // 3.2: Member lihat katalog
        $catalogResponse = $this->getJson('/api/mobile/catalog/categories');
        $catalogResponse->assertStatus(200);

        // 3.3: Member search buku
        $searchResponse = $this->getJson('/api/mobile/catalog/search?q=Perahu');
        $searchResponse->assertStatus(200);

        // 3.4: Member lihat detail buku
        $detailResponse = $this->getJson("/api/mobile/catalog/books/{$bookId}");
        $detailResponse->assertStatus(200);

        // 3.5: Member request peminjaman
        $borrowResponse = $this->withHeader('Authorization', "Bearer $memberToken")
            ->postJson('/api/mobile/borrowings/request', [
                'book_id' => $bookId,
            ]);

        $borrowResponse->assertStatus(201);
        $borrowingId = $borrowResponse->json('data.id');

        // ==============================
        // FASE 4: STAFF KONFIRMASI PEMINJAMAN
        // ==============================

        // 4.1: Staff lihat pending borrowings
        $pendingBorrowings = $this->withHeader('Authorization', "Bearer $staffToken")
            ->getJson('/api/confirmations/borrowings');

        $pendingBorrowings->assertStatus(200);

        // 4.2: Staff konfirmasi peminjaman
        $confirmBorrow = $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson("/api/borrowings/{$borrowingId}/confirm");

        $confirmBorrow->assertStatus(200);

        // 4.3: Member cek peminjaman aktif
        $activeBorrowings = $this->withHeader('Authorization', "Bearer $memberToken")
            ->getJson('/api/mobile/borrowings/active');

        $activeBorrowings->assertStatus(200);

        // ==============================
        // FASE 5: PERPANJANGAN
        // ==============================

        // 5.1: Member request perpanjangan
        $extendResponse = $this->withHeader('Authorization', "Bearer $memberToken")
            ->postJson("/api/mobile/borrowings/{$borrowingId}/extend", [
                'reason' => 'Masih perlu waktu untuk menyelesaikan buku',
            ]);

        $extendResponse->assertStatus(201);
        $extensionId = $extendResponse->json('data.id');

        // 5.2: Staff lihat pending extensions
        $pendingExt = $this->withHeader('Authorization', "Bearer $staffToken")
            ->getJson('/api/confirmations/extensions');

        $pendingExt->assertStatus(200);

        // 5.3: Staff approve perpanjangan
        $approveExt = $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson("/api/extensions/{$extensionId}/approve");

        $approveExt->assertStatus(200);

        // ==============================
        // FASE 6: PENGEMBALIAN
        // ==============================

        // 6.1: Member request pengembalian
        $returnRequest = $this->withHeader('Authorization', "Bearer $memberToken")
            ->postJson("/api/mobile/borrowings/{$borrowingId}/request-return");

        $returnRequest->assertStatus(200);

        // 6.2: Staff lihat waiting returns
        $waitingReturns = $this->withHeader('Authorization', "Bearer $staffToken")
            ->getJson('/api/confirmations/returns');

        $waitingReturns->assertStatus(200);

        // 6.3: Staff konfirmasi pengembalian
        $confirmReturn = $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson("/api/borrowings/{$borrowingId}/confirm-return", [
                'book_condition' => 'good',
            ]);

        $confirmReturn->assertStatus(200);

        // 6.4: Member cek riwayat
        $history = $this->withHeader('Authorization', "Bearer $memberToken")
            ->getJson('/api/mobile/borrowings/history');

        $history->assertStatus(200);

        // ==============================
        // FASE 7: REVIEW
        // ==============================

        // 7.1: Member beri review
        $reviewResponse = $this->withHeader('Authorization', "Bearer $memberToken")
            ->postJson('/api/mobile/reviews', [
                'book_id' => $bookId,
                'rating' => 5,
                'comment' => 'Buku yang sangat menyentuh hati. Sangat merekomendasikan!',
            ]);

        $reviewResponse->assertStatus(201);

        // 7.2: Review terlihat di detail buku
        $bookDetail = $this->getJson("/api/mobile/catalog/books/{$bookId}");
        $bookDetail->assertStatus(200);

        // ==============================
        // FASE 8: NOTIFIKASI
        // ==============================

        // 8.1: Staff kirim notifikasi ke member
        $notifResponse = $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson('/api/notifications/send', [
                'member_id' => $member->id,
                'title' => 'Terima Kasih',
                'message' => 'Terima kasih telah mengembalikan buku tepat waktu!',
                'type' => 'general',
            ]);

        $notifResponse->assertStatus(201);

        // 8.2: Member cek notifikasi
        $notifList = $this->withHeader('Authorization', "Bearer $memberToken")
            ->getJson('/api/mobile/notifications');

        $notifList->assertStatus(200);

        // 8.3: Member cek unread count
        $unreadCount = $this->withHeader('Authorization', "Bearer $memberToken")
            ->getJson('/api/mobile/notifications/unread-count');

        $unreadCount->assertStatus(200);

        // 8.4: Member mark all as read
        $markRead = $this->withHeader('Authorization', "Bearer $memberToken")
            ->postJson('/api/mobile/notifications/read-all');

        $markRead->assertStatus(200);

        // ==============================
        // FASE 9: STATISTIK & PROFILE
        // ==============================

        // 9.1: Member lihat statistik
        $stats = $this->withHeader('Authorization', "Bearer $memberToken")
            ->getJson('/api/mobile/borrowings/statistics');

        $stats->assertStatus(200);

        // 9.2: Member lihat profil
        $profile = $this->withHeader('Authorization', "Bearer $memberToken")
            ->getJson('/api/member/profile');

        $profile->assertStatus(200);

        // 9.3: Staff lihat dashboard
        $dashboard = $this->withHeader('Authorization', "Bearer $staffToken")
            ->getJson('/api/dashboard');

        $dashboard->assertStatus(200);

        // ==============================
        // FASE 10: CLEANUP
        // ==============================

        // 10.1: Member logout
        $memberLogout = $this->withHeader('Authorization', "Bearer $memberToken")
            ->postJson('/api/member/logout');

        $memberLogout->assertStatus(200);

        // 10.2: Staff logout 
        $staffLogout = $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson('/api/staff/logout');

        $staffLogout->assertStatus(200);
    }

    /**
     * =================================================================
     * TEST: ALUR PENOLAKAN (REJECTION FLOW)
     * =================================================================
     * Staff reject registration, borrowing, return, extension
     */
    public function test_rejection_flow(): void
    {
        $staff = User::create([
            'name' => 'Admin',
            'email' => 'admin@perpus.com',
            'password' => bcrypt('admin123'),
            'role' => 'admin',
        ]);
        $staffToken = $staff->createToken('staff-token')->plainTextToken;

        $category = Category::create(['name' => 'Sains', 'description' => 'Science']);
        $book = Book::create([
            'title' => 'Fisika Dasar',
            'author' => 'Halliday',
            'publisher' => 'Wiley',
            'publish_year' => 2020,
            'isbn' => '9780470469118',
            'category_id' => $category->id,
            'stock' => 2,
        ]);

        // Register member
        $this->postJson('/api/member/register', [
            'name' => 'Calon Ditolak',
            'email' => 'reject@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'phone' => '08111',
            'address' => 'Jl. Reject',
            'type' => 'Umum',
        ])->assertStatus(201);

        // Staff reject registration
        $pendingMember = Member::where('email', 'reject@example.com')->first();
        $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson("/api/members/{$pendingMember->id}/reject", [
                'reason' => 'Data identitas tidak lengkap',
            ])->assertStatus(200);

        // Create approved member for borrowing rejection test
        $member = Member::create([
            'name' => 'Active Member',
            'email' => 'active@example.com',
            'password' => bcrypt('password123'),
            'phone' => '08222',
            'address' => 'Jl. Active',
            'type' => 'Siswa',
            'status' => 'active',
            'member_id' => 'M001',
        ]);
        $memberToken = $member->createToken('member-token')->plainTextToken;

        // Member request borrow
        $borrowResponse = $this->withHeader('Authorization', "Bearer $memberToken")
            ->postJson('/api/mobile/borrowings/request', ['book_id' => $book->id]);
        $borrowResponse->assertStatus(201);
        $borrowingId = $borrowResponse->json('data.id');

        // Staff reject borrowing
        $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson("/api/borrowings/{$borrowingId}/reject", [
                'reason' => 'Stok habis untuk pemeliharaan',
            ])->assertStatus(200);

        $this->assertDatabaseHas('borrowings', [
            'id' => $borrowingId,
            'status' => 'cancelled',
        ]);

        // Create active borrowing for return rejection
        $borrowing2 = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(7),
            'status' => 'active',
        ]);

        // Member request return
        $this->withHeader('Authorization', "Bearer $memberToken")
            ->postJson("/api/mobile/borrowings/{$borrowing2->id}/request-return")
            ->assertStatus(200);

        // Staff reject return
        $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson("/api/borrowings/{$borrowing2->id}/reject-return", [
                'reason' => 'Buku harus dikembalikan langsung ke loket',
            ])->assertStatus(200);

        // Create extension for rejection
        $borrowing3 = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(7),
            'status' => 'active',
        ]);

        $extResponse = $this->withHeader('Authorization', "Bearer $memberToken")
            ->postJson("/api/mobile/borrowings/{$borrowing3->id}/extend", [
                'reason' => 'Mau perpanjang dong',
            ]);
        $extResponse->assertStatus(201);
        $extensionId = $extResponse->json('data.id');

        // Staff reject extension
        $this->withHeader('Authorization', "Bearer $staffToken")
            ->postJson("/api/extensions/{$extensionId}/reject", [
                'reason' => 'Sudah diperpanjang maksimal',
            ])->assertStatus(200);

        $this->assertDatabaseHas('extension_requests', [
            'id' => $extensionId,
            'status' => 'rejected',
        ]);
    }

    /**
     * =================================================================
     * TEST: HEALTH CHECK
     * =================================================================
     */
    public function test_health_check(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200);
    }
}
