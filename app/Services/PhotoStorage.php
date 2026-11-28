<?php

namespace App\Services;

use App\Models\ClientPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Photos of assets, equipment and service visits.
 *
 * Phones shrink photos before upload (see clients/_photo_input). Here each
 * photo is turned upright, resized to at most 1600px, saved as JPEG with a
 * 400px thumbnail, and kept in private storage (shared/storage on the
 * server, so it survives updates). It is only ever shown through
 * PhotoController after a permission check.
 *
 * Without PHP GD the original file is kept and used as its own thumbnail.
 */
class PhotoStorage
{
    public const MAX_SIZE = 1600;

    public const THUMB_SIZE = 400;

    public function store(UploadedFile $file, string $ownerType, int $ownerId, ?int $userId, ?string $caption = null): ClientPhoto
    {
        $folder = 'client-photos/'.now()->format('Y/m');
        $name = Str::uuid()->toString();
        [$path, $thumbPath, $width, $height, $size] = $this->canProcess()
            ? $this->processed($file, $folder, $name)
            : $this->original($file, $folder, $name);

        return ClientPhoto::create([
            'photoable_type' => $ownerType,
            'photoable_id' => $ownerId,
            'path' => $path,
            'thumb_path' => $thumbPath,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'width' => $width,
            'height' => $height,
            'size' => $size,
            'caption' => $caption,
            'created_by' => $userId,
        ]);
    }

    public function response(ClientPhoto $photo, bool $thumbnail): Response
    {
        $path = $thumbnail ? $photo->thumb_path : $photo->path;
        abort_unless($path && Storage::exists($path), 404, 'Photo file not found.');

        return Storage::response($path, null, [
            'Content-Type' => Storage::mimeType($path) ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function canProcess(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagejpeg');
    }

    private function processed(UploadedFile $file, string $folder, string $name): array
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            return $this->original($file, $folder, $name);
        }

        $image = $this->upright($image, $file->getRealPath());
        $full = $this->resized($image, self::MAX_SIZE);
        $thumb = $this->resized($image, self::THUMB_SIZE);

        $path = "$folder/$name.jpg";
        $thumbPath = "$folder/$name-thumb.jpg";
        $fullBytes = $this->jpeg($full, 82);
        Storage::put($path, $fullBytes);
        Storage::put($thumbPath, $this->jpeg($thumb, 75));

        $result = [$path, $thumbPath, imagesx($full), imagesy($full), strlen($fullBytes)];
        // resized() returns the same image when it is already small enough.
        $images = [];
        foreach ([$image, $full, $thumb] as $gd) {
            $images[spl_object_id($gd)] = $gd;
        }
        array_map('imagedestroy', $images);

        return $result;
    }

    private function original(UploadedFile $file, string $folder, string $name): array
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $path = "$folder/$name.$extension";
        Storage::put($path, (string) file_get_contents($file->getRealPath()));
        $size = @getimagesize($file->getRealPath()) ?: [null, null];

        return [$path, $path, $size[0], $size[1], $file->getSize()];
    }

    /** Phone cameras store rotation in EXIF instead of turning the pixels. */
    private function upright(\GdImage $image, string $file): \GdImage
    {
        $orientation = function_exists('exif_read_data') ? (int) (@exif_read_data($file)['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);
        if ($rotated) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    private function resized(\GdImage $image, int $max): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $max / max($width, $height));
        if ($scale >= 1) {
            return $image;
        }

        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $resized = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($resized, 0, 0, imagecolorallocate($resized, 255, 255, 255));
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $resized;
    }

    private function jpeg(\GdImage $image, int $quality): string
    {
        // Transparent PNG areas become white rather than black.
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        ob_start();
        imagejpeg($canvas, null, $quality);
        imagedestroy($canvas);

        return (string) ob_get_clean();
    }
}
