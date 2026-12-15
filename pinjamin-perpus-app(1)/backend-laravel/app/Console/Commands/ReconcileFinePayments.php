<?php

namespace App\Console\Commands;

use App\Services\Fines\FineManagementService;
use Illuminate\Console\Command;

/**
 * Rekonsiliasi pembayaran denda dengan Midtrans.
 *
 * Sebelum command ini ada, status transaksi hanya berubah ketika ada orang
 * membuka halaman Denda (polling terbatas 10–15 transaksi) atau ketika webhook
 * berhasil menjangkau server. Di mesin lokal/pengembangan webhook tidak bisa
 * masuk sama sekali, sehingga pembayaran bisa “menggantung” berjam-jam.
 */
class ReconcileFinePayments extends Command
{
    protected $signature = 'fines:reconcile-payments {--batch=50 : Jumlah transaksi yang diperiksa per jalan}';

    protected $description = 'Kedaluwarsakan transaksi lewat masa berlaku dan sinkronkan status denda dengan Midtrans';

    public function __construct(private readonly FineManagementService $fines)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $batch = max(1, (int) $this->option('batch'));

        $result = $this->fines->reconcileGatewayTransactions($batch);

        $this->info(sprintf(
            'Rekonsiliasi denda: %d kedaluwarsa, %d diperiksa, %d diperbarui%s',
            $result['expired'],
            $result['checked'],
            $result['updated'],
            $result['gateway'] ? '' : ' (gateway dilewati: server key kosong)',
        ));

        return self::SUCCESS;
    }
}
