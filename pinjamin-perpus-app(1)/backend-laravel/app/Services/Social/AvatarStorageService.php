<?php

namespace App\Services\Social;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Penyimpanan avatar profil.
 *
 * Hanya MIME gambar yang diizinkan, ukuran dan dimensi dibatasi,
 * nama file acak, dan gambar di-re-encode ke WebP bila GD tersedia
 * (menghapus metadata/EXIF dan mencegah payload tersembunyi).
 */
class AvatarStorageService
{
    /**
     * @throws ValidationException
     */
    public function store(UploadedFile|string $input, User $user): string
    {
        [$bytes, $mime] = $this->readInput($input);

        $maxKb = (int) config('social.avatar.max_kb', 2048);
        if (strlen($bytes) > $maxKb * 1024) {
            throw ValidationException::withMessages([
                'avatar' => ["Ukuran gambar maksimum {$maxKb} KB."],
            ]);
        }

        $allowed = (array) config('social.avatar.mimes', ['image/jpeg', 'image/png', 'image/webp']);
        if (! in_array($mime, $allowed, true)) {
            throw ValidationException::withMessages([
                'avatar' => ['Format gambar harus JPG, PNG, atau WebP.'],
            ]);
        }

        $size = @getimagesizefromstring($bytes);
        if ($size === false) {
            throw ValidationException::withMessages([
                'avatar' => ['Berkas bukan gambar yang valid.'],
            ]);
        }

        [$width, $height] = $size;
        $min = (int) config('social.avatar.min_px', 128);
        $max = (int) config('social.avatar.max_px', 2048);

        if ($width < $min || $height < $min || $width > $max || $height > $max) {
            throw ValidationException::withMessages([
                'avatar' => ["Dimensi gambar harus antara {$min}–{$max} piksel."],
            ]);
        }

        [$bytes, $extension] = $this->reencode($bytes, $mime);

        $folder = (string) config('social.avatar.folder', 'avatars');
        $filename = sprintf('u%d_%s.%s', $user->id, Str::lower(Str::random(20)), $extension);
        $path = $folder.'/'.$filename;

        Storage::disk($this->disk())->put($path, $bytes);

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk($this->disk())->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        return $path ? Storage::disk($this->disk())->url($path) : null;
    }

    private function disk(): string
    {
        return (string) config('social.avatar.disk', 'public');
    }

    /**
     * @return array{0:string,1:string}
     */
    private function readInput(UploadedFile|string $input): array
    {
        if ($input instanceof UploadedFile) {
            return [
                (string) file_get_contents($input->getRealPath()),
                (string) ($input->getMimeType() ?: 'application/octet-stream'),
            ];
        }

        if (preg_match('/^data:(image\/(?:jpeg|png|webp));base64,(.+)$/s', $input, $m)) {
            $decoded = base64_decode($m[2], true);
            if ($decoded === false) {
                throw ValidationException::withMessages([
                    'avatar' => ['Data gambar base64 tidak valid.'],
                ]);
            }

            return [$decoded, str_replace('image/', 'image/', $m[1])];
        }

        throw ValidationException::withMessages([
            'avatar' => ['Format unggahan avatar tidak dikenali.'],
        ]);
    }

    /**
     * @return array{0:string,1:string}
     */
    private function reencode(string $bytes, string $mime): array
    {
        $extension = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return [$bytes, $extension];
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return [$bytes, $extension];
        }

        $width = imagesx($image);
        $height = imagesy($image);

        // Batasi sisi terpanjang 1024 px agar hemat penyimpanan.
        $limit = 1024;
        if ($width > $limit || $height > $limit) {
            $ratio = min($limit / $width, $limit / $height);
            $resized = imagescale($image, (int) round($width * $ratio), (int) round($height * $ratio));
            if ($resized !== false) {
                imagedestroy($image);
                $image = $resized;
            }
        }

        ob_start();
        imagewebp($image, null, 85);
        $encoded = (string) ob_get_clean();
        imagedestroy($image);

        if ($encoded === '') {
            return [$bytes, $extension];
        }

        return [$encoded, 'webp'];
    }
}
