<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Setting;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    use ApiResponse;

    /**
     * Get home screen data for mobile app
     */
    public function index(Request $request)
    {
        $member = $request->user();

        // Active banners
        $banners = Banner::active()->ordered()->take(5)->get();

        // Categories (limited)
        $categories = Category::withCount('books')->take(8)->get();

        // Popular books
        $popularBooks = Book::with('category:id,name')
            ->withCount(['borrowings' => function ($q) {
                $q->where('status', 'returned');
            }])
            ->orderBy('borrowings_count', 'desc')
            ->take(6)
            ->get()
            ->map(function ($book) {
                return array_merge($book->toArray(), [
                    'available_stock' => $book->available_stock,
                    'average_rating' => $book->average_rating,
                ]);
            });

        // New arrivals
        $newBooks = Book::with('category:id,name')
            ->orderBy('created_at', 'desc')
            ->take(6)
            ->get()
            ->map(function ($book) {
                return array_merge($book->toArray(), [
                    'available_stock' => $book->available_stock,
                    'average_rating' => $book->average_rating,
                ]);
            });

        // Member statistics (if authenticated)
        $memberStats = null;
        if ($member) {
            $memberStats = [
                'active_borrowings' => $member->borrowings()
                    ->whereIn('status', ['active', 'pending', 'overdue'])
                    ->count(),
                'fines' => $member->fines,
                'unread_notifications' => $member->notifications()
                    ->where('is_read', false)
                    ->count(),
            ];
        }

        return $this->successResponse([
            'banners' => $banners,
            'categories' => $categories,
            'popular_books' => $popularBooks,
            'new_books' => $newBooks,
            'member_stats' => $memberStats,
        ]);
    }

    /**
     * Get library information
     */
    public function libraryInfo()
    {
        $info = [
            'library_name' => Setting::get('library_name', 'PinjamIn Perpus'),
            'library_address' => Setting::get('library_address'),
            'library_phone' => Setting::get('library_phone'),
            'library_email' => Setting::get('library_email'),
            'library_logo' => Setting::get('library_logo'),
            'opening_hours' => Setting::get('opening_hours'),
        ];

        return $this->successResponse($info);
    }

    /**
     * Get borrowing rules
     */
    public function borrowingRules(Request $request)
    {
        $member = $request->user();

        $generalRules = [
            'fine_per_day' => (int) Setting::get('fine_per_day', 1000),
            'max_extensions' => (int) Setting::get('max_extensions', 2),
            'extension_days' => (int) Setting::get('extension_days', 7),
            'damage_fine' => (int) Setting::get('damage_fine', 50000),
        ];

        // Member specific rules
        $memberRules = null;
        if ($member) {
            $memberRules = [
                'max_books_allowed' => $member->getMaxBooksAllowed(),
                'borrow_duration' => $member->getBorrowDuration(),
                'current_borrowings' => $member->borrowings()
                    ->whereIn('status', ['active', 'pending', 'overdue'])
                    ->count(),
                'can_borrow' => $member->fines <= 0 && 
                    $member->borrowings()->whereIn('status', ['active', 'pending', 'overdue'])->count() < $member->getMaxBooksAllowed(),
            ];
        }

        return $this->successResponse([
            'general_rules' => $generalRules,
            'member_rules' => $memberRules,
        ]);
    }
}
