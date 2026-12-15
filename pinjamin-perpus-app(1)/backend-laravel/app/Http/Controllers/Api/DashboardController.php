<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\ExtensionRequest;
use App\Models\FineCase;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    use ApiResponse;

    /**
     * Get dashboard statistics for staff
     */
    public function index(Request $request)
    {
        // Date range for statistics
        $startDate = $request->has('start_date')
            ? Carbon::parse($request->start_date)
            : Carbon::now()->startOfMonth();
        $endDate = $request->has('end_date')
            ? Carbon::parse($request->end_date)
            : Carbon::now();

        // Basic counts
        $stats = [
            'total_books' => Book::count(),
            'total_members' => Member::active()->count(),
            'total_borrowings' => Borrowing::count(),
            'active_borrowings' => Borrowing::whereIn('status', ['active', 'pending', 'overdue'])->count(),
        ];

        // Period specific stats
        $periodStats = [
            'new_borrowings' => Borrowing::whereBetween('created_at', [$startDate, $endDate])->count(),
            'returned_books' => Borrowing::where('status', 'returned')
                ->whereBetween('return_date', [$startDate, $endDate])
                ->count(),
            'new_members' => Member::whereBetween('created_at', [$startDate, $endDate])->count(),
            'total_fines_collected' => Borrowing::where('status', 'returned')
                ->whereBetween('return_date', [$startDate, $endDate])
                ->sum('fine'),
        ];

        // Status breakdown
        $borrowingsByStatus = Borrowing::select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status');

        // Pending items
        $pendingItems = [
            'pending_registrations' => Member::pending()->count(),
            'pending_borrowings' => Borrowing::where('status', 'pending')->count(),
            'pending_extensions' => ExtensionRequest::pending()->count(),
            'overdue_books' => Borrowing::where('status', 'overdue')
                ->orWhere(function ($q) {
                    $q->where('status', 'active')
                        ->where('due_date', '<', now());
                })
                ->count(),
        ];

        // Today's activity
        $todayActivity = [
            'borrowed_today' => Borrowing::whereDate('borrow_date', today())->count(),
            'returned_today' => Borrowing::whereDate('return_date', today())->count(),
            'registrations_today' => Member::whereDate('created_at', today())->count(),
        ];

        return $this->successResponse([
            'statistics' => $stats,
            'period_statistics' => $periodStats,
            'borrowings_by_status' => $borrowingsByStatus,
            'pending_items' => $pendingItems,
            'today_activity' => $todayActivity,
            'date_range' => [
                'start' => $startDate->toDateString(),
                'end' => $endDate->toDateString(),
            ],
        ]);
    }

    /**
     * Get chart data for borrowings
     */
    public function borrowingChart(Request $request)
    {
        $days = $request->get('days', 30);
        $startDate = Carbon::now()->subDays($days)->startOfDay();

        $borrowed = Borrowing::select(
            DB::raw('DATE(borrow_date) as date'),
            DB::raw('count(*) as count')
        )
            ->where('borrow_date', '>=', $startDate)
            ->groupBy(DB::raw('DATE(borrow_date)'))
            ->pluck('count', 'date');

        $returned = Borrowing::select(
            DB::raw('DATE(return_date) as date'),
            DB::raw('count(*) as count')
        )
            ->whereNotNull('return_date')
            ->where('return_date', '>=', $startDate)
            ->groupBy(DB::raw('DATE(return_date)'))
            ->pluck('count', 'date');

        // Fill in missing dates
        $chartData = [];
        $currentDate = $startDate->copy();
        while ($currentDate <= Carbon::now()) {
            $dateStr = $currentDate->toDateString();
            $chartData[] = [
                'date' => $dateStr,
                'borrowed' => $borrowed[$dateStr] ?? 0,
                'returned' => $returned[$dateStr] ?? 0,
            ];
            $currentDate->addDay();
        }

        return $this->successResponse($chartData);
    }

    /**
     * Get popular books
     */
    public function popularBooks(Request $request)
    {
        $limit = $request->get('limit', 10);

        $books = Book::select('books.*')
            ->withCount(['borrowings' => function ($q) {
                $q->where('status', 'returned');
            }])
            ->orderBy('borrowings_count', 'desc')
            ->take($limit)
            ->get();

        return $this->successResponse($books);
    }

    /**
     * Get active members (most borrowings)
     */
    public function activeMembers(Request $request)
    {
        $limit = $request->get('limit', 10);

        $members = Member::select('members.*')
            ->active()
            ->withCount('borrowings')
            ->orderBy('borrowings_count', 'desc')
            ->take($limit)
            ->get();

        return $this->successResponse($members);
    }

    /**
     * Get books by category distribution
     */
    public function categoryDistribution()
    {
        $categories = \App\Models\Category::withCount('books')
            ->orderBy('books_count', 'desc')
            ->get(['id', 'name', 'color', 'icon']);

        return $this->successResponse($categories);
    }

    /**
     * Get member type distribution
     */
    public function memberTypeDistribution()
    {
        $distribution = Member::active()
            ->select('type', DB::raw('count(*) as count'))
            ->groupBy('type')
            ->pluck('count', 'type');

        return $this->successResponse($distribution);
    }

    /**
     * Get upcoming due dates (books due soon)
     */
    public function upcomingDue(Request $request)
    {
        $days = $request->get('days', 7);

        $borrowings = Borrowing::with(['member:id,member_id,name,phone', 'book:id,title,author'])
            ->whereIn('status', ['active'])
            ->whereBetween('due_date', [now(), now()->addDays($days)])
            ->orderBy('due_date', 'asc')
            ->get();

        return $this->successResponse($borrowings);
    }

    /**
     * Get fines summary
     */
    public function finesSummary(Request $request)
    {
        $totalUnpaidFines = (int) FineCase::whereNotIn('status', ['paid', 'cancelled'])
            ->sum('outstanding_amount');

        $finesCollectedThisMonth = (int) FineTransaction::where('status', 'paid')
            ->whereMonth('paid_at', now()->month)
            ->whereYear('paid_at', now()->year)
            ->sum('paid_amount');

        $membersWithFines = Member::where('fines', '>', 0)
            ->select('id', 'member_id', 'name', 'fines')
            ->orderBy('fines', 'desc')
            ->take(10)
            ->get();

        return $this->successResponse([
            'total_unpaid_fines' => $totalUnpaidFines,
            'fines_collected_this_month' => $finesCollectedThisMonth,
            'members_with_fines' => $membersWithFines,
        ]);
    }
}
