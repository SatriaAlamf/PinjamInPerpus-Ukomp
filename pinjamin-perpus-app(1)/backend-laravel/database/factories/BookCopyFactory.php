<?php

namespace Database\Factories;

use App\Models\BookCopy;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BookCopy>
 *
 * Catatan penggunaan: book_id wajib diberikan pemanggil, mis.
 * BookCopy::factory()->create(['book_id' => $book->id]).
 */
class BookCopyFactory extends Factory
{
    protected $model = BookCopy::class;

    public function definition(): array
    {
        // Tidak memakai faker->unique(): generator unik bersama dapat habis
        // setelah ratusan test membuat salinan, menyebabkan OverflowException.
        $bookSeq = random_int(1, 999999);
        $copySeq = random_int(1, 9999);

        return [
            'ulid' => (string) Str::ulid(),
            'copy_code' => sprintf('PIP-EX-%06d-%04d', $bookSeq, $copySeq),
            'copy_seq' => $copySeq,
            'location_id' => null,
            'circulation_status' => 'available',
            'condition' => 'good',
        ];
    }

    public function available(): static
    {
        return $this->state(fn () => [
            'circulation_status' => 'available',
        ]);
    }

    public function onLoan(): static
    {
        return $this->state(fn () => [
            'circulation_status' => 'on_loan',
        ]);
    }

    public function poor(): static
    {
        return $this->state(fn () => ['condition' => 'poor']);
    }
}
