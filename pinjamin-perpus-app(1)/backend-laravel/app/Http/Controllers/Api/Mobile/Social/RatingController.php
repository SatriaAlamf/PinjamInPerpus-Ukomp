<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Concerns\ResolvesSocialViewer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Social\StoreRatingRequest;
use App\Models\Book;
use App\Services\Social\RatingService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class RatingController extends Controller
{
    use ApiResponse;
    use ResolvesSocialViewer;

    public function __construct(private readonly RatingService $ratings) {}

    public function summary(Request $request, Book $book)
    {
        $viewer = $this->optionalUser($request);

        return $this->successResponse($this->ratings->summary($book, $viewer), 'OK');
    }

    public function upsert(StoreRatingRequest $request, Book $book)
    {
        $summary = $this->ratings->upsert(
            $request->user(),
            $book,
            (float) $request->validated('rating'),
        );

        return $this->successResponse($summary, 'Rating disimpan.');
    }

    public function destroy(Request $request, Book $book)
    {
        return $this->successResponse(
            $this->ratings->remove($request->user(), $book),
            'Rating dihapus.',
        );
    }

    public function mySummary(Request $request, Book $book)
    {
        return $this->successResponse(
            $this->ratings->mySummary($request->user(), $book),
            'OK',
        );
    }
}
