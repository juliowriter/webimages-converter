@php
    $fmt = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1).' MB' : max(0, round($b / 1024)).' KB';
@endphp
<div>
    <div class="wi-page-head">
        <div>
            <a href="{{ route('admin.batches') }}" class="wi-hint"><i class="mdi mdi-arrow-left"></i> {{ __('All batches') }}</a>
            <h1 class="wi-title mt-1">{{ __('Batch of :date', ['date' => $b->created_at->translatedFormat('M j, Y H:i')]) }}</h1>
            <p class="wi-subtitle">
                @if ($b->user)<a href="{{ route('admin.users.show', $b->user) }}">{{ $b->user->name }}</a> ({{ $b->user->email }})@else{{ __('Guest') }}@endif
                · {{ $b->ip }} · {{ $b->status }} · {{ $b->isPurged() ? __('files deleted :when', ['when' => $b->purged_at->diffForHumans()]) : ($b->expires_at ? __('files deleted :when', ['when' => $b->expires_at->diffForHumans()]) : '') }}
            </p>
        </div>
        <div class="d-flex flex-wrap" style="gap:.5rem">
            @unless ($b->isPurged())<a href="{{ route('batches.show', $b->uuid) }}" class="btn btn-light"><i class="mdi mdi-open-in-new"></i> {{ __('Open as owner') }}</a>@endunless
            <button type="button" class="btn btn-danger" wire:click="deleteBatch" wire:confirm="{{ __('Delete this batch and its files?') }}"><i class="mdi mdi-delete-outline"></i> {{ __('Delete') }}</button>
        </div>
    </div>
    <div class="wi-card wi-card--tight"><strong>{{ __('Settings') }}:</strong> <span class="wi-muted">{{ implode(' · ', $summary) }}</span></div>
    <div class="wi-card">
        <div class="wi-table-wrap">
            <table class="wi-table">
                <thead><tr><th>#</th><th>{{ __('File') }}</th><th>{{ __('Source') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Original') }}</th><th class="text-right">WebP</th><th class="text-right">{{ __('Time') }}</th></tr></thead>
                <tbody>
                @foreach ($b->images as $i)
                    @php $m = $i->outputs->firstWhere('is_main', true); @endphp
                    <tr>
                        <td>{{ $i->position }}</td>
                        <td>{{ $i->original_name }} @if ($i->overrides)<span class="wi-pill wi-pill--muted">{{ __('Custom') }}</span>@endif
                            @if ($i->error)<div class="text-danger wi-hint">{{ $i->error }}</div>@endif</td>
                        <td>{{ $i->source }}</td>
                        <td>{{ $i->status }}</td>
                        <td class="text-right text-nowrap">{{ $i->width }}×{{ $i->height }} · {{ $fmt($i->bytes_in) }}</td>
                        <td class="text-right text-nowrap">@if ($m){{ $m->width }}×{{ $m->height }} · {{ $fmt($m->bytes) }} @if ($i->outputs->count() > 1)<span class="wi-hint">+{{ $i->outputs->count() - 1 }}</span>@endif @else — @endif</td>
                        <td class="text-right">{{ $i->processed_ms ? number_format($i->processed_ms / 1000, 1).' s' : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
