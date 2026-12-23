<?php

namespace App\Jobs;

use App\Models\Image;
use App\Services\ImageProcessingException;
use App\Services\ImageProcessor;
use App\Services\Tayon\TayonException;
use App\Services\Tayon\TayonMedia;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/** Downloads one picked Tayon media item into its batch, then queues its preview. */
class ImportFromTayon implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 90;

    public array $backoff = [10, 30];

    public function __construct(public int $imageId, public string $token)
    {
        $this->onQueue('previews');
    }

    public function handle(TayonMedia $tayon, ImageProcessor $processor): void
    {
        $image = Image::with('batch')->find($this->imageId);
        if (! $image || $image->status !== 'importing' || ! $image->tayon_media_uid) {
            return;
        }
        @mkdir($image->batch->dir().'/src', 0775, true);
        $tmp = $image->batch->dir().'/src/'.$image->uuid.'.part';

        try {
            $item = $tayon->download($this->token, $image->tayon_media_uid, $tmp, (int) config('services.tayon.max_download_mb', 8) * 1024 * 1024);
            [$w, $h, $mime] = $processor->probe($tmp);
        } catch (TayonException $e) {
            @unlink($tmp);
            if ($e->isRateLimited() && $this->attempts() < $this->tries) {
                $this->release(max(5, $e->retryAfter));

                return;
            }
            $image->update(['status' => 'failed', 'error' => $e->getMessage()]);
            $image->batch->refreshTotals();

            return;
        } catch (ImageProcessingException $e) {
            @unlink($tmp);
            $image->update(['status' => 'failed', 'error' => $e->getMessage()]);
            $image->batch->refreshTotals();

            return;
        }

        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $file = $image->uuid.'.'.$ext;
        rename($tmp, $image->batch->dir().'/src/'.$file);
        $name = $item['filename'] ?? $image->original_name;
        if (! Str::contains($name, '.')) {
            $name .= '.'.$ext;
        }
        $image->update([
            'status' => 'pending',
            'path_original' => $file,
            'original_name' => Str::limit($name, 180, ''),
            'mime' => $mime,
            'bytes_in' => filesize($image->batch->dir().'/src/'.$file),
            'width' => $w,
            'height' => $h,
        ]);
        $image->batch->refreshTotals();
        MakePreview::dispatch($image->id);
    }

    public function failed(Throwable $e): void
    {
        $image = Image::with('batch')->find($this->imageId);
        if ($image && $image->status === 'importing') {
            $image->update(['status' => 'failed', 'error' => __('Could not import this image from Tayon.')]);
            $image->batch->refreshTotals();
        }
    }
}
