<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class BannerController extends Controller
{
    use ApiResponse;

    /**
     * Get all banners
     */
    public function index(Request $request)
    {
        $query = Banner::query();

        // Filter by active status
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // Sorting
        $query->ordered();

        // Pagination or all
        if ($request->has('per_page')) {
            $banners = $query->paginate($request->per_page);

            return $this->paginatedResponse($banners);
        }

        return $this->successResponse($query->get());
    }

    /**
     * Get active banners (public)
     */
    public function active()
    {
        $banners = Banner::active()->ordered()->get();

        return $this->successResponse($banners);
    }

    /**
     * Store a new banner
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:500',
            'image' => 'required|string',
            'tag' => 'nullable|string|max:50',
            'link' => 'nullable|string|max:500',
            'is_active' => 'sometimes|boolean',
            'order' => 'sometimes|integer|min:0',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $banner = Banner::create($request->all());

        return $this->createdResponse($banner, 'Banner berhasil ditambahkan');
    }

    /**
     * Show a specific banner
     */
    public function show(Banner $banner)
    {
        return $this->successResponse($banner);
    }

    /**
     * Update a banner
     */
    public function update(Request $request, Banner $banner)
    {
        $request->validate([
            'title' => 'sometimes|string|max:255',
            'subtitle' => 'nullable|string|max:500',
            'image' => 'sometimes|string',
            'tag' => 'nullable|string|max:50',
            'link' => 'nullable|string|max:500',
            'is_active' => 'sometimes|boolean',
            'order' => 'sometimes|integer|min:0',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $banner->update($request->all());

        return $this->successResponse($banner, 'Banner berhasil diperbarui');
    }

    /**
     * Delete a banner
     */
    public function destroy(Banner $banner)
    {
        $banner->delete();

        return $this->successResponse(null, 'Banner berhasil dihapus');
    }

    /**
     * Toggle banner active status
     */
    public function toggleActive(Banner $banner)
    {
        $banner->update([
            'is_active' => ! $banner->is_active,
        ]);

        return $this->successResponse($banner, 'Status banner berhasil diperbarui');
    }

    /**
     * Reorder banners
     */
    public function reorder(Request $request)
    {
        $request->validate([
            'orders' => 'required|array',
            'orders.*.id' => 'required|exists:banners,id',
            'orders.*.order' => 'required|integer|min:0',
        ]);

        foreach ($request->orders as $item) {
            Banner::where('id', $item['id'])->update(['order' => $item['order']]);
        }

        $banners = Banner::ordered()->get();

        return $this->successResponse($banners, 'Urutan banner berhasil diperbarui');
    }
}
