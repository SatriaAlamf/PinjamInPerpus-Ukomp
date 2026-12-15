<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Services\Circulation\CopyQrResolver;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CopyQrResolverTest extends TestCase
{
    use RefreshDatabase;

    private CopyQrResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->resolver = app(CopyQrResolver::class);
    }

    private function makeBook(string $isbn = '9781234567890'): Book
    {
        $category = Category::firstOrCreate(['name' => 'QR Category']);

        return Book::create([
            'title' => 'Buku QR',
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => $isbn,
            'category_id' => $category->id,
            'stock' => 0,
        ]);
    }

    private function makeCopy(Book $book, string $status = 'available'): BookCopy
    {
        return BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
            'circulation_status' => $status,
        ]);
    }

    public function test_resolves_copy_code_variants(): void
    {
        $book = $this->makeBook();
        $copy = $this->makeCopy($book);

        foreach ([
            $copy->copy_code,
            ' '.strtolower($copy->copy_code).' ',
            sprintf('%04d-0001', $book->id),
        ] as $raw) {
            $result = $this->resolver->resolve($raw);
            $this->assertSame('copy', $result['type'], "gagal untuk {$raw}");
            $this->assertSame($copy->id, $result['copy']?->id);
            $this->assertSame($book->id, $result['book']?->id);
        }
    }

    public function test_resolves_retired_copy_without_authorising(): void
    {
        $book = $this->makeBook();
        $copy = $this->makeCopy($book, 'retired');

        $result = $this->resolver->resolve($copy->copy_code);

        $this->assertSame('copy', $result['type']);
        $this->assertSame('retired', $result['copy']?->circulation_status);
    }

    public function test_resolves_new_json_copy_payload(): void
    {
        $book = $this->makeBook();
        $copy = $this->makeCopy($book);

        $payload = json_encode([
            'type' => 'copy',
            'copy_code' => $copy->copy_code,
            'ulid' => $copy->ulid,
        ]);

        $result = $this->resolver->resolve((string) $payload);

        $this->assertSame('copy', $result['type']);
        $this->assertSame($copy->id, $result['copy']?->id);
    }

    public function test_resolves_json_ulid_only(): void
    {
        $book = $this->makeBook();
        $copy = $this->makeCopy($book);

        $result = $this->resolver->resolve((string) json_encode(['ulid' => $copy->ulid]));

        $this->assertSame('copy', $result['type']);
        $this->assertSame($copy->id, $result['copy']?->id);
    }

    public function test_resolves_legacy_book_json(): void
    {
        $book = $this->makeBook();

        $payload = json_encode([
            'type' => 'book',
            'id' => $book->id,
            'isbn' => $book->isbn,
            'title' => $book->title,
        ]);

        $result = $this->resolver->resolve((string) $payload);

        $this->assertSame('book', $result['type']);
        $this->assertSame($book->id, $result['book']?->id);
        $this->assertNull($result['copy']);
    }

    /** Blueprint §12: ISBN/ID polos tidak lagi ditebak — keduanya unknown. */
    public function test_isbn_and_numeric_id_are_not_guessed(): void
    {
        $book = $this->makeBook('978-1234-567-890');

        $this->assertSame('unknown', $this->resolver->resolve('978-1234-567-890')['type']);
        $this->assertSame('unknown', $this->resolver->resolve('9781234567890')['type']);
        $this->assertSame('unknown', $this->resolver->resolve((string) $book->id)['type']);
    }

    public function test_unknown_code_returns_unknown_with_normalised_code(): void
    {
        $result = $this->resolver->resolve('pip-ex-4242-0001');

        $this->assertSame('unknown', $result['type']);
        $this->assertSame('PIP-EX-4242-0001', $result['code']);
        $this->assertNull($result['copy']);
        $this->assertNull($result['book']);
    }

    public function test_empty_and_garbage_are_unknown(): void
    {
        $this->assertSame('unknown', $this->resolver->resolve('')['type']);
        $this->assertSame('unknown', $this->resolver->resolve('{bukan json')['type']);
        $this->assertSame('unknown', $this->resolver->resolve('abc def')['type']);
    }

    // ---------------------------------------------------------------
    // Blueprint v1.0 §12 — resolver diperketat, tanpa menebak
    // ---------------------------------------------------------------

    public function test_blueprint_resolver_rejects_numeric_id_guessing(): void
    {
        config(['copies.blueprint_v2' => true]);
        $book = $this->makeBook();

        // ID numerik polos tidak lagi dipetakan ke buku (menebak).
        $this->assertSame('unknown', $this->resolver->resolve((string) $book->id)['type']);
    }

    public function test_blueprint_resolver_still_resolves_explicit_formats(): void
    {
        config(['copies.blueprint_v2' => true]);
        $book = $this->makeBook();
        $copy = $this->makeCopy($book);

        // copy_code tetap dikenali.
        $result = $this->resolver->resolve($copy->copy_code);
        $this->assertSame('copy', $result['type']);
        $this->assertSame($copy->id, $result['copy']->id);

        // JSON copy tetap dikenali.
        $json = json_encode(['type' => 'copy', 'copy_code' => $copy->copy_code]);
        $result = $this->resolver->resolve((string) $json);
        $this->assertSame('copy', $result['type']);
        $this->assertSame($copy->id, $result['copy']->id);
    }

    public function test_same_qr_resolves_identically_across_endpoints(): void
    {
        // Kriteria Fase 7: satu QR → identitas sama di semua halaman.
        config(['copies.blueprint_v2' => true]);
        $book = $this->makeBook();
        $copy = $this->makeCopy($book);

        // 1. Lookup umum (halaman Manajemen Eksemplar / Scan).
        $admin = \App\Models\User::create([
            'name' => 'Staf Scan',
            'email' => 'scan-'.random_int(1000, 9999).'@perpus.test',
            'password' => \Illuminate\Support\Facades\Hash::make('Password123'),
            'role' => 'admin',
            'role_id' => \App\Models\Role::where('slug', 'admin')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        \App\Models\Admin::create(['user_id' => $admin->id]);

        $lookup = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/lookup', ['code' => $copy->copy_code])
            ->assertOk()
            ->json('data');

        $this->assertSame('copy', $lookup['type'] ?? 'copy');
        $this->assertSame($copy->copy_code, $lookup['copy']['copy_code'] ?? $lookup['copy_code']);

        // 2. Resolver service langsung — identitas sama.
        $resolved = app(\App\Services\Circulation\CopyQrResolver::class)->resolve($copy->copy_code);
        $this->assertSame($copy->id, $resolved['copy']->id);
        $this->assertSame($copy->copy_code, $resolved['code']);
    }
}
