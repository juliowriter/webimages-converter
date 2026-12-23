<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Image;
use App\Services\Tayon\FakeTayonMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use ZipArchive;

/** Previews, converted files and ZIPs. Every file is checked against the visitor that owns the batch. */
class FileController extends Controller
{
    protected function authorizeBatch(Batch $batch): void
    {
        abort_unless($batch->isOwnedByVisitor() || auth()->user()?->is_admin, 404);
        abort_if($batch->isPurged(), 410, __('These files have expired and were deleted.'));
    }

    public function preview(Image $image): BinaryFileResponse
    {
        $this->authorizeBatch($image->batch);
        abort_unless($image->hasPreview(), 404);

        return response()->file($image->previewPath(), [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function output(Request $request, Image $image, int $output): BinaryFileResponse
    {
        $this->authorizeBatch($image->batch);
        $o = $image->outputs()->findOrFail($output);
        abort_unless($o->exists(), 404);

        $res = response()->file($o->absPath(), [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=600',
        ]);
        $res->setContentDisposition($request->boolean('dl') ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE, $o->filename, \Illuminate\Support\Str::ascii($o->filename) ?: 'image.webp');

        return $res;
    }

    public function zip(Batch $batch): BinaryFileResponse
    {
        $this->authorizeBatch($batch);
        $images = $batch->images()->with('outputs')->where('status', 'done')->get();
        abort_if($images->isEmpty(), 404);

        // one file per download, so two downloads of the same batch never write the same ZIP
        $path = $batch->dir().'/webimage-'.substr($batch->uuid, 0, 8).'-'.Str::random(8).'.zip';
        @unlink($path);
        $zip = new ZipArchive;
        abort_unless($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 500);
        $used = [];
        foreach ($images as $image) {
            foreach ($image->outputs as $o) {
                if (! $o->exists()) {
                    continue;
                }
                $name = $o->filename;
                for ($n = 2; isset($used[strtolower($name)]); $n++) {
                    $name = pathinfo($o->filename, PATHINFO_FILENAME).'-'.$n.'.webp';
                }
                $used[strtolower($name)] = true;
                $zip->addFile($o->absPath(), $name);
                $zip->setCompressionName($name, ZipArchive::CM_STORE); // WebP is already compressed
            }
        }
        $zip->close();

        return response()->download($path, 'webimage-'.now()->format('Y-m-d-His').'.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }

    /** Sample images of the demo Tayon library (dev only). */
    public function fakeTayon(string $file): BinaryFileResponse
    {
        abort_unless(config('services.tayon.fake'), 404);
        $file = str_starts_with($file, 'uploads-') ? 'uploads/'.substr($file, 8) : $file;
        $path = FakeTayonMedia::dir().'/'.$file;
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }
}
