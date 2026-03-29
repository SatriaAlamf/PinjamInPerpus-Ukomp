<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaStorageController extends Controller
{
    use ApiResponse;

    private const ROOT_FOLDER = 'library-media';

    public function folders()
    {
        $disk = Storage::disk('public');
        $root = self::ROOT_FOLDER;

        if (!$disk->exists($root)) {
            $disk->makeDirectory($root);
        }

        $folders = collect($disk->allDirectories($root))
            ->prepend($root)
            ->map(function ($folder) use ($disk) {
                $files = $disk->files($folder);
                $size = collect($files)->sum(fn ($file) => $disk->size($file));

                return [
                    'path' => $folder,
                    'name' => Str::afterLast($folder, '/'),
                    'depth' => substr_count($folder, '/'),
                    'file_count' => count($files),
                    'total_size' => $size,
                ];
            })
            ->values();

        return $this->successResponse($folders);
    }

    public function index(Request $request)
    {
        $request->validate([
            'folder' => 'nullable|string|max:255',
            'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|min:1|max:200',
        ]);

        $disk = Storage::disk('public');
        $folder = $this->normalizeFolder($request->get('folder', self::ROOT_FOLDER));
        $search = strtolower(trim((string) $request->get('search', '')));
        $perPage = (int) $request->get('per_page', 40);

        if (!$disk->exists($folder)) {
            return $this->notFoundResponse('Folder media tidak ditemukan');
        }

        $allFiles = collect($disk->files($folder))->map(function ($path) use ($disk) {
            $absolutePath = storage_path('app/public/' . $path);
            return [
                'path' => $path,
                'name' => basename($path),
                'folder' => dirname($path),
                'url' => asset('storage/' . $path),
                'size' => $disk->size($path),
                'last_modified' => date('c', $disk->lastModified($path)),
                'mime_type' => file_exists($absolutePath) ? mime_content_type($absolutePath) : null,
            ];
        });

        if ($search !== '') {
            $allFiles = $allFiles->filter(fn ($item) => str_contains(strtolower($item['name']), $search));
        }

        $page = max((int) $request->get('page', 1), 1);
        $total = $allFiles->count();
        $items = $allFiles->sortByDesc('last_modified')->values();
        $offset = ($page - 1) * $perPage;

        return response()->json([
            'success' => true,
            'message' => 'Success',
            'data' => $items->slice($offset, $perPage)->values(),
            'pagination' => [
                'current_page' => $page,
                'last_page' => (int) ceil(max($total, 1) / $perPage),
                'per_page' => $perPage,
                'total' => $total,
                'from' => $total > 0 ? $offset + 1 : null,
                'to' => min($offset + $perPage, $total) ?: null,
            ],
        ]);
    }

    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'folder' => 'nullable|string|max:255',
        ]);

        $disk = Storage::disk('public');
        $folder = $this->normalizeFolder($request->get('folder', self::ROOT_FOLDER . '/books/covers'));

        if (!$disk->exists($folder)) {
            $disk->makeDirectory($folder);
        }

        $file = $request->file('file');
        $filename = Str::uuid() . '-' . Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $extension = $file->getClientOriginalExtension();
        $path = $file->storeAs($folder, $filename . '.' . $extension, 'public');

        return $this->createdResponse([
            'path' => $path,
            'folder' => dirname($path),
            'name' => basename($path),
            'url' => asset('storage/' . $path),
            'size' => $disk->size($path),
            'mime_type' => mime_content_type(storage_path('app/public/' . $path)),
        ], 'Media berhasil diunggah');
    }

    public function createFolder(Request $request)
    {
        $request->validate([
            'folder' => 'required|string|max:255',
        ]);

        $disk = Storage::disk('public');
        $folder = $this->normalizeFolder($request->folder);

        if ($disk->exists($folder)) {
            return $this->errorResponse('Folder sudah ada', 422);
        }

        $disk->makeDirectory($folder);

        return $this->createdResponse([
            'path' => $folder,
        ], 'Folder berhasil dibuat');
    }

    public function move(Request $request)
    {
        $request->validate([
            'path' => 'required|string|max:255',
            'target_folder' => 'required|string|max:255',
        ]);

        $disk = Storage::disk('public');
        $path = $this->normalizeFilePath($request->path);
        if ($path === null) {
            return $this->errorResponse('Path file tidak valid', 422);
        }
        $targetFolder = $this->normalizeFolder($request->target_folder);

        if (!$disk->exists($path)) {
            return $this->notFoundResponse('File tidak ditemukan');
        }

        if (!$disk->exists($targetFolder)) {
            $disk->makeDirectory($targetFolder);
        }

        $targetPath = $targetFolder . '/' . basename($path);
        $disk->move($path, $targetPath);

        return $this->successResponse([
            'path' => $targetPath,
            'url' => asset('storage/' . $targetPath),
        ], 'File berhasil dipindahkan');
    }

    public function destroy(Request $request)
    {
        $request->validate([
            'path' => 'required|string|max:255',
        ]);

        $disk = Storage::disk('public');
        $path = $this->normalizeFilePath($request->path);
        if ($path === null) {
            return $this->errorResponse('Path file tidak valid', 422);
        }

        if (!$disk->exists($path)) {
            return $this->notFoundResponse('File tidak ditemukan');
        }

        $disk->delete($path);

        return $this->successResponse(null, 'File berhasil dihapus');
    }

    public function renameFile(Request $request)
    {
        $request->validate([
            'path' => 'required|string|max:255',
            'new_name' => 'required|string|max:120',
        ]);

        $disk = Storage::disk('public');
        $path = $this->normalizeFilePath($request->path);
        if ($path === null) {
            return $this->errorResponse('Path file tidak valid', 422);
        }

        if (!$disk->exists($path)) {
            return $this->notFoundResponse('File tidak ditemukan');
        }

        $newName = trim((string) $request->new_name);
        if ($newName === '' || str_contains($newName, '/') || str_contains($newName, '\\')) {
            return $this->errorResponse('Nama file tidak valid', 422);
        }

        $dir = dirname($path);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $base = pathinfo($newName, PATHINFO_FILENAME);
        $targetPath = $dir . '/' . Str::slug($base);

        if ($targetPath === $dir . '/') {
            return $this->errorResponse('Nama file tidak valid', 422);
        }

        if ($extension !== '') {
            $targetPath .= '.' . $extension;
        }

        if ($targetPath !== $path && $disk->exists($targetPath)) {
            return $this->errorResponse('Nama file sudah digunakan', 422);
        }

        if ($targetPath !== $path) {
            $disk->move($path, $targetPath);
        }

        return $this->successResponse([
            'path' => $targetPath,
            'url' => asset('storage/' . $targetPath),
            'name' => basename($targetPath),
        ], 'Nama file berhasil diubah');
    }

    public function renameFolder(Request $request)
    {
        $request->validate([
            'folder' => 'required|string|max:255',
            'new_name' => 'required|string|max:120',
        ]);

        $disk = Storage::disk('public');
        $folder = $this->normalizeFolder($request->folder);
        $newName = Str::slug(trim((string) $request->new_name));

        if ($folder === self::ROOT_FOLDER) {
            return $this->errorResponse('Folder root tidak dapat diubah', 422);
        }

        if ($newName === '') {
            return $this->errorResponse('Nama folder tidak valid', 422);
        }

        if (!$disk->exists($folder)) {
            return $this->notFoundResponse('Folder tidak ditemukan');
        }

        $parent = dirname($folder);
        $targetFolder = ($parent === '.' ? '' : $parent . '/') . $newName;
        $targetFolder = preg_replace('#/+#', '/', $targetFolder);

        if (!str_starts_with($targetFolder, self::ROOT_FOLDER)) {
            return $this->errorResponse('Target folder tidak valid', 422);
        }

        if ($targetFolder !== $folder && $disk->exists($targetFolder)) {
            return $this->errorResponse('Nama folder sudah digunakan', 422);
        }

        if ($targetFolder !== $folder) {
            $subDirectories = collect($disk->allDirectories($folder))
                ->sortBy(fn ($dir) => strlen($dir));

            foreach ($subDirectories as $dir) {
                $mapped = $targetFolder . substr($dir, strlen($folder));
                if (!$disk->exists($mapped)) {
                    $disk->makeDirectory($mapped);
                }
            }

            if (!$disk->exists($targetFolder)) {
                $disk->makeDirectory($targetFolder);
            }

            foreach ($disk->allFiles($folder) as $file) {
                $mappedFile = $targetFolder . substr($file, strlen($folder));
                $mappedDir = dirname($mappedFile);
                if (!$disk->exists($mappedDir)) {
                    $disk->makeDirectory($mappedDir);
                }
                $disk->move($file, $mappedFile);
            }

            $disk->deleteDirectory($folder);
        }

        return $this->successResponse([
            'path' => $targetFolder,
            'name' => basename($targetFolder),
        ], 'Nama folder berhasil diubah');
    }

    public function destroyFolder(Request $request)
    {
        $request->validate([
            'folder' => 'required|string|max:255',
        ]);

        $disk = Storage::disk('public');
        $folder = $this->normalizeFolder($request->folder);

        if ($folder === self::ROOT_FOLDER) {
            return $this->errorResponse('Folder root tidak dapat dihapus', 422);
        }

        if (!$disk->exists($folder)) {
            return $this->notFoundResponse('Folder tidak ditemukan');
        }

        $disk->deleteDirectory($folder);

        return $this->successResponse(null, 'Folder berhasil dihapus');
    }

    private function normalizeFolder(string $folder): string
    {
        $folder = trim(str_replace('\\', '/', $folder), '/');

        if ($folder === '') {
            return self::ROOT_FOLDER;
        }

        if (!str_starts_with($folder, self::ROOT_FOLDER . '/')) {
            if ($folder !== self::ROOT_FOLDER) {
                $folder = self::ROOT_FOLDER . '/' . $folder;
            }
        }

        return preg_replace('#/+#', '/', $folder);
    }

    private function normalizeFilePath(string $path): ?string
    {
        $path = trim(str_replace('\\', '/', $path), '/');

        if (!str_starts_with($path, self::ROOT_FOLDER . '/')) {
            return null;
        }

        return preg_replace('#/+#', '/', $path);
    }
}
