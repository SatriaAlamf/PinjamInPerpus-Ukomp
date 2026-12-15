<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\FineCase;
use App\Models\FineCharge;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class FinePaymentTestingSeeder extends Seeder
{
    public function run(): void
    {
        $testEmail = 'mobile.fine.tester@perpus.com';
        $testPassword = 'FineTest123!';
        $testMemberId = 'M900';

        $staff = User::where('role', 'staff')->first() ?? User::first();
        $books = Book::query()->orderBy('id')->take(3)->get();

        if (!$staff || $books->count() < 3) {
            return;
        }

        $member = Member::updateOrCreate(
            ['member_id' => $testMemberId],
            [
                'member_id' => $testMemberId,
                'name' => 'Mobile Fine Tester',
                'email' => $testEmail,
                'password' => Hash::make($testPassword),
                'phone' => '081300009000',
                'address' => 'Jl. Skenario Denda No. 90',
                'type' => 'Mahasiswa',
                'account_type' => 'member',
                // Keep account active to allow access to /api/mobile/fines for payment testing flow.
                'status' => 'active',
                'is_blocked_by_fine' => false,
                'fines' => 0,
            ]
        );

        // Create/link central User so tester can login without OTP (email_verified_at set skips OTP check).
        // Role 'tester' bypasses EnsureActiveMember middleware for free testing access to all features.
        $testUser = User::updateOrCreate(
            ['email' => $testEmail],
            [
                'name' => 'Mobile Fine Tester',
                'password' => Hash::make($testPassword),
                'phone' => '081300009000',
                'role' => 'tester',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $member->update(['user_id' => $testUser->id]);

        // Reset old test fine transactions/cases to keep each seed run deterministic.
        FineTransaction::where('member_id', $member->id)->delete();
        FineCase::where('member_id', $member->id)->delete();

        // Reset old borrowing fixtures used for this scenario.
        Borrowing::where('member_id', $member->id)
            ->where('notes', 'like', 'TEST-FINE-%')
            ->delete();

        $borrowingOverdue = Borrowing::updateOrCreate(
            [
                'member_id' => $member->id,
                'book_id' => $books[0]->id,
                'notes' => 'TEST-FINE-OVERDUE',
            ],
            [
                'borrow_date' => Carbon::now()->subDays(20),
                'due_date' => Carbon::now()->subDays(10),
                'return_date' => Carbon::now()->subDays(8),
                'status' => 'returned',
                'fine' => 65000,
                'book_condition' => 'damaged',
                'processed_by' => $staff->id,
            ]
        );

        $borrowingLost = Borrowing::updateOrCreate(
            [
                'member_id' => $member->id,
                'book_id' => $books[1]->id,
                'notes' => 'TEST-FINE-LOST',
            ],
            [
                'borrow_date' => Carbon::now()->subDays(14),
                'due_date' => Carbon::now()->subDays(7),
                'return_date' => Carbon::now()->subDays(6),
                'status' => 'returned',
                'fine' => 120000,
                'book_condition' => 'lost',
                'processed_by' => $staff->id,
            ]
        );

        Borrowing::updateOrCreate(
            [
                'member_id' => $member->id,
                'book_id' => $books[2]->id,
                'notes' => 'TEST-FINE-ACTIVE',
            ],
            [
                'borrow_date' => Carbon::now()->subDays(1),
                'due_date' => Carbon::now()->addDays(6),
                'status' => 'active',
                'fine' => 0,
                'book_condition' => null,
                'processed_by' => $staff->id,
            ]
        );

        $fineCase1 = FineCase::updateOrCreate(
            ['code' => 'FINE-TEST-0001'],
            [
                'member_id' => $member->id,
                'borrowing_id' => $borrowingOverdue->id,
                'status' => 'partially_paid',
                'origin' => 'automatic',
                'currency' => 'IDR',
                'issued_at' => Carbon::now()->subDays(8),
                'due_at' => Carbon::now()->addDays(7),
                'created_by_user_id' => $staff->id,
                'notes' => 'Skenario denda terlambat + rusak untuk uji pembayaran mobile',
                'metadata' => ['scenario' => 'mobile_fine_payment_test'],
            ]
        );

        FineCharge::updateOrCreate(
            [
                'fine_case_id' => $fineCase1->id,
                'description' => 'Terlambat 10 hari',
            ],
            [
                'type' => 'late',
                'calculation_mode' => 'per_day',
                'quantity' => 10,
                'unit_amount' => 1000,
                'amount' => 10000,
            ]
        );

        FineCharge::updateOrCreate(
            [
                'fine_case_id' => $fineCase1->id,
                'description' => 'Kerusakan buku (kondisi damaged)',
            ],
            [
                'type' => 'damage',
                'calculation_mode' => 'fixed',
                'quantity' => 1,
                'unit_amount' => 55000,
                'amount' => 55000,
            ]
        );

        FineTransaction::updateOrCreate(
            ['payment_code' => 'MAN-TEST-0001'],
            [
                'fine_case_id' => $fineCase1->id,
                'member_id' => $member->id,
                'method' => 'manual',
                'status' => 'paid',
                'requested_amount' => 15000,
                'paid_amount' => 15000,
                'currency' => 'IDR',
                'manual_method' => 'cash',
                'notes' => 'Pembayaran awal untuk skenario partial payment',
                'processed_by_user_id' => $staff->id,
                'paid_at' => Carbon::now()->subDays(2),
            ]
        );

        $fineCase1->refresh();
        $fineCase1->recalculateAmounts();

        $fineCase2 = FineCase::updateOrCreate(
            ['code' => 'FINE-TEST-0002'],
            [
                'member_id' => $member->id,
                'borrowing_id' => $borrowingLost->id,
                'status' => 'unpaid',
                'origin' => 'automatic',
                'currency' => 'IDR',
                'issued_at' => Carbon::now()->subDays(6),
                'due_at' => Carbon::now()->addDays(5),
                'created_by_user_id' => $staff->id,
                'notes' => 'Skenario denda kehilangan buku untuk uji Midtrans mobile',
                'metadata' => ['scenario' => 'mobile_fine_payment_test'],
            ]
        );

        FineCharge::updateOrCreate(
            [
                'fine_case_id' => $fineCase2->id,
                'description' => 'Penggantian buku hilang',
            ],
            [
                'type' => 'lost',
                'calculation_mode' => 'fixed',
                'quantity' => 1,
                'unit_amount' => 120000,
                'amount' => 120000,
            ]
        );

        $fineCase2->refresh();
        $fineCase2->recalculateAmounts();

        $member->update([
            'fines' => (int) ($fineCase1->fresh()->outstanding_amount + $fineCase2->fresh()->outstanding_amount),
            'is_blocked_by_fine' => false,
            'status' => 'active',
        ]);

        $outstanding = (int) ($fineCase1->fresh()->outstanding_amount + $fineCase2->fresh()->outstanding_amount);

        $this->command?->info('Fine payment gateway test account refreshed:');
        $this->command?->line("  Email    : {$testEmail}");
        $this->command?->line("  Password : {$testPassword}");
        $this->command?->line("  MemberID : {$testMemberId}");
        $this->command?->line("  Outstanding fines : Rp " . number_format($outstanding, 0, ',', '.'));
    }
}
