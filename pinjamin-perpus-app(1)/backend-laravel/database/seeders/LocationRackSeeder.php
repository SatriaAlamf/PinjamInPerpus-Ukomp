<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

/**
 * Denah rak perpustakaan.
 *
 * Idempoten: aman dijalankan berulang (updateOrCreate by code).
 * Zona dipetakan ke kategori buku oleh ShelveBookCopies.
 */
class LocationRackSeeder extends Seeder
{
    /**
     * Zona rak: kode zona => [lantai, label, jumlah rak, kategori].
     *
     * @var array<string, array{floor: string, label: string, racks: int, categories: array<int, string>}>
     */
    public const ZONES = [
        'A' => [
            'floor' => '1',
            'label' => 'Fiksi & Sastra',
            'racks' => 6,
            'categories' => ['Fiksi', 'Sastra'],
        ],
        'B' => [
            'floor' => '1',
            'label' => 'Self-Help & Bisnis',
            'racks' => 5,
            'categories' => ['Self-Help', 'Bisnis'],
        ],
        'C' => [
            'floor' => '2',
            'label' => 'Sains & Teknologi',
            'racks' => 4,
            'categories' => ['Sains', 'Teknologi'],
        ],
        'D' => [
            'floor' => '2',
            'label' => 'Sejarah, Biografi & Referensi',
            'racks' => 5,
            'categories' => ['Sejarah', 'Biografi', 'Referensi', 'Pendidikan'],
        ],
        'E' => [
            'floor' => '2',
            'label' => 'Koleksi Khusus & Arsip',
            'racks' => 2,
            'categories' => ['Lainnya'],
        ],
    ];

    public function run(): void
    {
        // Lokasi sementara tetap ada untuk alur registrasi eksemplar baru.
        Location::updateOrCreate(
            ['code' => 'UNASSIGNED'],
            [
                'name' => 'Belum Ditentukan',
                'description' => 'Lokasi sementara untuk eksemplar yang belum ditempatkan.',
                'is_active' => true,
            ]
        );

        foreach (self::ZONES as $zone => $config) {
            for ($i = 1; $i <= $config['racks']; $i++) {
                $rackNo = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
                $code = "{$zone}-{$rackNo}";

                Location::updateOrCreate(
                    ['code' => $code],
                    [
                        'name' => "Rak {$code} · {$config['label']}",
                        'floor' => $config['floor'],
                        'zone' => $zone,
                        'shelf' => $code,
                        'description' => 'Zona '.$config['label'].' — lantai '.$config['floor']
                            .'. Kategori: '.implode(', ', $config['categories']).'.',
                        'is_active' => true,
                        'parent_id' => null,
                    ]
                );
            }
        }
    }
}
