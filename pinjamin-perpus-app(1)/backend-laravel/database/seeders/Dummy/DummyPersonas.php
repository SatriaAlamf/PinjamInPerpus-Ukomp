<?php

namespace Database\Seeders\Dummy;

/**
 * Katalog persona pembaca + bahan identitas untuk data dummy.
 *
 * Semua data statis dan deterministik agar hasil seeding bisa direproduksi
 * tanpa bergantung pada API eksternal.
 */
class DummyPersonas
{
    public const EMAIL_DOMAIN = 'dummy.example.com';

    public const PASSWORD = 'DummyPass123!';

    /** Nama depan Indonesia (campuran gender). */
    public const FIRST_NAMES = [
        'Aditya', 'Aisyah', 'Alya', 'Andi', 'Anisa', 'Arif', 'Ayu', 'Bagas', 'Bella', 'Bima',
        'Cahya', 'Citra', 'Damar', 'Dewi', 'Dhika', 'Dimas', 'Elsa', 'Fajar', 'Farah', 'Fikri',
        'Gita', 'Hana', 'Haris', 'Ilham', 'Indah', 'Intan', 'Irfan', 'Jaka', 'Jihan', 'Karin',
        'Kezia', 'Laras', 'Lukman', 'Maya', 'Mega', 'Nabila', 'Nadia', 'Naufal', 'Nisa', 'Nurul',
        'Panji', 'Prita', 'Rafi', 'Raka', 'Rani', 'Rara', 'Reza', 'Rina', 'Rizky', 'Salma',
        'Sari', 'Satrio', 'Sekar', 'Shafira', 'Sinta', 'Taufik', 'Tiara', 'Umar', 'Vina', 'Wahyu',
        'Wulan', 'Yoga', 'Yudha', 'Zahra', 'Zidan', 'Adelia', 'Bagus', 'Cindy', 'Doni', 'Erna',
    ];

    /** Nama belakang / marga umum. */
    public const LAST_NAMES = [
        'Pratama', 'Wijaya', 'Saputra', 'Hidayat', 'Nugroho', 'Sitorus', 'Maharani', 'Permata',
        'Anggraini', 'Firmansyah', 'Ramadhan', 'Kusuma', 'Halim', 'Santoso', 'Wibowo', 'Rahmawati',
        'Lestari', 'Hakim', 'Siregar', 'Purwanto', 'Setiawan', 'Handoko', 'Maulana', 'Salsabila',
        'Ardiansyah', 'Puspita', 'Gunawan', 'Rahayu', 'Simanjuntak', 'Fauzi', 'Kurniawan',
        'Mardiani', 'Prabowo', 'Situmorang', 'Yuliana', 'Hermawan', 'Widodo', 'Nasution',
        'Syahputra', 'Ananda', 'Prameswari', 'Sutanto', 'Harahap', 'Prasetyo', 'Wulandari',
        'Saputri', 'Febrianto', 'Megawati', 'Suryadi', 'Dermawan', 'Iskandar', 'Aprilia',
    ];

    /**
     * Persona pembaca.
     *
     * categories : kategori buku yang jadi minat utama (nama kategori database)
     * activity   : 0..3 — seberapa aktif persona ini berinteraksi
     * followers  : kecenderungan jadi akun populer (0..3)
     */
    public const PERSONAS = [
        'novelis' => [
            'label' => 'Pembaca novel populer',
            'categories' => ['Fiksi', 'Sastra'],
            'activity' => 2,
            'followers' => 2,
            'bios' => [
                'Penikmat novel yang percaya bahwa buku terbaik selalu punya akhir yang bikin galau.',
                'Suka cerita fiksi, kopi hangat, dan membaca sampai lupa waktu.',
                'Novelis pemula yang belajar menulis dari buku-buku favoritnya.',
            ],
            'lists' => ['To Be Read 📚', 'Novel yang Bikin Baper', 'Buku Favorit Sepanjang Masa'],
        ],
        'thriller' => [
            'label' => 'Penggemar thriller & misteri',
            'categories' => ['Fiksi', 'Sains'],
            'activity' => 2,
            'followers' => 1,
            'bios' => [
                'Suka teka-teki, plot twist, dan buku yang bikin begadang sampai subuh.',
                'Misteri adalah genre terapi saya. Semakin rumit, semakin seru.',
                'Pembaca thriller garis keras. Spoiler? Tolong jangan.',
            ],
            'lists' => ['Dunia Misteri dan Thriller', 'Bacaan Sebelum Tidur 🌙', 'Plot Twist Terbaik'],
        ],
        'romantis' => [
            'label' => 'Penggemar romance',
            'categories' => ['Fiksi', 'Sastra'],
            'activity' => 2,
            'followers' => 1,
            'bios' => [
                'Selalu jatuh cinta pada karakter fiksi. Romansa adalah pelarian favorit.',
                'Pembaca romance yang gampang baper dan nggak malu mengakuinya.',
                'Cari buku dengan ending manis? Boleh tanya saya.',
            ],
            'lists' => ['Buku yang Bikin Baper', 'Bacaan Sebelum Tidur 🌙', 'Teman di Akhir Pekan'],
        ],
        'selfhelp' => [
            'label' => 'Pembaca self-improvement',
            'categories' => ['Self-Help', 'Bisnis'],
            'activity' => 2,
            'followers' => 1,
            'bios' => [
                'Sedang membangun versi diri yang lebih baik, satu buku setiap minggu.',
                'Percaya bahwa kebiasaan kecil mengubah banyak hal. Buku adalah teman proses.',
                'Self-improvement enthusiast. Catatan margin selalu penuh.',
            ],
            'lists' => ['Self Improvement Journey', 'Buku yang Mengubah Cara Pandang', 'Buku yang Wajib Dibaca Tahun Ini'],
        ],
        'sejarawan' => [
            'label' => 'Penggemar sejarah & biografi',
            'categories' => ['Sejarah', 'Biografi', 'Sains'],
            'activity' => 2,
            'followers' => 1,
            'bios' => [
                'Menikmati sejarah, biografi, dan cerita tentang bagaimana manusia berubah.',
                'Pembaca sejarah yang suka menghubungkan masa lalu dengan hari ini.',
                'Biografi dan sejarah adalah jendela ke cara berpikir orang lain.',
            ],
            'lists' => ['Biografi yang Menginspirasi', 'Rak Sejarah', 'Buku yang Mengubah Cara Pandang'],
        ],
        'teknolog' => [
            'label' => 'Pembaca teknologi & pemrograman',
            'categories' => ['Teknologi', 'Sains'],
            'activity' => 1,
            'followers' => 1,
            'bios' => [
                'Engineer yang membaca buku teknis untuk bersenang-senang. Ya, ada yang begini.',
                'Suka desain produk, sistem yang rapi, dan buku nonfiksi yang jujur.',
                'Ngoding di siang hari, membaca buku teknologi di malam hari.',
            ],
            'lists' => ['Referensi Teknologi', 'Bacaan Untuk Kerja', 'Buku yang Wajib Dibaca Tahun Ini'],
        ],
        'akademisi' => [
            'label' => 'Mahasiswa pembaca akademik',
            'categories' => ['Sains', 'Pendidikan', 'Referensi'],
            'activity' => 1,
            'followers' => 1,
            'bios' => [
                'Mahasiswa yang hidupnya tidak jauh dari jurnal, skripsi, dan buku referensi.',
                'Membaca buku akademik sekaligus novel untuk menyeimbangkan hidup.',
                'Sedang meneliti sesuatu yang belum jelas, tapi bukunya sudah banyak.',
            ],
            'lists' => ['Referensi Kuliah', 'Bacaan Untuk Skripsi', 'Self Improvement Journey'],
        ],
        'santai' => [
            'label' => 'Pembaca santai',
            'categories' => ['Fiksi', 'Self-Help', 'Bisnis'],
            'activity' => 0,
            'followers' => 0,
            'bios' => [
                'Baca buku kalau sedang tidak sibuk. Pelan-pelan saja.',
                'Suka cerita ringan untuk menemani perjalanan pulang.',
                'Nggak banyak komentar, tapi rajin menyimpan buku menarik.',
            ],
            'lists' => ['Teman di Akhir Pekan', 'Wishlist Buku Berikutnya'],
        ],
        'reviewer' => [
            'label' => 'Pembaca aktif yang rajin mengulas',
            'categories' => ['Fiksi', 'Sastra', 'Self-Help'],
            'activity' => 3,
            'followers' => 3,
            'bios' => [
                'Ulasan jujur, kadang terlalu jujur. Semua demi pembaca lain.',
                'Membaca 3 buku seminggu dan selalu ingin membahasnya di sini.',
                'Reviewer amatir dengan pendapat yang terlalu panjang.',
            ],
            'lists' => ['Buku yang Wajib Dibaca Tahun Ini', 'Review Pilihan Bulan Ini', 'Buku Favorit Sepanjang Masa'],
        ],
        'kolektor' => [
            'label' => 'Pembaca yang suka menyimpan buku',
            'categories' => ['Fiksi', 'Sejarah', 'Sastra'],
            'activity' => 1,
            'followers' => 0,
            'bios' => [
                'Lebih suka menyimpan daftar bacaan daripada menulis komentar.',
                'Koleksi pribadi saya lebih rapi daripada jadwal tidur.',
                'Book collector. Beberapa buku dibaca, semuanya disimpan.',
            ],
            'lists' => ['Buku Favorit Sepanjang Masa', 'Bacaan Sebelum Tidur 🌙', 'Koleksi Pribadi'],
        ],
        'kurator' => [
            'label' => 'Pembuat reading list',
            'categories' => ['Self-Help', 'Sains', 'Sastra'],
            'activity' => 2,
            'followers' => 2,
            'bios' => [
                'Membuat daftar bacaan seperti orang menyusun playlist. Serius.',
                'Senang merapikan buku ke dalam daftar tematik.',
                'Kurator kecil-kecilan untuk bacaan teman-teman.',
            ],
            'lists' => ['Buku yang Mengubah Cara Pandang', 'Referensi Kuliah', 'Teman di Akhir Pekan'],
        ],
        'sosialita' => [
            'label' => 'Pengguna aktif mengikuti pembaca lain',
            'categories' => ['Fiksi', 'Self-Help'],
            'activity' => 2,
            'followers' => 2,
            'bios' => [
                'Ikut banyak pembaca supaya bisa menemukan buku baru setiap hari.',
                'Senang mengintip rak bacaan orang lain untuk inspirasi.',
                'Membangun lingkar pembaca kecil dari percakapan buku.',
            ],
            'lists' => ['Wishlist Buku Berikutnya', 'To Be Read 📚'],
        ],
        'diskusionis' => [
            'label' => 'Pengguna aktif berdiskusi',
            'categories' => ['Fiksi', 'Sejarah', 'Sains'],
            'activity' => 3,
            'followers' => 2,
            'bios' => [
                'Setuju untuk tidak setuju, selama masih soal buku.',
                'Paling suka bagian di mana dua pembaca berdebat soal ending.',
                'Diskusi buku lebih seru daripada bukunya sendiri.',
            ],
            'lists' => ['Dunia Misteri dan Thriller', 'Buku yang Wajib Dibaca Tahun Ini'],
        ],
        'pasif' => [
            'label' => 'Pengguna pasif',
            'categories' => ['Fiksi', 'Bisnis'],
            'activity' => 0,
            'followers' => 0,
            'bios' => [
                'Akun ini lebih banyak diam daripada membaca.',
                'Baru mulai lagi membaca setelah lama hiatus.',
                'Mampir kalau ingat saja.',
            ],
            'lists' => ['To Be Read 📚'],
        ],
    ];

    /** Komposisi 100 member dummy berdasarkan persona. */
    public const MEMBER_COMPOSITION = [
        'novelis' => 9,
        'thriller' => 8,
        'romantis' => 8,
        'selfhelp' => 9,
        'sejarawan' => 8,
        'teknolog' => 8,
        'akademisi' => 8,
        'santai' => 9,
        'reviewer' => 8,
        'kolektor' => 7,
        'kurator' => 6,
        'sosialita' => 6,
        'diskusionis' => 6,
        'pasif' => 0,
    ];

    /** Persona deterministik dari alamat email (stabil antar seeder). */
    public static function personaFor(string $email): string
    {
        static $weighted = null;

        if ($weighted === null) {
            $weighted = [];
            foreach (self::MEMBER_COMPOSITION as $persona => $count) {
                for ($i = 0; $i < $count; $i++) {
                    $weighted[] = $persona;
                }
            }
        }

        return $weighted[crc32(strtolower($email)) % count($weighted)];
    }

    /** Domain email penanda data dummy. */
    public static function email(string $username, int $seq): string
    {
        return $username.'.'.$seq.'@'.self::EMAIL_DOMAIN;
    }

    /** @return array<int,string> */
    public static function personasForGuest(int $index): array
    {
        $keys = array_keys(self::PERSONAS);

        return [$keys[$index % count($keys)]];
    }
}
