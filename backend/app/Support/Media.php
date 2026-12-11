<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Image handling shared by banners and products.
 * An image is stored either as a relative key on the media disk (uploaded from the device)
 * or as a full https:// URL (pasted link). Both render through url().
 *
 * The media disk is `public` (local volume) on one server, or `s3-public` (object storage + CDN)
 * when several servers share the uploads. Keys are identical on both, so switching needs no DB change.
 */
class Media
{
    public const RULES_FILE = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:4096', 'dimensions:max_width=6000,max_height=6000'];
    public const RULES_URL = ['nullable', 'url:https', 'max:2000'];

    /** Above this many pixels the image is stored as uploaded (decoding it in PHP would need too much RAM). */
    private const MAX_REENCODE_PIXELS = 12_000_000;

    public static function disk(): string
    {
        return (string) config('vero.media_disk', 'public');
    }

    public static function isLocal(): bool
    {
        return config('filesystems.disks.' . static::disk() . '.driver') === 'local';
    }

    public static function isExternal(?string $path): bool
    {
        return $path !== null && str_starts_with($path, 'https://');
    }

    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        if (static::isExternal($path)) {
            return $path;
        }

        $path = ltrim($path, '/');

        // Local volume: served by nginx at /storage. Object storage: the CDN URL (MEDIA_CDN_URL).
        return static::isLocal() ? asset('storage/' . $path) : Storage::disk(static::disk())->url($path);
    }

    public static function delete(?string $path): void
    {
        if ($path && ! static::isExternal($path)) {
            try {
                Storage::disk(static::disk())->delete($path);
            } catch (Throwable $e) {
                // A leftover file is harmless; a failed storage call must not break saving the product.
                report($e);
            }
        }
    }

    /**
     * Works out the image value to save, from the form fields
     * `image` (file), `image_url` (link) and `remove_image` (checkbox).
     * The old uploaded file is removed when it gets replaced.
     */
    public static function resolve(Request $request, ?string $current, string $directory, bool $deleteCurrent = true): ?string
    {
        if ($request->hasFile('image')) {
            try {
                $new = static::store($request->file('image'), $directory);
            } catch (Throwable $e) {
                report($e);
                throw ValidationException::withMessages(['image' => __('admin.msg_upload_failed')]);
            }
            if ($deleteCurrent) {
                static::delete($current);
            }

            return $new;
        }

        $link = trim((string) $request->input('image_url', ''));
        if ($link !== '') {
            if ($deleteCurrent && $link !== $current) {
                static::delete($current);
            }

            return $link;
        }

        if ($request->boolean('remove_image')) {
            if ($deleteCurrent) {
                static::delete($current);
            }

            return null;
        }

        return $current;
    }

    public static function storeGalleryImage(UploadedFile $file, string $directory): string
    {
        return static::store($file, $directory);
    }

    /**
     * Saves an uploaded image under a random name. JPEG/PNG/WebP files are decoded and re-encoded,
     * which drops EXIF/GPS data and any payload hidden after the image data; GIFs are kept as uploaded.
     */
    private static function store(UploadedFile $file, string $directory): string
    {
        $disk = Storage::disk(static::disk());

        if ($clean = static::reencode($file)) {
            [$bytes, $ext] = $clean;
            $key = trim($directory, '/') . '/' . Str::random(40) . '.' . $ext;
            if ($disk->put($key, $bytes) === false) {
                throw new RuntimeException('Could not write the image to the media disk.');
            }

            return $key;
        }

        $key = $disk->putFile($directory, $file);
        if ($key === false) {
            throw new RuntimeException('Could not write the image to the media disk.');
        }

        return $key;
    }

    /** @return array{0:string,1:string}|null  [bytes, extension], or null to store the original file */
    private static function reencode(UploadedFile $file): ?array
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $level = ob_get_level();

        try {
            $mime = $file->getMimeType();
            $path = $file->getRealPath();
            $size = $path ? @getimagesize($path) : false;
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || ! $size || $size[0] * $size[1] > self::MAX_REENCODE_PIXELS) {
                return null;
            }

            $img = @imagecreatefromstring((string) file_get_contents($path));
            if ($img === false) {
                return null;
            }

            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $angle = match ((int) (@exif_read_data($path)['Orientation'] ?? 1)) {
                    3 => 180, 6 => -90, 8 => 90, default => 0,
                };
                if ($angle !== 0 && ($rotated = imagerotate($img, $angle, 0)) !== false) {
                    $img = $rotated;
                }
            }

            ob_start();
            $ok = false;
            $ext = 'jpg';
            if ($mime === 'image/png') {
                imagealphablending($img, false);
                imagesavealpha($img, true);
                $ok = imagepng($img, null, 6);
                $ext = 'png';
            } elseif ($mime === 'image/webp') {
                imagealphablending($img, false);
                imagesavealpha($img, true);
                $ok = imagewebp($img, null, 85);
                $ext = 'webp';
            } else {
                $ok = imagejpeg($img, null, 88);
            }
            $bytes = (string) ob_get_clean();
            unset($img);

            return $ok && $bytes !== '' ? [$bytes, $ext] : null;
        } catch (Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            return null;   // fall back to storing the validated original
        }
    }
}
