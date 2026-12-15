<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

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
        $sortBy = $request->get('sort_by', 'sort_order');
        $sortOrder = $request->get('sort_order', 'asc');
        if ($sortBy === 'sort_order') {
            $query->orderBy('sort_order', 'asc')->orderBy('name', 'asc');
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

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
        $validated = $this->validatePayload($request);

        if ($request->hasFile('cover')) {
            $validated['cover_path'] = $request->file('cover')->store('categories', 'public');
        }

        $category = Category::create($validated);

        return $this->createdResponse($category, 'Kategori berhasil ditambahkan');
    }

    /**
     * Aturan bersama untuk tambah/ubah kategori, termasuk tampilan mosaic
     * di Beranda mobile (icon, warna, gambar, urutan).
     *
     * @return array<string,mixed>
     */
    private function validatePayload(Request $request, ?Category $category = null): array
    {
        $unique = $category
            ? 'unique:categories,name,'.$category->id
            : 'unique:categories,name';

        return $request->validate([
            'name' => ($category ? 'sometimes|' : 'required|').'string|max:255|'.$unique,
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:7',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'cover' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'remove_cover' => 'nullable|boolean',
        ]);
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
        $validated = $this->validatePayload($request, $category);

        if ($request->hasFile('cover')) {
            $this->deleteCoverFile($category);
            $validated['cover_path'] = $request->file('cover')->store('categories', 'public');
        } elseif ($request->boolean('remove_cover')) {
            $this->deleteCoverFile($category);
            $validated['cover_path'] = null;
        }

        unset($validated['cover'], $validated['remove_cover']);
        $category->update($validated);

        return $this->successResponse($category->fresh(), 'Kategori berhasil diperbarui');
    }

    private function deleteCoverFile(Category $category): void
    {
        if ($category->cover_path && ! str_starts_with($category->cover_path, 'http')) {
            Storage::disk('public')->delete($category->cover_path);
        }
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
