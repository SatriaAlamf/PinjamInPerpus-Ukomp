<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;

/**
 * Unggah bukti foto eksemplar (D-07, N-14/N-15).
 *
 * Berkas disimpan di disk `public` pada `evidence/copies/YYYY/MM`, lalu path-nya
 * dipakai endpoint check-in / pemeliharaan yang sudah ada (tetap string path).
 */
class CopyEvidenceController extends Controller
{
    use ApiResponse;

    public const MAX_KB = 2048;

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'photo' => [
                'required',
                File::image()
                    ->types(['jpg', 'jpeg', 'png', 'webp'])
                    ->max(self::MAX_KB),
            ],
            'label' => ['nullable', 'string', 'max:100'],
        ], [
            'photo.required' => 'Pilih berkas foto terlebih dahulu.',
            'photo.image' => 'Berkas harus berupa gambar JPG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal '.self::MAX_KB.' KB.',
        ]);

        $file = $validated['photo'];
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $folder = 'evidence/copies/'.now()->format('Y/m');
        $name = (string) Str::ulid().'.'.$extension;

        $path = $file->storeAs($folder, $name, 'public');

        return $this->createdResponse([
            'path' => $path,
            'url' => asset('storage/'.$path),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'label' => $validated['label'] ?? null,
        ], 'Foto bukti diunggah');
    }
}
