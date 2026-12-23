<?php

namespace App\Livewire\Admin;

use App\Models\AdminAction;
use App\Models\Image;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Queue health: pending jobs per queue, the oldest wait, failed jobs (retry / forget). */
#[Layout('layouts.app')]
class Queue extends Component
{
    public function retry(string $uuid): void
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        AdminAction::log('retry', 'job', null, ['uuid' => $uuid]);
        $this->dispatch('toast', type: 'success', text: __('Job sent back to the queue'));
    }

    public function forget(string $uuid): void
    {
        Artisan::call('queue:forget', ['id' => $uuid]);
        AdminAction::log('forget', 'job', null, ['uuid' => $uuid]);
        $this->dispatch('toast', type: 'success', text: __('Removed'));
    }

    public function flush(): void
    {
        Artisan::call('queue:flush');
        AdminAction::log('flush', 'job', null);
        $this->dispatch('toast', type: 'success', text: __('Failed jobs cleared'));
    }

    public function render()
    {
        $pending = DB::table('jobs')->selectRaw('queue, COUNT(*) n, MIN(available_at) oldest, SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) running')
            ->groupBy('queue')->get();
        $failed = DB::table('failed_jobs')->latest('failed_at')->limit(50)->get()->map(function ($j) {
            $p = json_decode($j->payload, true);
            $j->name = class_basename($p['displayName'] ?? '?');
            $j->error = \Illuminate\Support\Str::limit(strtok((string) $j->exception, "\n"), 220);

            return $j;
        });

        return view('livewire.admin.queue', [
            'pending' => $pending,
            'failed' => $failed,
            'failedTotal' => DB::table('failed_jobs')->count(),
            'stuck' => Image::whereIn('status', ['queued', 'processing'])->where('updated_at', '<', now()->subMinutes(15))->count(),
            'recentErrors' => Image::where('status', 'failed')->whereNotNull('error')->latest('updated_at')->limit(10)->get(['uuid', 'original_name', 'error', 'updated_at', 'batch_id']),
        ])->title(__('Queue'));
    }
}
