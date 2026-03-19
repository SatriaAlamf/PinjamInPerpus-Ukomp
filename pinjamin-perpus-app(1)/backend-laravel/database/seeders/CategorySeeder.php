<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Fiksi', 'description' => 'Novel, cerpen, dan karya fiksi lainnya', 'icon' => 'BookOpen', 'color' => '#3b82f6'],
            ['name' => 'Self-Help', 'description' => 'Buku pengembangan diri dan motivasi', 'icon' => 'Heart', 'color' => '#ec4899'],
            ['name' => 'Sains', 'description' => 'Buku ilmu pengetahuan alam dan eksak', 'icon' => 'Atom', 'color' => '#f59e0b'],
            ['name' => 'Sejarah', 'description' => 'Buku sejarah dunia dan Indonesia', 'icon' => 'Clock', 'color' => '#ef4444'],
            ['name' => 'Biografi', 'description' => 'Biografi dan memoar tokoh terkenal', 'icon' => 'User', 'color' => '#8b5cf6'],
            ['name' => 'Teknologi', 'description' => 'Buku komputer, IT, dan teknologi', 'icon' => 'Cpu', 'color' => '#06b6d4'],
            ['name' => 'Bisnis', 'description' => 'Buku bisnis, keuangan, dan ekonomi', 'icon' => 'TrendingUp', 'color' => '#10b981'],
            ['name' => 'Referensi', 'description' => 'Kamus, ensiklopedia, dan buku referensi', 'icon' => 'BookMarked', 'color' => '#64748b'],
            ['name' => 'Sastra', 'description' => 'Puisi, drama, dan karya sastra klasik', 'icon' => 'Feather', 'color' => '#a855f7'],
            ['name' => 'Pendidikan', 'description' => 'Buku pelajaran dan akademik', 'icon' => 'GraduationCap', 'color' => '#84cc16'],
        ];

        foreach ($categories as $category) {
            Category::create($category);
        }
    }
}