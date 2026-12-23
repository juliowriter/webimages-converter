<?php

namespace App\Livewire\Admin;

use App\Models\Batch;
use App\Models\Image;
use App\Models\Output;
use App\Models\User;
use App\Services\SettingsSchema;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public int $days = 30;

    public function render()
    {
        $days = in_array($this->days, [7, 30, 90], true) ? $this->days : 30;
        $since = now()->subDays($days - 1)->startOfDay();

        $done = fn () => Image::query()->join('batches', 'batches.id', '=', 'images.batch_id')
            ->where('images.status', 'done')->where('images.processed_at', '>=', $since);

        $perDay = $done()->selectRaw('DATE(images.processed_at) d, COUNT(*) n, SUM(CASE WHEN batches.user_id IS NULL THEN 1 ELSE 0 END) guests, SUM(images.bytes_in) bin, SUM(images.bytes_out) bout')
            ->groupBy('d')->get()->keyBy('d');
        $signups = User::where('created_at', '>=', $since)->selectRaw('DATE(created_at) d, COUNT(*) n')->groupBy('d')->pluck('n', 'd');

        $series = ['labels' => [], 'accounts' => [], 'guests' => [], 'mb_in' => [], 'mb_out' => [], 'signups' => []];
        for ($d = $since->copy(); $d->lte(now()); $d->addDay()) {
            $k = $d->toDateString();
            $row = $perDay[$k] ?? null;
            $series['labels'][] = $d->translatedFormat('M j');
            $series['accounts'][] = (int) ($row->n ?? 0) - (int) ($row->guests ?? 0);
            $series['guests'][] = (int) ($row->guests ?? 0);
            $series['mb_in'][] = round(($row->bin ?? 0) / 1048576, 1);
            $series['mb_out'][] = round(($row->bout ?? 0) / 1048576, 1);
            $series['signups'][] = (int) ($signups[$k] ?? 0);
        }

        $agg = $done()->selectRaw('COUNT(*) n, SUM(images.bytes_in) bin, SUM(images.bytes_out) bout, AVG(images.processed_ms) ms, SUM(CASE WHEN batches.user_id IS NULL THEN 1 ELSE 0 END) guests')->first();
        $failed = Image::where('status', 'failed')->where('updated_at', '>=', $since)->count();
        $n = (int) ($agg->n ?? 0);

        $stats = [
            'today' => Image::where('status', 'done')->where('processed_at', '>=', today())->count(),
            'period' => $n,
            'total' => Image::where('status', 'done')->count(),
            'saved' => max(0, (int) $agg->bin - (int) $agg->bout),
            'bytes_in' => (int) $agg->bin,
            'bytes_out' => (int) $agg->bout,
            'savings' => $agg->bin > 0 ? (int) round((1 - $agg->bout / $agg->bin) * 100) : 0,
            'avg_ms' => (int) round((float) $agg->ms),
            'guest_share' => $n ? (int) round($agg->guests / $n * 100) : 0,
            'fail_rate' => ($n + $failed) ? round($failed / ($n + $failed) * 100, 1) : 0,
            'failed' => $failed,
            'users' => User::count(),
            'users_new' => User::where('created_at', '>=', $since)->count(),
            'users_blocked' => User::where('status', 'blocked')->count(),
            'tayon_imports' => Image::where('source', 'tayon')->where('created_at', '>=', $since)->count(),
            'tayon_saves' => Output::whereNotNull('tayon_saved_at')->where('tayon_saved_at', '>=', $since)->count(),
            'pending' => DB::table('jobs')->count(),
        ];

        // which settings people use (submitted batches of the period)
        $usage = ['resize' => [], 'aspect' => [], 'overlays' => 0, 'sizes' => 0, 'lossless' => 0, 'target' => 0, 'adjust' => 0, 'batches' => 0];
        Batch::whereNotNull('submitted_at')->where('submitted_at', '>=', $since)->latest('submitted_at')->limit(5000)
            ->pluck('settings')->each(function ($raw) use (&$usage) {
                $s = SettingsSchema::normalize($raw);
                $usage['batches']++;
                $usage['resize'][$s['resize']['mode']] = ($usage['resize'][$s['resize']['mode']] ?? 0) + 1;
                $usage['aspect'][$s['crop']['aspect']] = ($usage['aspect'][$s['crop']['aspect']] ?? 0) + 1;
                $usage['overlays'] += $s['overlays'] ? 1 : 0;
                $usage['sizes'] += $s['sizes'] ? 1 : 0;
                $usage['lossless'] += $s['output']['lossless'] ? 1 : 0;
                $usage['target'] += $s['output']['target_kb'] ? 1 : 0;
                $usage['adjust'] += collect($s['adjust'])->filter()->isNotEmpty() ? 1 : 0;
            });
        arsort($usage['resize']);
        arsort($usage['aspect']);
        $usage['custom'] = Image::whereNotNull('overrides')->where('updated_at', '>=', $since)->count();

        $sources = Image::where('created_at', '>=', $since)->selectRaw('source, COUNT(*) n')->groupBy('source')->pluck('n', 'source');

        $topUsers = User::query()
            ->select('users.id', 'users.name', 'users.email')
            ->join('batches', 'batches.user_id', '=', 'users.id')
            ->join('images', 'images.batch_id', '=', 'batches.id')
            ->where('images.status', 'done')->where('images.processed_at', '>=', $since)
            ->selectRaw('COUNT(images.id) images_count, SUM(images.bytes_in) - SUM(images.bytes_out) saved')
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('images_count')->limit(8)->get();

        $recent = Batch::with('user:id,name,email')->whereNotNull('submitted_at')->latest('submitted_at')->limit(8)->get();

        return view('livewire.admin.dashboard', compact('stats', 'series', 'usage', 'sources', 'topUsers', 'recent', 'days'))
            ->title(__('Dashboard'));
    }
}
