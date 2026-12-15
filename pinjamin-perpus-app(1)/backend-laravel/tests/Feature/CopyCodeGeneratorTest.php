<?php

namespace Tests\Feature;

use App\Enums\CopyCondition;
use App\Exceptions\CopyTransitionException;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Services\Circulation\CopyCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CopyCodeGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private function makeBook(): Book
    {
        $category = Category::firstOrCreate(['name' => 'Generator Category']);

        return Book::create([
            'title' => 'Buku Generator '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'GEN-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);
    }

    public function test_generates_sequential_identity_inside_transaction(): void
    {
        $book = $this->makeBook();
        $generator = app(CopyCodeGenerator::class);

        [$first, $second] = DB::transaction(function () use ($generator, $book) {
            $first = $generator->generate($book);
            $this->persist($book, $first);
            $second = $generator->generate($book);

            return [$first, $second];
        });

        $this->assertSame(1, $first['copy_seq']);
        $this->assertSame(sprintf('PIP-EX-%04d-0001', $book->id), $first['copy_code']);
        $this->assertSame(26, strlen($first['ulid']));

        $this->assertSame(2, $second['copy_seq']);
        $this->assertSame(sprintf('PIP-EX-%04d-0002', $book->id), $second['copy_code']);
    }

    public function test_rejects_when_sequence_exhausted(): void
    {
        $book = $this->makeBook();

        BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => CopyCodeGenerator::MAX_SEQ,
            'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, CopyCodeGenerator::MAX_SEQ),
            'condition' => CopyCondition::GOOD->value,
        ]);

        try {
            DB::transaction(fn () => app(CopyCodeGenerator::class)->generate($book));
            $this->fail('Seharusnya melempar COPY_SEQ_EXHAUSTED.');
        } catch (CopyTransitionException $e) {
            $this->assertSame('COPY_SEQ_EXHAUSTED', $e->errorCode);
        }
    }

    public function test_normalizes_manual_codes(): void
    {
        $this->assertSame('PIP-EX-0007-0003', CopyCodeGenerator::normalize('  pip-ex-0007-0003 '));
        $this->assertSame('PIP-EX-0007-0003', CopyCodeGenerator::normalize('0007-0003'));
        $this->assertSame('PIP-EX-0007-0003', CopyCodeGenerator::normalize('PIP_EX_0007_0003'));
    }

    /** @param array{ulid:string,copy_seq:int,copy_code:string} $identity */
    private function persist(Book $book, array $identity): void
    {
        $copy = new BookCopy;
        $copy->forceFill([
            'ulid' => $identity['ulid'],
            'copy_code' => $identity['copy_code'],
            'book_id' => $book->id,
            'copy_seq' => $identity['copy_seq'],
            'circulation_status' => 'available',
            'condition' => 'good',
        ])->save();
    }
}
