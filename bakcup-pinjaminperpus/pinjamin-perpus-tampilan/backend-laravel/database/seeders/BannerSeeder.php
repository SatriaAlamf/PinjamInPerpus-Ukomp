<?php

namespace Database\Seeders;

use App\Models\Banner;
use Illuminate\Database\Seeder;

class BannerSeeder extends Seeder
{
    public function run(): void
    {
        $banners = [
            [
                'title' => 'Jam Buka Baru Perpustakaan',
                'subtitle' => 'Senin-Jumat: 08:00 - 20:00',
                'image' => 'https://i2-prod.mirror.co.uk/incoming/article13150515.ece/ALTERNATES/s1227b/0_PAY-Clock-over-door-to-Honby-library-Liverpool-central-library-Picton-reading-rooms.jpg',
                'tag' => 'NEWS',
                'tag_color' => 'primary',
                'is_active' => true,
                'order' => 1,
            ],
            [
                'title' => 'Koleksi Novel Terpopuler 2025',
                'subtitle' => 'Temukan buku favoritmu',
                'image' => 'https://images.unsplash.com/photo-1512820790803-83ca734da794?w=600&h=400&fit=crop',
                'tag' => 'FEATURED',
                'tag_color' => 'secondary',
                'is_active' => true,
                'order' => 2,
            ],
            [
                'title' => 'Gratis Denda Bulan Januari',
                'subtitle' => 'Promo khusus member baru',
                'image' => 'https://images.unsplash.com/photo-1481627834876-b7833e8f5570?w=600&h=400&fit=crop',
                'tag' => 'PROMO',
                'tag_color' => 'tertiary',
                'is_active' => true,
                'order' => 3,
            ],
        ];

        foreach ($banners as $banner) {
            Banner::create($banner);
        }
    }
}
