<?php

namespace App\Jobs;

use App\Models\Output;
use App\Services\Tayon\TayonException;
use App\Services\Tayon\TayonMedia;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Uploads converted WebP files into the user's Tayon media library. Progress and errors are
 * written to the cache under "tayon-save:{batch uuid}" for the converter page to show.
 */
class SaveToTayon implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    /** @param int[] $outputIds */
    public function __construct(public string $batchUuid, public array $outputIds, public string $token, public ?string $folderUid, public ?string $folderTitle)
    {
        $this->onQueue('default');
    }

    public static function cacheKey(string $batchUuid): string
    {
        return 'tayon-save:'.$batchUuid;
    }

    public function handle(TayonMedia $tayon): void
    {
        $key = self::cacheKey($this->batchUuid);
        $state = ['total' => count($this->outputIds), 'done' => 0, 'failed' => 0, 'error' => null, 'finished' => false];
        Cache::put($key, $state, 3600);

        $folderUid = $this->folderUid;
        foreach ($this->outputIds as $id) {
            $o = Output::with('image.batch')->find($id);
            if (! $o || ! $o->exists() || $o->image->batch->uuid !== $this->batchUuid) {
                $state['failed']++;
                Cache::put($key, $state, 3600);

                continue;
            }
            $attempt = 0;
            while (true) {
                try {
                    $item = $tayon->upload($this->token, $o->absPath(), $o->filename, $folderUid, $this->folderTitle, pathinfo($o->filename, PATHINFO_FILENAME));
                    // later files go straight to the folder the first upload created
                    $folderUid ??= $item['folder']['uid'] ?? null;
                    $o->update(['tayon_saved_uid' => $item['uid'] ?? null, 'tayon_saved_at' => now()]);
                    $state['done']++;
                    break;
                } catch (TayonException $e) {
                    if ($e->isRateLimited() && ++$attempt <= 3) {
                        sleep(min(30, max(2, $e->retryAfter)));

                        continue;
                    }
                    $state['failed']++;
                    $state['error'] = $e->getMessage();
                    if ($e->isAuth() || $e->isPermission()) {
                        // nothing else can succeed with this key: count the files not tried as failed
                        $state['failed'] = $state['total'] - $state['done'];
                        $state['finished'] = true;
                        Cache::put($key, $state, 3600);

                        return;
                    }
                    break;
                }
            }
            Cache::put($key, $state, 3600);
        }
        $state['finished'] = true;
        Cache::put($key, $state, 3600);
    }

    public function failed(\Throwable $e): void
    {
        $key = self::cacheKey($this->batchUuid);
        $state = Cache::get($key, ['total' => count($this->outputIds), 'done' => 0, 'failed' => 0]);
        Cache::put($key, ['finished' => true, 'error' => __('Saving to Tayon failed. Please try again.')] + $state, 3600);
    }
}
