<?php

namespace App\Console\Commands;

use App\Observers\BookCopyObserver;
use App\Services\Circulation\BlueprintDataMigrator;
use Illuminate\Console\Command;

class MigrateBlueprintCopies extends Command
{
    protected $signature = 'copies:migrate-blueprint
        {--dry-run : Tampilkan laporan tanpa mengubah data}
        {--verify : Hanya jalankan verifikasi pasca-migrasi}';

    protected $description = 'Migrasi data eksemplar ke Blueprint v1.0 (kondisi 3 nilai, status tanpa pending_label)';

    public function handle(BlueprintDataMigrator $migrator): int
    {
        if ($this->option('verify')) {
            $this->printVerify($migrator->verify());

            return self::SUCCESS;
        }

        $report = $migrator->report();

        $this->info('== Laporan pra-migrasi ==');
        $this->line('pending_label total : '.$report['pending_label_total']);
        foreach ($report['groups'] as $group => $count) {
            $this->line("  {$group}: {$count}");
        }
        $this->line('kondisi legacy (excellent/poor): '.$report['condition_legacy']);

        if ($report['groups']['needs_decision'] > 0) {
            $this->warn('PERHATIAN: '.$report['groups']['needs_decision'].' unit butuh keputusan pemilik (dibuat setelah modul label, label belum dicetak):');
            foreach ($report['needs_decision_ids'] as $code) {
                $this->line('  - '.$code);
            }
        }

        if ($this->option('dry-run')) {
            $this->comment('DRY-RUN — tidak ada data yang diubah.');

            return self::SUCCESS;
        }

        if ($report['groups']['needs_decision'] > 0 && ! $this->confirm('Lanjutkan migrasi dengan melewatkan unit yang butuh keputusan?')) {
            $this->line('Dibatalkan.');

            return self::FAILURE;
        }

        BookCopyObserver::suppress();
        $result = $migrator->migrate();
        BookCopyObserver::restore();

        $this->info('== Hasil migrasi ==');
        $this->line('kondisi dinormalisasi : '.$result['condition_changed']);
        $this->line('status dipetakan      : '.$result['status']['migrated']);
        foreach ($result['status']['to_status'] as $to => $count) {
            $this->line("  -> {$to}: {$count}");
        }
        $this->line('jejak qr_printed      : '.$result['status']['qr_printed_trail']);
        $this->line('stok disinkronkan     : '.$result['stock_sync']['changed'].' judul berubah dari '.$result['stock_sync']['checked'].' diperiksa');

        $this->info('== Verifikasi pasca-migrasi ==');
        $this->printVerify($migrator->verify());

        return self::SUCCESS;
    }

    private function printVerify(array $verify): void
    {
        foreach ($verify as $key => $value) {
            $marker = ((int) $value) === 0 ? 'OK  ' : 'CEK ';
            $this->line("{$marker}{$key}: {$value}");
        }
    }
}
