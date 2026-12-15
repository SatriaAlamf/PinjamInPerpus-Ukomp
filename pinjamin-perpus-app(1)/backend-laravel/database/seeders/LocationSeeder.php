<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * Lokasi minimum agar registrasi eksemplar dapat berjalan.
     * Idempoten: aman dijalankan berulang.
     */
    public function run(): void
    {
        Location::updateOrCreate(
            ['code' => 'UNASSIGNED'],
            [
                'name' => 'Belum Ditentukan',
                'description' => 'Lokasi sementara untuk eksemplar yang belum ditempatkan.',
                'is_active' => true,
            ]
        );
    }
}
