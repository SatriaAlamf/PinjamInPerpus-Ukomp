<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\FineCase;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    use ApiResponse;

    /**
     * Generate borrowing report
     */
    public function borrowings(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status' => 'sometimes|in:all,active,returned,overdue,cancelled',
            'format' => 'sometimes|in:json,csv',
        ]);

        $startDate = Carbon::parse($request->start_date)->startOfDay();
        $endDate = Carbon::parse($request->end_date)->endOfDay();

        $query = Borrowing::with(['member:id,member_id,name,type', 'book:id,title,author,isbn,category_id', 'book.category:id,name'])
            ->whereBetween('borrow_date', [$startDate, $endDate]);

        if ($request->status && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $borrowings = $query->orderBy('borrow_date', 'desc')->get();

        // Summary
        $summary = [
            'total_borrowings' => $borrowings->count(),
            'total_returned' => $borrowings->where('status', 'returned')->count(),
            'total_active' => $borrowings->whereIn('status', ['active', 'pending', 'overdue'])->count(),
            'total_overdue' => $borrowings->where('status', 'overdue')->count(),
            'total_fines' => $borrowings->sum('fine'),
            'date_range' => [
                'start' => $startDate->toDateString(),
                'end' => $endDate->toDateString(),
            ],
        ];

        // By status breakdown
        $byStatus = $borrowings->groupBy('status')->map(function ($items) {
            return $items->count();
        });

        // By member type breakdown
        $byMemberType = $borrowings->groupBy('member.type')->map(function ($items) {
            return $items->count();
        });

        // Export to CSV if requested
        if ($request->input('format') === 'csv') {
            return $this->exportBorrowingsCsv($borrowings, $summary);
        }

        return $this->successResponse([
            'summary' => $summary,
            'by_status' => $byStatus,
            'by_member_type' => $byMemberType,
            'data' => $borrowings,
        ]);
    }

    /**
     * Generate members report
     */
    public function members(Request $request)
    {
        $request->validate([
            'status' => 'sometimes|in:all,active,pending,blocked',
            'type' => 'sometimes|in:all,Siswa,Mahasiswa,Dosen,Umum',
            'format' => 'sometimes|in:json,csv',
        ]);

        $query = Member::withCount(['borrowings as total_borrowings', 'borrowings as active_borrowings' => function ($q) {
            $q->whereIn('status', ['active', 'pending', 'overdue']);
        }]);

        if ($request->status && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->type && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        $members = $query->orderBy('created_at', 'desc')->get();

        // Summary
        $summary = [
            'total_members' => $members->count(),
            'total_active' => $members->where('status', 'active')->count(),
            'total_pending' => $members->where('status', 'pending')->count(),
            'total_blocked' => $members->where('status', 'blocked')->count(),
            'total_fines_outstanding' => $members->sum('fines'),
        ];

        // By type breakdown
        $byType = $members->groupBy('type')->map(function ($items) {
            return $items->count();
        });

        // By status breakdown
        $byStatus = $members->groupBy('status')->map(function ($items) {
            return $items->count();
        });

        // Export to CSV if requested
        if ($request->input('format') === 'csv') {
            return $this->exportMembersCsv($members, $summary);
        }

        return $this->successResponse([
            'summary' => $summary,
            'by_type' => $byType,
            'by_status' => $byStatus,
            'data' => $members,
        ]);
    }

    /**
     * Generate books/inventory report
     */
    public function books(Request $request)
    {
        $request->validate([
            'category_id' => 'sometimes|exists:categories,id',
            'availability' => 'sometimes|in:all,available,unavailable',
            'format' => 'sometimes|in:json,csv',
        ]);

        $query = Book::with('category:id,name')
            ->withCount(['borrowings as times_borrowed' => function ($q) {
                $q->where('status', 'returned');
            }]);

        if ($request->category_id) {
            $query->where('category_id', $request->category_id);
        }

        $books = $query->orderBy('title', 'asc')->get();

        // Add availability info
        $books = $books->map(function ($book) {
            return $book;
        });

        // Filter by availability
        if ($request->availability === 'available') {
            $books = $books->filter(function ($book) {
                return $book->available_stock > 0;
            })->values();
        } elseif ($request->availability === 'unavailable') {
            $books = $books->filter(function ($book) {
                return $book->available_stock <= 0;
            })->values();
        }

        // Summary
        $summary = [
            'total_titles' => $books->count(),
            'total_stock' => $books->sum('stock'),
            'total_available' => $books->sum('available_stock'),
            'total_borrowed' => $books->sum('stock') - $books->sum('available_stock'),
            'total_times_borrowed' => $books->sum('times_borrowed'),
        ];

        // By category breakdown
        $byCategory = $books->groupBy('category.name')->map(function ($items) {
            return [
                'count' => $items->count(),
                'total_stock' => $items->sum('stock'),
            ];
        });

        // Export to CSV if requested
        if ($request->input('format') === 'csv') {
            return $this->exportBooksCsv($books, $summary);
        }

        return $this->successResponse([
            'summary' => $summary,
            'by_category' => $byCategory,
            'data' => $books,
        ]);
    }

    /**
     * Generate fines report
     */
    public function fines(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'format' => 'sometimes|in:json,csv',
        ]);

        $startDate = Carbon::parse($request->start_date)->startOfDay();
        $endDate = Carbon::parse($request->end_date)->endOfDay();

        $finesData = FineCase::with(['member:id,member_id,name', 'borrowing.book:id,title', 'charges'])
            ->whereBetween('issued_at', [$startDate, $endDate])
            ->orderBy('issued_at', 'desc')
            ->get();

        $paidTransactions = FineTransaction::where('status', 'paid')
            ->whereBetween('paid_at', [$startDate, $endDate])
            ->get();

        // Summary
        $summary = [
            'total_fines_collected' => (int) $paidTransactions->sum('paid_amount'),
            'total_transactions' => $paidTransactions->count(),
            'average_fine' => $finesData->count() > 0 ? round($finesData->avg('subtotal_amount'), 2) : 0,
            'outstanding_fines' => Member::sum('fines'),
            'date_range' => [
                'start' => $startDate->toDateString(),
                'end' => $endDate->toDateString(),
            ],
        ];

        // Daily breakdown
        $dailyFines = $paidTransactions->groupBy(function ($item) {
            return optional($item->paid_at)->format('Y-m-d');
        })->map(function ($items) {
            return [
                'count' => $items->count(),
                'total' => $items->sum('paid_amount'),
            ];
        });

        // Export to CSV if requested
        if ($request->input('format') === 'csv') {
            return $this->exportFinesCsv($finesData, $summary);
        }

        return $this->successResponse([
            'summary' => $summary,
            'daily_breakdown' => $dailyFines,
            'data' => $finesData,
        ]);
    }

    /**
     * Generate overdue report
     */
    public function overdue(Request $request)
    {
        $borrowings = Borrowing::with(['member:id,member_id,name,phone,email', 'book:id,title,author'])
            ->where(function ($q) {
                $q->where('status', 'overdue')
                  ->orWhere(function ($sq) {
                      $sq->where('status', 'active')
                         ->where('due_date', '<', now());
                  });
            })
            ->orderBy('due_date', 'asc')
            ->get();

        // Calculate fines
        $borrowings = $borrowings->map(function (Borrowing $borrowing) {
            return array_merge($borrowing->toArray(), [
                'days_overdue' => abs($borrowing->days_remaining),
                'calculated_fine' => $borrowing->calculateFine(),
            ]);
        });

        // Summary
        $summary = [
            'total_overdue' => $borrowings->count(),
            'total_potential_fines' => $borrowings->sum('calculated_fine'),
            'members_affected' => $borrowings->pluck('member_id')->unique()->count(),
        ];

        // By days overdue breakdown
        $byDaysOverdue = [
            '1-7 days' => $borrowings->filter(function ($b) { return $b['days_overdue'] >= 1 && $b['days_overdue'] <= 7; })->count(),
            '8-14 days' => $borrowings->filter(function ($b) { return $b['days_overdue'] >= 8 && $b['days_overdue'] <= 14; })->count(),
            '15-30 days' => $borrowings->filter(function ($b) { return $b['days_overdue'] >= 15 && $b['days_overdue'] <= 30; })->count(),
            '30+ days' => $borrowings->filter(function ($b) { return $b['days_overdue'] > 30; })->count(),
        ];

        return $this->successResponse([
            'summary' => $summary,
            'by_days_overdue' => $byDaysOverdue,
            'data' => $borrowings,
        ]);
    }

    /**
     * Export borrowings to CSV
     */
    protected function exportBorrowingsCsv($borrowings, $summary)
    {
        $filename = 'laporan_peminjaman_' . now()->format('Y-m-d_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($borrowings) {
            $file = fopen('php://output', 'w');
            
            // Header
            fputcsv($file, ['ID', 'Member ID', 'Nama Anggota', 'Judul Buku', 'ISBN', 'Tanggal Pinjam', 'Tanggal Jatuh Tempo', 'Tanggal Kembali', 'Status', 'Denda']);
            
            // Data
            foreach ($borrowings as $b) {
                fputcsv($file, [
                    $b->id,
                    $b->member->member_id ?? '',
                    $b->member->name ?? '',
                    $b->book->title ?? '',
                    $b->book->isbn ?? '',
                    $b->borrow_date->format('Y-m-d'),
                    $b->due_date->format('Y-m-d'),
                    $b->return_date ? $b->return_date->format('Y-m-d') : '-',
                    $b->status,
                    $b->fine,
                ]);
            }
            
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export members to CSV
     */
    protected function exportMembersCsv($members, $summary)
    {
        $filename = 'laporan_anggota_' . now()->format('Y-m-d_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($members) {
            $file = fopen('php://output', 'w');
            
            // Header
            fputcsv($file, ['ID', 'Member ID', 'Nama', 'Email', 'Phone', 'Tipe', 'Status', 'Total Pinjaman', 'Pinjaman Aktif', 'Denda']);
            
            // Data
            foreach ($members as $m) {
                fputcsv($file, [
                    $m->id,
                    $m->member_id,
                    $m->name,
                    $m->email,
                    $m->phone,
                    $m->type,
                    $m->status,
                    $m->total_borrowings,
                    $m->active_borrowings,
                    $m->fines,
                ]);
            }
            
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export books to CSV
     */
    protected function exportBooksCsv($books, $summary)
    {
        $filename = 'laporan_buku_' . now()->format('Y-m-d_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($books) {
            $file = fopen('php://output', 'w');
            
            // Header
            fputcsv($file, ['ID', 'ISBN', 'Judul', 'Penulis', 'Penerbit', 'Tahun', 'Kategori', 'Stok', 'Tersedia', 'Kali Dipinjam', 'Rating']);
            
            // Data
            foreach ($books as $b) {
                fputcsv($file, [
                    $b->id,
                    $b->isbn,
                    $b->title,
                    $b->author,
                    $b->publisher,
                    $b->year,
                    $b->category->name ?? '',
                    $b->stock,
                    $b->available_stock,
                    $b->times_borrowed,
                    $b->average_rating,
                ]);
            }
            
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export fines to CSV
     */
    protected function exportFinesCsv($finesData, $summary)
    {
        $filename = 'laporan_denda_' . now()->format('Y-m-d_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($finesData) {
            $file = fopen('php://output', 'w');
            
            // Header
            fputcsv($file, ['ID Denda', 'Kode Denda', 'Member ID', 'Nama Anggota', 'Judul Buku', 'Tanggal Terbit', 'Total Denda (Rp)', 'Outstanding (Rp)', 'Status']);
            
            // Data
            foreach ($finesData as $f) {
                fputcsv($file, [
                    $f->id,
                    $f->code,
                    $f->member->member_id ?? '',
                    $f->member->name ?? '',
                    $f->borrowing?->book?->title ?? '-',
                    optional($f->issued_at)->format('Y-m-d') ?? '-',
                    $f->subtotal_amount,
                    $f->outstanding_amount,
                    $f->status,
                ]);
            }
            
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
