<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sumber stok
    |--------------------------------------------------------------------------
    |
    | legacy : stok judul dikurangi transaksi aktif (perilaku lama).
    | copies : stok tersedia dihitung dari eksemplar berstatus available.
    |          Aktifkan setelah backfill + verifikasi + stock opname.
    |
    */
    'stock_source' => env('COPIES_STOCK_SOURCE', 'legacy'),

    /*
    |--------------------------------------------------------------------------
    | Wajib eksemplar saat checkout
    |--------------------------------------------------------------------------
    |
    | true : checkout hanya boleh memilih eksemplar (copy_code), bukan judul.
    |        Nyalakan setelah label tercetak dan seluruh unit terverifikasi.
    |
    */
    'enforce_checkout' => (bool) env('COPIES_ENFORCE_CHECKOUT', false),

    /*
    |--------------------------------------------------------------------------
    | Retensi
    |--------------------------------------------------------------------------
    */
    'request_retention_days' => (int) env('COPIES_REQUEST_RETENTION_DAYS', 7),
    'evidence_retention_days' => (int) env('COPIES_EVIDENCE_RETENTION_DAYS', 1095),

];
