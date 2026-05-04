<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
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
