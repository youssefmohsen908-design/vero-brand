<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Payment receipts. Always on a PRIVATE disk (`private` volume, or `s3-private` bucket with no public URL).
 * Staff view them through an authenticated route; the app streams the bytes, so no public or signed link exists.
 */
class Receipts
{
    public static function disk(): string
    {
        return (string) config('vero.receipts_disk', 'private');
    }

    public static function store(UploadedFile $file): string
    {
        try {
            $key = Storage::disk(static::disk())->putFile('receipts', $file);
        } catch (Throwable $e) {
            report($e);
            $key = false;
        }

        if ($key === false || $key === null) {
            throw ValidationException::withMessages(['receipt' => __('messages.receipt_upload_failed')]);
        }

        return $key;
    }

    public static function exists(?string $key): bool
    {
        if (! $key) {
            return false;
        }

        try {
            return Storage::disk(static::disk())->exists($key);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public static function delete(?string $key): void
    {
        if (! $key) {
            return;
        }

        try {
            Storage::disk(static::disk())->delete($key);
        } catch (Throwable $e) {
            report($e);   // an orphan file is harmless, a failed cleanup must not hide the real error
        }
    }

    public static function response(string $key): StreamedResponse
    {
        return Storage::disk(static::disk())->response($key, null, [
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
