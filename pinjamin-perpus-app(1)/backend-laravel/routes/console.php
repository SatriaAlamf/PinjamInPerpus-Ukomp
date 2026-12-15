<?php

use App\Console\Commands\CancelStaleBorrowingRequests;
use App\Console\Commands\PurgeCopyEvidence;
use App\Console\Commands\ReconcileFinePayments;
use App\Console\Commands\SendBorrowingReminderNotifications;
use App\Console\Commands\SendFinePaymentReminders;
use App\Console\Commands\VerifyBookCopies;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(SendBorrowingReminderNotifications::class)
    ->dailyAt('07:00')
    ->withoutOverlapping()
    ->onOneServer();

// Pengingat pelunasan denda: tanpa ini tunggakan tidak pernah diingatkan dan
// anggota hanya tahu saat peminjaman berikutnya ditolak.
Schedule::command(SendFinePaymentReminders::class)
    ->dailyAt('07:15')
    ->withoutOverlapping()
    ->onOneServer();

// Rekonsiliasi pembayaran denda tiap 5 menit: menutup celah saat webhook
// Midtrans tidak bisa menjangkau server (mis. pengembangan lokal).
Schedule::command(ReconcileFinePayments::class)
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command(CancelStaleBorrowingRequests::class)
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command(PurgeCopyEvidence::class)
    ->monthlyOn(1, '03:00')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command(VerifyBookCopies::class)
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->onOneServer();
