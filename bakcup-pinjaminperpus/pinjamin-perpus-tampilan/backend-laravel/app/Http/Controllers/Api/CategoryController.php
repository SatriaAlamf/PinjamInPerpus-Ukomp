<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    use ApiResponse;

    /**
     * Get all categories
     */
    public function index(Request $request)
    {
        $query = Category::withCount('books');

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'name');
        $sortOrder = $request->get('sort_order', 'asc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination or all
        if ($request->has('per_page')) {
            $categories = $query->paginate($request->per_page);
            return $this->paginatedResponse($categories);
        }

        return $this->successResponse($query->get());
    }

    /**
     * Store a new category
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:categories,name',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:7',
        ]);

        $category = Category::create($request->only(['name', 'description', 'icon', 'color']));

        return $this->createdResponse($category, 'Kategori berhasil ditambahkan');
    }

    /**
     * Show a specific category
     */
    public function show(Category $category)
    {
        $category->loadCount('books');
        $category->load(['books' => function ($query) {
            $query->latest()->take(10);
        }]);

        return $this->successResponse($category);
    }

    /**
     * Update a category
     */
    public function update(Request $request, Category $category)
    {
        $request->validate([
            'name' => 'sometimes|string|max:255|unique:categories,name,' . $category->id,
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:7',
        ]);

        $category->update($request->only(['name', 'description', 'icon', 'color']));

        return $this->successResponse($category, 'Kategori berhasil diperbarui');
    }

    /**
     * Delete a category
     */
    public function destroy(Category $category)
    {
        // Check if category has books
        if ($category->books()->count() > 0) {
            return $this->errorResponse('Tidak dapat menghapus kategori yang memiliki buku', 422);
        }

        $category->delete();

        return $this->successResponse(null, 'Kategori berhasil dihapus');
    }

    /**
     * Get category with all its books
     */
    public function books(Request $request, Category $category)
    {
        $query = $category->books();

        // Search within category
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('author', 'like', "%{$search}%");
            });
        }

        // Pagination
        $perPage = $request->get('per_page', 15);
        $books = $query->paginate($perPage);

        return $this->paginatedResponse($books);
    }
}
