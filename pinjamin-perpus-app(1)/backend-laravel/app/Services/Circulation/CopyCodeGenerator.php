<?php

namespace App\Services\Circulation;

use App\Exceptions\CopyTransitionException;
use App\Models\Book;
use App\Models\BookCopy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Pembangkit identitas eksemplar (R-ID01..R-ID05).
 *
 * Tidak menyimpan model dan tidak menulis event: pemanggil
 * (CopyRegistrationService) yang menyimpan di transaksi yang sama.
 */
class CopyCodeGenerator
{
    public const MAX_SEQ = 9999;

    /**
     * @return array{ulid:string,copy_seq:int,copy_code:string}
     */
    public function generate(Book $book): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('CopyCodeGenerator::generate() wajib dipanggil di dalam DB::transaction (R-ID01).');
        }

        $locked = Book::query()->whereKey($book->id)->lockForUpdate()->firstOrFail();
        $maxSeq = (int) BookCopy::query()->where('book_id', $locked->id)->max('copy_seq');
        $seq = $maxSeq + 1;

        if ($seq > self::MAX_SEQ) {
            throw new CopyTransitionException(
                'COPY_SEQ_EXHAUSTED',
                "Judul {$locked->id} sudah mencapai batas ".self::MAX_SEQ.' eksemplar.',
                ['book_id' => (int) $locked->id, 'max_seq' => self::MAX_SEQ]
            );
        }

        return [
            'ulid' => (string) Str::ulid(),
            'copy_seq' => $seq,
            'copy_code' => $this->code($locked->id, $seq),
        ];
    }

    public function code(int $bookId, int $seq): string
    {
        return sprintf('PIP-EX-%04d-%04d', $bookId, $seq);
    }

    /**
     * Normalisasi input manual (R-ID06 / doc 02 §2.2): trim, uppercase,
     * buang spasi/underscore, tambahkan prefix bila hanya "0007-0003".
     */
    public static function normalize(string $raw): string
    {
        $value = strtoupper(trim($raw));
        $value = str_replace([' ', '_'], '-', $value);
        $value = preg_replace('/-+/', '-', $value) ?? $value;
        $value = preg_replace('/^PIP-?EX-?/', 'PIP-EX-', $value) ?? $value;

        if (preg_match('/^(?:PIP-EX-)?(\d{4,6})-(\d{4})$/', $value, $matches) === 1) {
            return 'PIP-EX-'.$matches[1].'-'.$matches[2];
        }

        return $value;
    }
}
