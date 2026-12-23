@php
    $fmt = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1).' MB' : max(0, round($b / 1024)).' KB';
    $statusLabels = ['draft' => __('Not converted'), 'queued' => __('Waiting'), 'processing' => __('Converting'), 'done' => __('Done'), 'partial' => __('Partly done'), 'failed' => __('Failed')];
@endphp
<div>
    <div class="wi-page-head">
        <div><h1 class="wi-title">{{ __('All batches') }}</h1><p class="wi-subtitle">{{ __('Every batch from accounts and guests. Files disappear when they expire; the rows stay for statistics.') }}</p></div>
        <div class="d-flex flex-wrap" style="gap:.5rem">
            <div class="wi-seg">
                @foreach (['all' => __('All'), 'accounts' => __('Accounts'), 'guests' => __('Guests')] as $k => $l)
                    <button type="button" class="{{ $owner === $k ? 'is-active' : '' }}" wire:click="$set('owner', '{{ $k }}')">{{ $l }}</button>
                @endforeach
            </div>
            <select class="custom-select custom-select-sm" style="width:auto" wire:model.live="status">
                <option value="">{{ __('Any status') }}</option>
                @foreach ($statusLabels as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
        </div>
    </div>
    <div class="wi-card">
        <div class="wi-table-wrap">
            <table class="wi-table">
                <thead><tr><th>{{ __('Created') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Images') }}</th><th class="text-right">{{ __('Size') }}</th><th>{{ __('Files') }}</th><th>IP</th></tr></thead>
                <tbody>
                @forelse ($rows as $b)
                    <tr>
                        <td class="text-nowrap"><a href="{{ route('admin.batches.show', $b) }}">{{ $b->created_at->translatedFormat('M j, Y H:i') }}</a></td>
                        <td>@if ($b->user)<a href="{{ route('admin.users.show', $b->user) }}">{{ $b->user->name }}</a>@else<span class="wi-pill wi-pill--muted">{{ __('Guest') }}</span>@endif</td>
                        <td>{{ $statusLabels[$b->status] ?? $b->status }}</td>
                        <td class="text-right">{{ $b->file_count }}</td>
                        <td class="text-right text-nowrap">{{ $fmt($b->bytes_in) }} → {{ $fmt($b->bytes_out) }}</td>
                        <td>{{ $b->isPurged() ? __('Deleted') : ($b->expires_at ? $b->expires_at->diffForHumans() : '—') }}</td>
                        <td class="wi-hint">{{ $b->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center wi-muted py-4">{{ __('No batches yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $rows->links() }}</div>
    </div>
</div>
