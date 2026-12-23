<?php

namespace App\Http\Controllers;

use App\Jobs\MakePreview;
use App\Models\Batch;
use App\Services\ImageProcessingException;
use App\Services\ImageProcessor;
use App\Support\HumanCheck;
use App\Support\Limits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * One file per request (the browser uploads files one by one with progress). Only the header is
 * read here (getimagesize): decoding happens in the queue, so PHP-FPM memory stays low.
 */
class UploadController extends Controller
{
    public function store(Request $request, Batch $batch, ImageProcessor $processor): JsonResponse
    {
        abort_unless($batch->isOwnedByVisitor() || $request->user()?->is_admin, 404);
        if (HumanCheck::looksScripted($request)) {
            HumanCheck::logBlocked('upload', 'scripted');

            return $this->error(__('Your browser could not be verified. Please reload the page.'), 403);
        }
        if (HumanCheck::required()) {
            return response()->json(['ok' => false, 'error' => __('Please confirm you are human and try again.'), 'human' => false], 403);
        }
        if ($batch->isPurged()) {
            return $this->error(__('This batch has expired. Start a new one.'), 410);
        }
        if ($batch->isBusy()) {
            return $this->error(__('Wait until the conversion finishes to add more images.'), 409);
        }
        if ($batch->images()->count() >= Limits::maxFiles()) {
            return $this->error(Limits::isUser()
                ? __('A batch can have up to :n images.', ['n' => Limits::maxFiles()])
                : __('Guests can add up to :n images per batch. Create a free account for up to :m.', ['n' => Limits::maxFiles(), 'm' => config('webimage.limits.user.max_files')]), 422);
        }

        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            return $this->error(__('The upload failed. Please try again.'), 422);
        }
        if ($file->getSize() > Limits::maxBytes()) {
            return $this->error(__(':name is larger than :mb MB.', ['name' => Str::limit($file->getClientOriginalName(), 40), 'mb' => Limits::maxMb()]), 422);
        }

        try {
            [$w, $h, $mime] = $processor->probe($file->getRealPath());
        } catch (ImageProcessingException $e) {
            return $this->error(Str::limit($file->getClientOriginalName(), 40).': '.$e->getMessage(), 422);
        }

        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $image = $batch->images()->create([
            'uuid' => $uuid = (string) Str::uuid(),
            'position' => (int) $batch->images()->max('position') + 1,
            'source' => 'upload',
            'original_name' => Str::limit($file->getClientOriginalName() ?: 'image.'.$ext, 180, ''),
            'mime' => $mime,
            'bytes_in' => $file->getSize(),
            'width' => $w,
            'height' => $h,
            'path_original' => $uuid.'.'.$ext,
            'status' => 'pending',
        ]);
        $file->move($batch->dir().'/src', $image->path_original);

        $batch->touchExpiry();
        $batch->save();
        $batch->refreshTotals();
        MakePreview::dispatch($image->id);

        return response()->json(['ok' => true, 'image' => $image->uuid]);
    }

    protected function error(string $message, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $message], $status);
    }
}
