<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IdentityStorageService
{
    private const DISK = 'local';

    private const FOLDER = 'identities';

    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    /**
     * Store uploaded identity document or base64 webcam capture
     */
    public function storeIdentity(UploadedFile|string $input, int $userId): string
    {
        $disk = Storage::disk(self::DISK);
        if (! $disk->exists(self::FOLDER)) {
            $disk->makeDirectory(self::FOLDER);
        }

        if ($input instanceof UploadedFile) {
            $extension = strtolower($input->getClientOriginalExtension());
            if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                $extension = 'jpg';
            }

            $filename = sprintf('id_%d_%s_%d.%s', $userId, Str::random(16), time(), $extension);
            $path = $disk->putFileAs(self::FOLDER, $input, $filename);

            return $path;
        }

        // Handle base64 string (from camera capture or data URL)
        if (preg_match('/^data:image\/(\w+);base64,/', $input, $matches)) {
            $extension = strtolower($matches[1]);
            if ($extension === 'jpeg') {
                $extension = 'jpg';
            }
            if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                $extension = 'jpg';
            }

            $data = substr($input, strpos($input, ',') + 1);
            $decoded = base64_decode($data);

            if ($decoded === false) {
                throw new \InvalidArgumentException('Format gambar identitas base64 tidak valid.');
            }

            $filename = sprintf('id_%d_%s_%d.%s', $userId, Str::random(16), time(), $extension);
            $path = self::FOLDER.'/'.$filename;
            $disk->put($path, $decoded);

            return $path;
        }

        // If it's already an existing relative path under identities/
        if (is_string($input) && str_starts_with($input, self::FOLDER.'/')) {
            return $input;
        }

        throw new \InvalidArgumentException('Input identitas harus berupa berkas upload atau base64 gambar yang valid.');
    }

    /**
     * Stream identity file safely to authorized users
     */
    public function streamFile(string $path): Response|StreamedResponse
    {
        $disk = Storage::disk(self::DISK);

        // Security check against directory traversal
        $cleanedPath = str_replace(['..', '\\'], '', $path);
        if (! str_starts_with($cleanedPath, self::FOLDER.'/')) {
            $cleanedPath = self::FOLDER.'/'.ltrim($cleanedPath, '/');
        }

        if (! $disk->exists($cleanedPath)) {
            abort(404, 'Berkas identitas tidak ditemukan.');
        }

        $fullPath = $disk->path($cleanedPath);
        $mime = mime_content_type($fullPath) ?: 'application/octet-stream';

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.basename($cleanedPath).'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Delete identity file from storage
     */
    public function deleteIdentity(?string $path): bool
    {
        if (! $path) {
            return false;
        }

        $disk = Storage::disk(self::DISK);
        if ($disk->exists($path)) {
            return $disk->delete($path);
        }

        return false;
    }
}
