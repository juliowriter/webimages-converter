<?php

namespace App\Jobs;

use App\Models\Image;
use App\Services\ImageProcessingException;
use App\Services\ImageProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Converts one image with its effective settings (batch settings + its own overrides). */
class ProcessImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public int $imageId, public string $settingsHash)
    {
        $this->onQueue(config('webimage.queue', 'images'));
    }

    public function handle(ImageProcessor $processor): void
    {
        $image = Image::with('batch')->find($this->imageId);
        // gone, purged, or re-queued with other settings since this job was dispatched
        if (! $image || ! $image->path_original || $image->settings_hash !== $this->settingsHash || $image->status === 'done') {
            return;
        }
        $batch = $image->batch;
        $image->update(['status' => 'processing', 'error' => null]);
        if ($batch->status === 'queued') {
            $batch->update(['status' => 'processing']);
        }

        $settings = $image->effectiveSettings();
        $started = hrtime(true);
        $tmp = $image->outDir().'.tmp';
        File::deleteDirectory($tmp);

        try {
            $outputs = $processor->process($image->absOriginal(), $settings, $tmp, $image->baseName($settings));
        } catch (ImageProcessingException $e) {
            File::deleteDirectory($tmp);
            $image->update(['status' => 'failed', 'error' => $e->getMessage(), 'processed_at' => now()]);
            if ($e->getPrevious()) {
                Log::warning('webimage: processing failed', ['image' => $image->uuid, 'error' => $e->getPrevious()->getMessage()]);
            }
            $batch->refreshTotals();

            return;
        }

        // swap the new outputs in
        File::deleteDirectory($image->outDir());
        rename($tmp, $image->outDir());
        $image->outputs()->delete();
        foreach ($outputs as $o) {
            $image->outputs()->create([
                'is_main' => $o['is_main'],
                'width' => $o['width'],
                'height' => $o['height'],
                'bytes' => $o['bytes'],
                'quality' => $o['quality'],
                'path' => $o['filename'],
                'filename' => $o['filename'],
            ]);
        }
        $main = collect($outputs)->firstWhere('is_main', true);
        $image->update([
            'status' => 'done',
            'error' => null,
            'bytes_out' => $main['bytes'] ?? 0,
            'processed_ms' => (int) ((hrtime(true) - $started) / 1e6),
            'processed_at' => now(),
        ]);
        $batch->refreshTotals();
    }

    public function failed(Throwable $e): void
    {
        $image = Image::with('batch')->find($this->imageId);
        // re-queued with other settings since: the newer job owns the status
        if ($image && $image->settings_hash === $this->settingsHash) {
            $image->update(['status' => 'failed', 'error' => __('The image could not be processed.'), 'processed_at' => now()]);
            $image->batch->refreshTotals();
        }
    }
}
