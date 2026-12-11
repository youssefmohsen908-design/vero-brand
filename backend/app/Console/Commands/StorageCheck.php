<?php

namespace App\Console\Commands;

use App\Support\Media;
use App\Support\Receipts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class StorageCheck extends Command
{
    protected $signature = 'vero:storage-check';

    protected $description = 'Verify the media and receipts disks: write, read, delete, CDN reachability, and that receipts have no public URL';

    public function handle(): int
    {
        $problems = 0;
        $media = Media::disk();
        $receipts = Receipts::disk();
        $mediaLocal = Media::isLocal();
        $receiptsLocal = config("filesystems.disks.{$receipts}.driver") === 'local';

        $this->line("Images   : disk '{$media}' (" . ($mediaLocal ? 'local volume' : 'object storage') . ')');
        $this->line("Receipts : disk '{$receipts}' (" . ($receiptsLocal ? 'local volume' : 'object storage') . ')');

        if ($mediaLocal || $receiptsLocal) {
            $this->warn('Local volumes are fine for ONE server. With several servers use s3-public / s3-private (docs/STORAGE.md).');
        }

        if (! $mediaLocal) {
            $cdn = config("filesystems.disks.{$media}.url");
            if (! $cdn) {
                $this->error('MEDIA_CDN_URL is empty: image links would point at the bucket itself, which must stay private.');
                $problems++;
            }
            if (! $mediaLocal && config("filesystems.disks.{$media}.bucket") === config("filesystems.disks.{$receipts}.bucket")) {
                $this->error('Images and receipts use the SAME bucket. Use two buckets so receipts can never be exposed through the CDN.');
                $problems++;
            }
        }

        if (config("filesystems.disks.{$receipts}.url")) {
            $this->error("The receipts disk has a public 'url'. Receipts must never have one.");
            $problems++;
        }

        $problems += $this->probe('images', $media, '_healthcheck', true);
        $problems += $this->probe('receipts', $receipts, 'receipts/_healthcheck', false);

        $problems === 0 ? $this->info('Storage OK.') : $this->error("{$problems} problem(s) found.");

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function probe(string $label, string $diskName, string $dir, bool $checkUrl): int
    {
        $disk = Storage::disk($diskName);
        $key = $dir . '/' . Str::random(20) . '.txt';
        $body = 'vero-' . Str::random(16);

        try {
            $disk->put($key, $body);
            if ($disk->get($key) !== $body) {
                $this->error("{$label}: wrote a file but read back different content.");

                return 1;
            }

            if ($checkUrl && ! Media::isLocal() && config("filesystems.disks.{$diskName}.url")) {
                $r = Http::timeout(10)->get($disk->url($key));
                if (! $r->ok() || trim($r->body()) !== $body) {
                    $this->error("{$label}: the CDN did not return the test file (HTTP {$r->status()}). Check MEDIA_CDN_URL and that the CDN may read the bucket.");
                    $disk->delete($key);

                    return 1;
                }
            }

            $disk->delete($key);
            $this->info("{$label}: write / read / delete OK" . ($checkUrl && ! Media::isLocal() ? ' + CDN OK' : '') . '.');

            return 0;
        } catch (Throwable $e) {
            $this->error("{$label}: {$e->getMessage()}");

            return 1;
        }
    }
}
