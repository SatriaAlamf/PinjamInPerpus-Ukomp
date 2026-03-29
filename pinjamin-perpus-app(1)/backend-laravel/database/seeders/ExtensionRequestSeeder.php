<?php

namespace Database\Seeders;

use App\Models\ExtensionRequest;
use App\Models\Borrowing;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class ExtensionRequestSeeder extends Seeder
{
    public function run(): void
    {
        $activeBorrowings = Borrowing::whereIn('status', ['active', 'overdue'])->get();

        if ($activeBorrowings->isEmpty()) {
            return;
        }

        ExtensionRequest::create([
            'borrowing_id' => $activeBorrowings[0]->id,
            'member_id' => $activeBorrowings[0]->member_id,
            'request_date' => Carbon::now(),
            'current_due_date' => $activeBorrowings[0]->due_date,
            'requested_due_date' => Carbon::parse($activeBorrowings[0]->due_date)->addDays(7),
            'requested_days' => 7,
            'reason' => 'Contoh pengajuan perpanjangan.',
            'status' => 'pending',
        ]);
    }
}
