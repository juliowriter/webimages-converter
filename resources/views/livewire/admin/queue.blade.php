<div wire:poll.10s>
    <div class="wi-page-head">
        <div><h1 class="wi-title">{{ __('Queue') }}</h1><p class="wi-subtitle">{{ __('Conversions run in the background worker (supervisor program webimage-queue).') }}</p></div>
    </div>

    <div class="wi-stats">
        @foreach (['previews' => __('Previews and Tayon imports'), 'images' => __('Conversions'), 'default' => __('Saving to Tayon')] as $q => $label)
            @php $row = $pending->firstWhere('queue', $q); @endphp
            <div class="wi-stat"><div class="wi-stat-label">{{ $label }}</div><div class="wi-stat-value">{{ (int) ($row->n ?? 0) }}</div>
                <div class="wi-stat-foot">@if ($row){{ __(':r running · oldest :t', ['r' => (int) $row->running, 't' => \Illuminate\Support\Carbon::createFromTimestamp($row->oldest)->diffForHumans()]) }}@else{{ __('idle') }}@endif</div></div>
        @endforeach
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Failed jobs') }}</div><div class="wi-stat-value">{{ $failedTotal }}</div><div class="wi-stat-foot">{{ __(':n images stuck for 15+ min', ['n' => $stuck]) }}</div></div>
    </div>

    @if ($stuck)
        <div class="alert alert-warning"><i class="mdi mdi-alert-outline"></i> {{ __('Some images have been waiting for more than 15 minutes. Check that the worker is running: supervisorctl status webimage-queue:*') }}</div>
    @endif

    <div class="row">
        <div class="col-xl-7">
            <div class="wi-card">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="wi-card-title mb-0">{{ __('Failed jobs') }}</h5>
                    @if ($failedTotal)<button type="button" class="btn btn-sm btn-outline-danger" wire:click="flush" wire:confirm="{{ __('Delete all failed jobs?') }}">{{ __('Clear all') }}</button>@endif
                </div>
                <div class="wi-table-wrap">
                    <table class="wi-table">
                        <thead><tr><th>{{ __('When') }}</th><th>{{ __('Job') }}</th><th>{{ __('Error') }}</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($failed as $j)
                            <tr>
                                <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($j->failed_at)->diffForHumans() }}</td>
                                <td>{{ $j->name }}<div class="wi-hint">{{ $j->queue }}</div></td>
                                <td class="wi-hint" style="max-width:380px">{{ $j->error }}</td>
                                <td class="text-right text-nowrap">
                                    <button type="button" class="btn btn-sm btn-light" wire:click="retry('{{ $j->uuid }}')">{{ __('Retry') }}</button>
                                    <button type="button" class="btn btn-sm btn-light" wire:click="forget('{{ $j->uuid }}')"><i class="mdi mdi-close"></i></button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center wi-muted py-4">{{ __('No failed jobs.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('Latest image errors') }}</h5>
                @forelse ($recentErrors as $i)
                    <div class="py-2" style="border-top:1px solid var(--wi-border)">
                        <a href="{{ route('admin.batches.show', $i->batch_id) }}">{{ \Illuminate\Support\Str::limit($i->original_name, 40) }}</a> <span class="wi-hint">{{ $i->updated_at->diffForHumans() }}</span>
                        <div class="text-danger wi-hint">{{ $i->error }}</div>
                    </div>
                @empty
                    <p class="wi-hint mb-0">{{ __('No errors.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
