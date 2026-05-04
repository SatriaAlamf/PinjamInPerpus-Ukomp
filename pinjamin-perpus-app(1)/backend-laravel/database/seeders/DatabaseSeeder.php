<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        DB::table('review_likes')->truncate();
        DB::table('review_replies')->truncate();
        DB::table('book_favorites')->truncate();
        DB::table('fine_transactions')->truncate();
        DB::table('fine_charges')->truncate();
        DB::table('fine_cases')->truncate();
        DB::table('fine_payments')->truncate();
        DB::table('extension_requests')->truncate();
        DB::table('book_reviews')->truncate();
        DB::table('notifications')->truncate();
        DB::table('borrowings')->truncate();
        DB::table('personal_access_tokens')->truncate();
        DB::table('members')->truncate();
        DB::table('users')->truncate();

        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->call([
            UserSeeder::class,
            CategorySeeder::class,
            MemberSeeder::class,
            BookSeeder::class,
            BorrowingSeeder::class,
            FinePaymentTestingSeeder::class,
            ExtensionRequestSeeder::class,
            BookReviewSeeder::class,
            NotificationSeeder::class,
            BannerSeeder::class,
            SettingSeeder::class,
        ]);
    }
}
