<?php

namespace App\Services\Circulation;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checkout batch berbasis eksemplar (04 §5.7).
 *
 * Tetap memakai LoanService untuk kuota, denda, dan audit sehingga aturan
 * lama tidak terduplikasi. Bila judul belum punya eksemplar, item tetap
 * dibuat seperti perilaku lama (book_copy_id NULL).
 */
class CopyCheckoutService
{
    public const MAX_ITEMS = 10;

    public function __construct(
        private readonly LoanService $loans,
        private readonly CopyQrResolver $resolver,
    ) {}

    /**
     * @param  array<int,array{book_id:int,copy_code?:string|null}>  $items
     * @return array{batch:string,checkout_key:string,borrowings:array<int,Borrowing>,replay:bool}
     *
     * @throws ValidationException
     */
    public function checkout(
        Member $member,
        array $items,
        ?User $actor = null,
        ?string $idempotencyKey = null,
        ?string $notes = null,
    ): array {
        if ($items === [] || count($items) > self::MAX_ITEMS) {
            throw ValidationException::withMessages([
                'items' => 'Jumlah item harus antara 1 dan '.self::MAX_ITEMS.'.',
            ]);
        }

        $codes = array_filter(array_map(
            fn (array $item) => isset($item['copy_code']) && $item['copy_code'] !== ''
                ? CopyCodeGenerator::normalize((string) $item['copy_code'])
                : null,
            $items
        ));

        if (count($codes) !== count(array_unique($codes))) {
            throw ValidationException::withMessages([
                'items' => 'Ada eksemplar yang dikirim lebih dari sekali.',
            ]);
        }

        $checkoutKey = $idempotencyKey !== null && $idempotencyKey !== ''
            ? 'idem-'.substr(hash('sha256', $idempotencyKey), 0, 50)
            : null;

        return DB::transaction(function () use ($member, $items, $actor, $checkoutKey, $notes) {
            if ($checkoutKey !== null) {
                $existing = Borrowing::query()
                    ->where('checkout_key', $checkoutKey)
                    ->orderBy('id')
                    ->get();

                if ($existing->isNotEmpty()) {
                    return [
                        'batch' => (string) $existing->first()->loan_batch_id,
                        'checkout_key' => $checkoutKey,
                        'borrowings' => $existing->all(),
                        'replay' => true,
                    ];
                }
            }

            $batch = (string) Str::ulid();
            $key = $checkoutKey ?? $batch;
            $created = [];

            // Blueprint v1.0 §9.1: validasi tiap unit lebih dulu agar
            // kegagalan satu unit ditampilkan pada baris unit tersebut,
            // bukan sebagai satu pesan umum. Transaksi tetap all-or-nothing.
            $itemErrors = $this->validateItems($member, $items);

            if ($itemErrors !== []) {
                throw ValidationException::withMessages($itemErrors);
            }

            foreach ($items as $item) {
                $book = Book::query()->findOrFail((int) $item['book_id']);
                $preferred = null;

                // COPIES_ENFORCE_CHECKOUT: judul yang sudah punya salinan wajib
                // dipinjam lewat eksemplar tertentu (scan label).
                if (config('copies.enforce_checkout')
                    && empty($item['copy_code'])
                    && $book->copies()->exists()) {
                    throw new \App\Exceptions\CopyTransitionException(
                        'COPY_REQUIRED',
                        "Checkout judul \"{$book->title}\" wajib memilih eksemplar.",
                        ['book_id' => $book->id],
                        422
                    );
                }

                if (! empty($item['copy_code'])) {
                    $code = CopyCodeGenerator::normalize((string) $item['copy_code']);
                    $resolved = $this->resolver->resolve($code);
                    $copy = $resolved['copy'];

                    if ($copy === null) {
                        throw ValidationException::withMessages([
                            'items' => "Eksemplar {$code} tidak ditemukan.",
                        ]);
                    }

                    if ((int) $copy->book_id !== (int) $book->id) {
                        throw ValidationException::withMessages([
                            'items' => "Eksemplar {$code} bukan milik judul yang dipilih.",
                        ]);
                    }

                    $preferred = $copy;
                }

                $created[] = $this->loans->createLoan(
                    member: $member,
                    book: $book,
                    actor: $actor,
                    autoConfirm: true,
                    conditionOnLoan: null,
                    notes: $notes,
                    channel: 'web',
                    preferredCopy: $preferred,
                    loanBatchId: $batch,
                    checkoutKey: $key,
                );
            }

            return [
                'batch' => $batch,
                'checkout_key' => $key,
                'borrowings' => $created,
                'replay' => false,
            ];
        });
    }

    /**
     * Validasi awal per item (tanpa lock — validasi final tetap di
     * LoanService di dalam lock). Kunci error = copy_code agar UI dapat
     * menampilkan kesalahan pada baris unit yang bersangkutan.
     *
     * @param  array<int,array{book_id:int,copy_code?:string|null}>  $items
     * @return array<string,string>
     */
    private function validateItems(Member $member, array $items): array
    {
        $errors = [];
        $seenCodes = [];

        foreach ($items as $index => $item) {
            $book = Book::query()->find((int) $item['book_id']);

            if ($book === null) {
                $errors["items.{$index}.book_id"] = 'Judul tidak ditemukan.';
                continue;
            }

            if (config('copies.enforce_checkout') && empty($item['copy_code']) && $book->copies()->exists()) {
                $errors["items.{$index}.copy_code"] = "Checkout judul \"{$book->title}\" wajib memilih eksemplar.";
                continue;
            }

            if (empty($item['copy_code'])) {
                continue;
            }

            $code = CopyCodeGenerator::normalize((string) $item['copy_code']);

            if (in_array($code, $seenCodes, true)) {
                $errors["items.{$index}.copy_code"] = "Eksemplar {$code} dikirim lebih dari sekali.";
                continue;
            }
            $seenCodes[] = $code;

            $resolved = $this->resolver->resolve($code);
            $copy = $resolved['copy'];

            if ($copy === null) {
                $errors["items.{$index}.copy_code"] = "Eksemplar {$code} tidak ditemukan.";
                continue;
            }

            if ((int) $copy->book_id !== (int) $book->id) {
                $errors["items.{$index}.copy_code"] = "Eksemplar {$code} bukan milik judul yang dipilih.";
                continue;
            }

            if ($copy->circulation_status !== 'available') {
                $errors["items.{$index}.copy_code"] = "Eksemplar {$code} tidak dapat dipinjam (".$this->describeStatus($copy->circulation_status).').';
                continue;
            }

            $condition = \App\Enums\CopyCondition::tryFrom((string) $copy->condition);
            if ($condition !== null && ! $condition->isLoanable()) {
                $errors["items.{$index}.copy_code"] = "Eksemplar {$code} berkondisi {$condition->label()} dan tidak boleh dipinjam.";
                continue;
            }

            $alreadyBorrowed = Borrowing::query()
                ->where('member_id', $member->id)
                ->where('book_copy_id', $copy->id)
                ->whereIn('status', ['active', 'overdue', 'waiting_return'])
                ->exists();

            if ($alreadyBorrowed) {
                $errors["items.{$index}.copy_code"] = "Eksemplar {$code} sedang dipinjam anggota ini.";
            }
        }

        return $errors;
    }

    private function describeStatus(string $status): string
    {
        return match ($status) {
            'on_loan' => 'sedang dipinjam',
            'maintenance' => 'dalam pemeliharaan',
            'lost' => 'dilaporkan hilang',
            'retired' => 'sudah dikeluarkan dari koleksi',
            default => 'tidak tersedia',
        };
    }
}
