<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

Artisan::command('webimage:make-admin {email} {--name=} {--password=}', function (string $email) {
    $email = mb_strtolower(trim($email));
    $user = User::where('email', $email)->first();
    if (! $user) {
        $password = $this->option('password') ?: Str::password(16, symbols: false);
        $user = User::create(['name' => $this->option('name') ?: Str::before($email, '@'), 'email' => $email, 'password' => $password]);
        $this->info("Created {$email} with password: {$password}");
    }
    $user->forceFill(['is_admin' => true, 'status' => 'active'])->save();
    $this->info("{$email} is now an admin.");
})->purpose('Create or promote a WebImage admin');

// Delete expired files (rows stay for history and statistics), stale drafts and orphan folders.
Artisan::command('webimage:prune', function () {
    // images stuck in the queue for 6 hours (lost job, worker crash): mark them failed so the batch
    // leaves the busy state and can expire like any other
    $stuck = 0;
    \App\Models\Batch::whereIn('status', ['queued', 'processing'])->where('updated_at', '<', now()->subHours(6))
        ->each(function ($b) use (&$stuck) {
            $stuck += $b->images()->whereIn('status', ['queued', 'processing'])->where('updated_at', '<', now()->subHours(6))
                ->update(['status' => 'failed', 'error' => __('The image could not be processed.')]);
            $b->refreshTotals();
        });
    $purged = 0;
    \App\Models\Batch::whereNull('purged_at')->whereNotNull('expires_at')->where('expires_at', '<', now())
        ->whereNotIn('status', ['queued', 'processing'])
        ->chunkById(100, function ($batches) use (&$purged) {
            foreach ($batches as $b) {
                \Illuminate\Support\Facades\File::deleteDirectory($b->dir());
                $b->images()->update(['path_original' => null]);
                \App\Models\Output::whereIn('image_id', $b->images()->pluck('id'))->update(['path' => null]);
                $b->forceFill(['purged_at' => now()])->save();
                $purged++;
            }
        });
    // empty drafts (opened the uploader, never added a file)
    // (through Eloquent, so Batch::deleting removes their folders too)
    $drafts = 0;
    \App\Models\Batch::where('file_count', 0)->where('created_at', '<', now()->subDay())
        ->each(function ($b) use (&$drafts) {
            $b->delete();
            $drafts++;
        });
    // folders without a live batch
    $orphans = 0;
    $root = storage_path('app/private/'.config('webimage.work_dir'));
    foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $live = \App\Models\Batch::where('uuid', basename($dir))->whereNull('purged_at')->exists();
        if (! $live && filemtime($dir) < time() - 3600) {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
            $orphans++;
        }
    }
    $this->info("Released {$stuck} stuck images, purged {$purged} batches, deleted {$drafts} empty drafts and {$orphans} orphan folders.");
})->purpose('Delete expired WebImage files');

\Illuminate\Support\Facades\Schedule::command('webimage:prune')->everyTenMinutes()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('queue:prune-failed --hours=168')->daily();
