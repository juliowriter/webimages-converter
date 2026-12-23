@php
    $fmt = fn ($b) => $b >= 1073741824 ? number_format($b / 1073741824, 2).' GB' : ($b >= 1048576 ? number_format($b / 1048576, 1).' MB' : max(0, round($b / 1024)).' KB');
    $resizeLabels = ['none' => __('Original size'), 'width' => __('Width'), 'height' => __('Height'), 'fit' => __('Fit in box'), 'fill' => __('Fill box'), 'exact' => __('Exact'), 'percent' => __('Percentage')];
    $aspects = \App\Services\SettingsSchema::ASPECTS;
    $nb = max(1, $usage['batches']);
    $srcTotal = max(1, array_sum($sources->all()));
    $statusLabels = ['draft' => __('Not converted'), 'queued' => __('Waiting'), 'processing' => __('Converting'), 'done' => __('Done'), 'partial' => __('Partly done'), 'failed' => __('Failed')];
@endphp
<div>
    <div class="wi-page-head">
        <div>
            <h1 class="wi-title">{{ __('Dashboard') }}</h1>
            <p class="wi-subtitle">{{ __('Activity across all users and guests.') }}</p>
        </div>
        <div class="wi-seg">
            @foreach ([7, 30, 90] as $d)
                <button type="button" class="{{ $days === $d ? 'is-active' : '' }}" wire:click="$set('days', {{ $d }})">{{ __(':n days', ['n' => $d]) }}</button>
            @endforeach
        </div>
    </div>

    <div class="wi-stats">
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Images today') }}</div><div class="wi-stat-value">{{ number_format($stats['today']) }}</div><div class="wi-stat-foot">{{ __(':n in the period', ['n' => number_format($stats['period'])]) }}</div></div>
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Total converted') }}</div><div class="wi-stat-value">{{ number_format($stats['total']) }}</div><div class="wi-stat-foot">{{ __(':p% by guests in the period', ['p' => $stats['guest_share']]) }}</div></div>
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Data saved') }}</div><div class="wi-stat-value">{{ $fmt($stats['saved']) }}</div><div class="wi-stat-foot">{{ __('−:p% on average', ['p' => $stats['savings']]) }}</div></div>
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Accounts') }}</div><div class="wi-stat-value">{{ number_format($stats['users']) }}</div><div class="wi-stat-foot">{{ __('+:n new · :b blocked', ['n' => $stats['users_new'], 'b' => $stats['users_blocked']]) }}</div></div>
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Processing') }}</div><div class="wi-stat-value">{{ number_format($stats['avg_ms'] / 1000, 1) }} s</div>
            <div class="wi-stat-foot"><a href="{{ route('admin.queue') }}">{{ __(':f% failed · :q in queue', ['f' => $stats['fail_rate'], 'q' => $stats['pending']]) }}</a></div></div>
    </div>

    <div class="row">
        <div class="col-xl-8">
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('Images converted per day') }}</h5>
                <div wire:ignore id="chartImages" style="min-height: 300px"></div>
            </div>
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('Megabytes in and out per day') }}</h5>
                <div wire:ignore id="chartBytes" style="min-height: 240px"></div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('New accounts per day') }}</h5>
                <div wire:ignore id="chartSignups" style="min-height: 140px"></div>
            </div>
            <div class="wi-card wi-card--tight">
                <h5 class="wi-card-title">{{ __('Sources and Tayon') }}</h5>
                @foreach (['upload' => __('Uploads'), 'tayon' => __('From Tayon')] as $k => $label)
                    @php $n = (int) ($sources[$k] ?? 0); @endphp
                    <div class="mb-2">
                        <div class="d-flex justify-content-between" style="font-size:.85rem"><span>{{ $label }}</span><span class="wi-muted">{{ number_format($n) }} · {{ round($n / $srcTotal * 100) }}%</span></div>
                        <div class="wi-progress"><div style="width: {{ $n / $srcTotal * 100 }}%"></div></div>
                    </div>
                @endforeach
                <div class="wi-hint">{{ __(':n files saved to Tayon in the period', ['n' => number_format($stats['tayon_saves'])]) }}</div>
            </div>
            <div class="wi-card wi-card--tight">
                <h5 class="wi-card-title">{{ __('Features used') }} <span class="wi-hint">({{ trans_choice(':count batch|:count batches', $usage['batches'], ['count' => $usage['batches']]) }})</span></h5>
                @foreach (['overlays' => __('Overlays'), 'adjust' => __('Adjustments'), 'sizes' => __('Extra sizes (srcset)'), 'target' => __('Max file size'), 'lossless' => __('Lossless')] as $k => $label)
                    <div class="mb-2">
                        <div class="d-flex justify-content-between" style="font-size:.85rem"><span>{{ $label }}</span><span class="wi-muted">{{ round($usage[$k] / $nb * 100) }}%</span></div>
                        <div class="wi-progress"><div style="width: {{ $usage[$k] / $nb * 100 }}%"></div></div>
                    </div>
                @endforeach
                <div class="wi-hint">{{ __(':n images edited individually', ['n' => number_format($usage['custom'])]) }}</div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-4">
            <div class="wi-card wi-card--tight">
                <h5 class="wi-card-title">{{ __('Resize modes') }}</h5>
                @forelse (array_slice($usage['resize'], 0, 7, true) as $k => $n)
                    <div class="d-flex justify-content-between py-1" style="font-size:.85rem"><span>{{ $resizeLabels[$k] ?? $k }}</span><span class="wi-muted">{{ round($n / $nb * 100) }}%</span></div>
                @empty
                    <p class="wi-hint mb-0">{{ __('No activity in this period.') }}</p>
                @endforelse
                <h5 class="wi-card-title mt-3">{{ __('Crop formats') }}</h5>
                @foreach (array_slice($usage['aspect'], 0, 6, true) as $k => $n)
                    <div class="d-flex justify-content-between py-1" style="font-size:.85rem"><span>{{ $k === 'original' ? __('No crop') : ($aspects[$k][2] ?? $k) }}</span><span class="wi-muted">{{ round($n / $nb * 100) }}%</span></div>
                @endforeach
            </div>
        </div>
        <div class="col-xl-8">
            <div class="wi-card">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="wi-card-title mb-0">{{ __('Latest batches') }}</h5>
                    <a href="{{ route('admin.batches') }}" class="wi-hint">{{ __('See all') }} <i class="mdi mdi-arrow-right"></i></a>
                </div>
                <div class="wi-table-wrap">
                    <table class="wi-table">
                        <thead><tr><th>{{ __('When') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Images') }}</th><th class="text-right">{{ __('Size') }}</th></tr></thead>
                        <tbody>
                        @forelse ($recent as $b)
                            <tr>
                                <td class="text-nowrap"><a href="{{ route('admin.batches.show', $b) }}">{{ $b->submitted_at->diffForHumans() }}</a></td>
                                <td>@if ($b->user)<a href="{{ route('admin.users.show', $b->user) }}">{{ $b->user->name }}</a>@else<span class="wi-pill wi-pill--muted">{{ __('Guest') }}</span>@endif</td>
                                <td>{{ $statusLabels[$b->status] ?? $b->status }}</td>
                                <td class="text-right">{{ $b->file_count }}</td>
                                <td class="text-right text-nowrap">{{ $fmt($b->bytes_in) }} → {{ $fmt($b->bytes_out) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center wi-muted py-4">{{ __('No batches yet.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('Most active accounts') }}</h5>
                <table class="wi-table">
                    <thead><tr><th>{{ __('User') }}</th><th class="text-right">{{ __('Images') }}</th><th class="text-right">{{ __('Data saved') }}</th></tr></thead>
                    <tbody>
                    @forelse ($topUsers as $u)
                        <tr><td><a href="{{ route('admin.users.show', $u->id) }}">{{ $u->name }}</a><div class="wi-hint">{{ $u->email }}</div></td><td class="text-right">{{ number_format($u->images_count) }}</td><td class="text-right">{{ $fmt(max(0, (int) $u->saved)) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-center wi-muted py-4">{{ __('No activity in this period.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @php
        $chartData = ['series' => $series, 'labels' => ['accounts' => __('Accounts'), 'guests' => __('Guests'), 'signups' => __('New accounts'), 'in' => __('Original MB'), 'out' => __('WebP MB')]];
    @endphp
    <script id="dash-data" type="application/json">{!! json_encode($chartData, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!}</script>
</div>

@push('scripts')
<script src="{{ asset('plugins/apexcharts/apexcharts.min.js') }}"></script>
<script>
    (function () {
        var charts = [];
        function palette() {
            var dark = document.body.classList.contains('wl-dark');
            return {
                dark: dark,
                a: dark ? '#7c7ff5' : '#6366f1',
                b: dark ? '#14a5ba' : '#0e9fb5',
                c: dark ? '#9aa0b8' : '#b4b8c8',
                surface: getComputedStyle(document.body).getPropertyValue('--wi-surface').trim() || (dark ? '#171a2b' : '#ffffff'),
                text: dark ? '#9aa0b8' : '#6b6d75',
                grid: dark ? 'rgba(255,255,255,0.06)' : 'rgba(0,0,0,0.06)'
            };
        }
        function render() {
            var el = document.getElementById('dash-data');
            if (!el || typeof ApexCharts === 'undefined') return;
            var d = JSON.parse(el.textContent), p = palette();
            charts.forEach(function (c) { c.destroy(); }); charts = [];
            var base = {
                chart: { type: 'bar', stacked: true, toolbar: { show: false }, fontFamily: 'Poppins, sans-serif', background: 'transparent', animations: { enabled: false } },
                theme: { mode: p.dark ? 'dark' : 'light' },
                plotOptions: { bar: { borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last', columnWidth: '62%' } },
                stroke: { show: true, width: 2, colors: [p.surface] },
                dataLabels: { enabled: false },
                grid: { borderColor: p.grid, strokeDashArray: 0, xaxis: { lines: { show: false } } },
                xaxis: { categories: d.series.labels, tickPlacement: 'on', tickAmount: 6, labels: { style: { colors: p.text }, rotate: 0, trim: false, hideOverlappingLabels: true }, axisBorder: { show: false }, axisTicks: { show: false } },
                yaxis: { min: 0, forceNiceScale: true, labels: { style: { colors: p.text }, formatter: function (v) { return Number.isInteger(v) ? v : ''; } } },
                tooltip: { shared: true, intersect: false, theme: p.dark ? 'dark' : 'light' },
                legend: { position: 'top', horizontalAlign: 'left', labels: { colors: p.text }, markers: { radius: 3 } }
            };
            var c1 = new ApexCharts(document.getElementById('chartImages'), Object.assign({}, base, {
                series: [{ name: d.labels.accounts, data: d.series.accounts }, { name: d.labels.guests, data: d.series.guests }],
                colors: [p.a, p.b],
                chart: Object.assign({}, base.chart, { height: 300 })
            }));
            var c2 = new ApexCharts(document.getElementById('chartBytes'), Object.assign({}, base, {
                series: [{ name: d.labels.in, data: d.series.mb_in }, { name: d.labels.out, data: d.series.mb_out }],
                colors: [p.c, p.a],
                chart: Object.assign({}, base.chart, { height: 240, stacked: false }),
                yaxis: Object.assign({}, base.yaxis, { labels: { style: { colors: p.text }, formatter: function (v) { return Math.round(v * 10) / 10; } } })
            }));
            var c3 = new ApexCharts(document.getElementById('chartSignups'), Object.assign({}, base, {
                series: [{ name: d.labels.signups, data: d.series.signups }],
                colors: [p.a],
                legend: { show: false },
                chart: Object.assign({}, base.chart, { height: 160, stacked: false }),
                xaxis: Object.assign({}, base.xaxis, { labels: { show: false } })
            }));
            c1.render(); c2.render(); c3.render(); charts = [c1, c2, c3];
        }
        document.addEventListener('DOMContentLoaded', render);
        window.addEventListener('theme-changed', render);
        document.addEventListener('livewire:init', function () {
            Livewire.hook('morph.updated', function ({ el }) { if (el.id === 'dash-data') setTimeout(render, 0); });
        });
    })();
</script>
@endpush
