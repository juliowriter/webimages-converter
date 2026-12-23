<?php

namespace App\Jobs;

use App\Models\Image;
use App\Services\ImageProcessingException;
use App\Services\ImageProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Oriented, small WebP preview used by the editor and the file grid (runs before conversions). */
class MakePreview implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(public int $imageId)
    {
        $this->onQueue('previews');
    }

    public function handle(ImageProcessor $processor): void
    {
        $image = Image::with('batch')->find($this->imageId);
        if (! $image || ! $image->path_original || ! is_file($image->absOriginal())) {
            return;
        }
        @mkdir(dirname($image->previewPath()), 0775, true);
        try {
            $processor->preview($image->absOriginal(), $image->previewPath());
        } catch (ImageProcessingException $e) {
            $image->update(['status' => 'failed', 'error' => $e->getMessage()]);
            $image->batch?->refreshTotals();
        }
    }

    public function failed(Throwable $e): void
    {
        $image = Image::with('batch')->find($this->imageId);
        if ($image) {
            $image->update(['status' => 'failed', 'error' => __('The image could not be read. It may be damaged.')]);
            $image->batch?->refreshTotals();
        }
    }
}
