<?php

namespace App\Services\Fines;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Setting;
use Carbon\Carbon;

class FineCalculatorService
{
    public function buildChargesForReturn(Borrowing $borrowing, string $bookCondition = 'good'): array
    {
        $charges = [];

        $lateCharge = $this->buildLateCharge($borrowing);
        if ($lateCharge !== null) {
            $charges[] = $lateCharge;
        }

        if ($bookCondition === 'damaged') {
            $charges[] = $this->buildDamageCharge($borrowing->book);
        }

        if ($bookCondition === 'lost') {
            $charges[] = $this->buildLostCharge($borrowing->book);
        }

        return $charges;
    }

    public function buildLateCharge(Borrowing $borrowing): ?array
    {
        $dueDate = Carbon::parse($borrowing->due_date)->startOfDay();
        $referenceDate = $borrowing->return_date
            ? Carbon::parse($borrowing->return_date)->startOfDay()
            : now()->startOfDay();

        if ($referenceDate->lte($dueDate)) {
            return null;
        }

        $lateDays = $dueDate->diffInDays($referenceDate);
        $graceDays = max(0, Setting::getInt('fine_grace_days', 0));
        $chargedDays = max(0, $lateDays - $graceDays);

        if ($chargedDays <= 0) {
            return null;
        }

        $finePerDay = max(0, Setting::getInt('fine_per_day', 1000));
        $amount = $chargedDays * $finePerDay;

        $maxCap = Setting::get('max_fine_per_book');
        if ($maxCap !== null && $maxCap !== '') {
            $amount = min($amount, (int) $maxCap);
        }

        return [
            'type' => 'late',
            'calculation_mode' => 'per_day',
            'description' => 'Denda keterlambatan pengembalian buku',
            'quantity' => $chargedDays,
            'unit_amount' => $finePerDay,
            'amount' => max(0, $amount),
            'metadata' => [
                'late_days' => $lateDays,
                'grace_days' => $graceDays,
                'charged_days' => $chargedDays,
                'due_date' => $dueDate->toDateString(),
                'reference_date' => $referenceDate->toDateString(),
            ],
        ];
    }

    public function buildDamageCharge(?Book $book): array
    {
        $mode = Setting::get('fine_damage_mode', 'fixed');
        $price = (int) ($book?->replacement_price ?? 0);

        if ($mode === 'percentage') {
            $percentage = max(0, min(100, (float) Setting::get('fine_damage_percentage', 50)));
            $amount = (int) round(($price * $percentage) / 100);

            return [
                'type' => 'damage',
                'calculation_mode' => 'percentage',
                'description' => 'Denda kerusakan buku (' . rtrim(rtrim((string) $percentage, '0'), '.') . '%)',
                'quantity' => 1,
                'unit_amount' => $price,
                'percentage' => $percentage,
                'reference_value' => $price,
                'amount' => max(0, $amount),
                'metadata' => [
                    'book_replacement_price' => $price,
                ],
            ];
        }

        $amount = max(0, Setting::getInt('fine_damaged', 50000));

        return [
            'type' => 'damage',
            'calculation_mode' => 'fixed',
            'description' => 'Denda kerusakan buku (nominal tetap)',
            'quantity' => 1,
            'unit_amount' => $amount,
            'amount' => $amount,
            'metadata' => [
                'book_replacement_price' => $price,
            ],
        ];
    }

    public function buildLostCharge(?Book $book): array
    {
        $mode = Setting::get('fine_lost_mode', 'replacement_cost');
        $price = (int) ($book?->replacement_price ?? 0);

        if ($mode === 'custom') {
            $amount = max(0, Setting::getInt('fine_lost', 100000));

            return [
                'type' => 'lost',
                'calculation_mode' => 'custom',
                'description' => 'Denda kehilangan buku (nilai custom)',
                'quantity' => 1,
                'unit_amount' => $amount,
                'amount' => $amount,
                'metadata' => [
                    'book_replacement_price' => $price,
                ],
            ];
        }

        $amount = $price > 0 ? $price : max(0, Setting::getInt('fine_lost', 100000));

        return [
            'type' => 'lost',
            'calculation_mode' => 'replacement_cost',
            'description' => 'Denda kehilangan buku (biaya penggantian)',
            'quantity' => 1,
            'unit_amount' => $amount,
            'reference_value' => $price,
            'amount' => $amount,
            'metadata' => [
                'book_replacement_price' => $price,
            ],
        ];
    }
}
