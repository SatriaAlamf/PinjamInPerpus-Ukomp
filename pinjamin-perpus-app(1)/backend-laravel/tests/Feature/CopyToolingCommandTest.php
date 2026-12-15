<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CopyToolingCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    private function makeAdmin(): User
    {
        $user = User::create([
            'name' => 'Admin Tooling',
            'email' => 'tooling-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'admin',
            'role_id' => Role::where('slug', 'admin')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeBook(int $copies = 2): Book
    {
        $category = Category::firstOrCreate(['name' => 'Tooling Category']);

        $book = Book::create([
            'title' => 'Buku Tooling '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2026,
            'isbn' => 'TOOL-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);

        for ($i = 1; $i <= $copies; $i++) {
            BookCopy::factory()->available()->create([
                'book_id' => $book->id,
                'copy_seq' => $i,
                'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $i),
            ]);
        }

        return $book;
    }

    /** Blueprint D-Q2: reconcile command kini read-only. */
    public function test_reconcile_command_reports_drift_read_only(): void
    {
        $book = $this->makeBook(2);
        $book->forceFill(['stock' => 7])->save();

        $this->artisan('copies:reconcile')->assertExitCode(1);

        // Data tidak berubah.
        $this->assertSame(7, (int) $book->fresh()->stock);
    }

    public function test_opname_command_writes_csv_with_blank_count_column(): void
    {
        $this->makeBook(2);

        $this->artisan('copies:opname', ['--path' => 'opname/test.csv'])->assertExitCode(0);

        Storage::disk('local')->assertExists('opname/test.csv');

        $csv = Storage::disk('local')->get('opname/test.csv');
        $lines = array_values(array_filter(explode("\n", trim($csv))));

        $this->assertStringContainsString('copy_code', $lines[0]);
        $this->assertStringContainsString('hitung_fisik', $lines[0]);
        $this->assertCount(3, $lines);
    }

    /** Blueprint §8.3: modul label dihapus — command tidak terdaftar lagi. */
    public function test_labels_command_is_removed(): void
    {
        $this->expectException(\Symfony\Component\Console\Exception\CommandNotFoundException::class);

        $this->artisan('copies:labels', ['--codes' => 'PIP-EX-0001-0001']);
    }
}
