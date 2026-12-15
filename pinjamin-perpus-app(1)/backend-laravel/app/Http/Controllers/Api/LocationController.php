<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocationController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $includeInactive = $request->boolean('include_inactive')
            && (bool) $request->user()?->hasPermission('copies.location.manage');

        $locations = Location::query()
            ->withCount('copies')
            ->when(! $includeInactive, fn ($q) => $q->where('is_active', true))
            ->when($request->filled('q'), fn ($q) => $q->where(function ($sub) use ($request) {
                $term = '%'.$request->query('q').'%';
                $sub->where('code', 'like', $term)->orWhere('name', 'like', $term);
            }))
            ->orderBy('code')
            ->get();

        return $this->successResponse($locations, 'Daftar lokasi');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        $location = Location::create($validated + ['is_active' => $validated['is_active'] ?? true]);

        return $this->successResponse($location, 'Lokasi dibuat', 201);
    }

    public function update(Request $request, Location $location): JsonResponse
    {
        $validated = $request->validate($this->rules($location->id));

        $location->update($validated);

        return $this->successResponse($location->fresh(), 'Lokasi diperbarui');
    }

    /** @return array<string,mixed> */
    private function rules(?int $ignoreId = null): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('locations', 'code')->ignore($ignoreId),
            ],
            'name' => ['required', 'string', 'max:100'],
            'parent_id' => ['nullable', 'integer', 'exists:locations,id'],
            'floor' => ['nullable', 'string', 'max:20'],
            'zone' => ['nullable', 'string', 'max:20'],
            'shelf' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
