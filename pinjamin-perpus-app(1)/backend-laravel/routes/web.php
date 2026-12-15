<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/*
|--------------------------------------------------------------------------
| Halaman host Cloudflare Turnstile (untuk WebView Android)
|--------------------------------------------------------------------------
| Cloudflare tidak punya SDK Android native. Widget dijalankan di WebView
| yang memuat halaman ini via HTTPS dari domain backend — bukan file:// dan
| bukan loadDataWithBaseURL, karena keduanya tidak punya origin yang dapat
| divalidasi Cloudflare.
|
| Halaman ini tidak memuat data pengguna apa pun.
*/
Route::get('/captcha', function (\Illuminate\Http\Request $request) {
    $action = (string) $request->query('action', 'register');

    // Batasi aksi yang dikenal agar halaman tidak dapat dipakai untuk
    // mengirim action sembarang ke Cloudflare.
    $allowed = ['register', 'login', 'password_reset', 'otp_resend'];
    if (! in_array($action, $allowed, true)) {
        $action = 'register';
    }

    return response()
        ->view('captcha', ['action' => $action])
        ->header('X-Frame-Options', 'DENY')
        ->header('X-Content-Type-Options', 'nosniff')
        ->header('Referrer-Policy', 'no-referrer');
});

Route::prefix('payment')->group(function () {
    $renderer = function (string $title, string $note) {
        $orderId = request()->query('order_id', '-');
        $status = request()->query('transaction_status', 'unknown');
        $code = request()->query('status_code', '-');

        return response()->view('payment-status', [
            'title' => $title,
            'note' => $note,
            'orderId' => $orderId,
            'status' => $status,
            'code' => $code,
        ]);
    };

    Route::get('/finish', fn () => $renderer('Pembayaran Selesai', 'Transaksi telah diselesaikan. Status final akan disinkronkan otomatis.'));
    Route::get('/pending', fn () => $renderer('Pembayaran Menunggu', 'Transaksi masih pending. Silakan cek kembali beberapa saat lagi.'));
    Route::get('/error', fn () => $renderer('Pembayaran Gagal', 'Transaksi belum berhasil. Silakan coba kembali.'));
});
