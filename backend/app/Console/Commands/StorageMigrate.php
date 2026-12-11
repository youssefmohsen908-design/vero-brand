<?php

namespace App\Console\Commands;

use App\Support\Media;
use App\Support\Receipts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class StorageMigrate extends Command
{
    protected $signature = 'vero:storage-migrate
        {--only= : "media" (images) or "receipts"; default both}
        {--dry-run : list what would be copied, change nothing}
        {--delete-source : remove each local file after the copy is verified (same size)}';

    protected $description = 'Copy existing images and receipts from the local volumes to the configured object storage (safe to re-run)';

    public function handle(): int
    {
        $only = $this->option('only');
        if ($only !== null && ! in_array($only, ['media', 'receipts'], true)) {
            $this->error('--only must be "media" or "receipts".');

            return self::FAILURE;
        }

        // [label, local source disk, configured target disk, folder inside the disk]
        $jobs = [];
        if (! $only || $only === 'media') {
            $jobs[] = ['images', 'public', Media::disk(), ''];
        }
        if (! $only || $only === 'receipts') {
            $jobs[] = ['receipts', 'private', Receipts::disk(), 'receipts'];
        }

        $errors = 0;
        foreach ($jobs as [$label, $from, $to, $dir]) {
            if ($from === $to) {
                $this->warn("{$label}: the target disk is still '{$to}'. Set MEDIA_DISK=s3-public / RECEIPTS_DISK=s3-private in .env first. Skipped.");

                continue;
            }
            $errors += $this->copy($label, $from, $to, $dir);
        }

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function copy(string $label, string $from, string $to, string $dir): int
    {
        $src = Storage::disk($from);
        $dst = Storage::disk($to);
        $dry = (bool) $this->option('dry-run');
        $delete = (bool) $this->option('delete-source');

        $files = array_values(array_filter($src->allFiles($dir), fn (string $f) => basename($f) !== '.gitkeep'));
        $copied = $skipped = $errors = 0;

        foreach ($files as $path) {
            try {
                $size = $src->size($path);

                if ($dst->exists($path) && $dst->size($path) === $size) {
                    $skipped++;
                } elseif ($dry) {
                    $this->line("would copy {$label}: {$path}");
                    $copied++;

                    continue;
                } else {
                    $stream = $src->readStream($path);
                    if (! is_resource($stream)) {
                        throw new RuntimeException('cannot read the local file');
                    }
                    try {
                        $dst->writeStream($path, $stream);
                    } finally {
                        if (is_resource($stream)) {
                            fclose($stream);
                        }
                    }
                    if ($dst->size($path) !== $size) {
                        throw new RuntimeException('size mismatch after copy');
                    }
                    $copied++;
                }

                if ($delete && ! $dry) {
                    $src->delete($path);   // only reached when the remote copy exists with the same size
                }
            } catch (Throwable $e) {
                $errors++;
                $this->error("{$label}: {$path}: {$e->getMessage()}");
            }
        }

        $this->info(sprintf('%s: %d %s, %d already there, %d failed (%s -> %s).', $label, $copied, $dry ? 'to copy' : 'copied', $skipped, $errors, $from, $to));

        return $errors;
    }
}
