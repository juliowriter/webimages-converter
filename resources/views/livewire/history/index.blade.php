@php
    $fmt = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1).' MB' : max(1, round($b / 1024)).' KB';
    $statusLabels = ['draft' => __('Not converted'), 'queued' => __('Waiting'), 'processing' => __('Converting'), 'done' => __('Done'), 'partial' => __('Partly done'), 'failed' => __('Failed')];
@endphp
<div>
    <div class="wi-page-head">
        <div>
            <h1 class="wi-title">{{ __('My images') }}</h1>
            <p class="wi-subtitle">{{ __('Your batches. Files are deleted automatically :t after your last change; the history stays.', ['t' => $retention >= 60 ? trans_choice(':count hour|:count hours', intdiv($retention, 60), ['count' => intdiv($retention, 60)]) : __(':m minutes', ['m' => $retention])]) }}</p>
        </div>
        <a href="{{ \App\Support\Seo::url('home') }}" class="btn btn-primary"><i class="mdi mdi-plus"></i> {{ __('Convert images') }}</a>
    </div>

    @guest
        <div class="alert alert-info d-flex justify-content-between align-items-center flex-wrap" style="gap:.5rem">
            <span><i class="mdi mdi-information-outline"></i> {{ __('These batches belong to this browser only. Create a free account to keep files for :h hours and convert :n images per batch.', ['h' => intdiv((int) config('webimage.limits.user.retention_minutes'), 60), 'n' => config('webimage.limits.user.max_files')]) }}</span>
            <a href="{{ route('register') }}" class="btn btn-sm btn-primary">{{ __('Create free account') }}</a>
        </div>
    @endguest

    <div class="wi-card">
        <div class="wi-table-wrap">
            <table class="wi-table">
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Images') }}</th><th class="text-right">{{ __('Size') }}</th><th>{{ __('Files') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($rows as $b)
                    @php $saved = $b->bytes_in > 0 && $b->bytes_out > 0 ? (int) round((1 - $b->bytes_out / $b->bytes_in) * 100) : null; @endphp
                    <tr wire:key="b-{{ $b->uuid }}">
                        <td class="text-nowrap"><a href="{{ route('batches.show', $b->uuid) }}">{{ $b->created_at->translatedFormat('M j, Y H:i') }}</a></td>
                        <td><span class="wi-pill {{ in_array($b->status, ['done'], true) ? 'wi-pill--ok' : ($b->status === 'failed' ? 'wi-pill--bad' : 'wi-pill--muted') }}">{{ $statusLabels[$b->status] ?? $b->status }}</span></td>
                        <td class="text-right">{{ $b->done_count }} / {{ $b->file_count }}</td>
                        <td class="text-right text-nowrap">
                            @if ($b->bytes_out){{ $fmt($b->bytes_in) }} → {{ $fmt($b->bytes_out) }} @if ($saved !== null)<span class="wi-pill wi-pill--ok">−{{ $saved }}%</span>@endif
                            @else{{ $fmt($b->bytes_in) }}@endif
                        </td>
                        <td class="text-nowrap">
                            @if ($b->isPurged())
                                <span class="wi-muted"><i class="mdi mdi-timer-off"></i> {{ __('Deleted') }}</span>
                            @elseif ($b->expires_at)
                                <span class="wi-hint">{{ __('Deleted :when', ['when' => $b->expires_at->diffForHumans()]) }}</span>
                            @endif
                        </td>
                        <td class="text-right text-nowrap">
                            @if (! $b->isPurged() && $b->done_count)
                                <a href="{{ route('batches.zip', $b->uuid) }}" class="btn btn-sm btn-outline-primary"><i class="mdi mdi-folder-zip-outline"></i> ZIP</a>
                            @endif
                            <a href="{{ route('batches.show', $b->uuid) }}" class="btn btn-sm btn-light">{{ __('Open') }}</a>
                            @unless ($b->isBusy())
                                <button type="button" class="btn btn-sm btn-light" wire:click="deleteBatch('{{ $b->uuid }}')" wire:confirm="{{ __('Delete this batch and its files?') }}" title="{{ __('Delete') }}"><i class="mdi mdi-delete-outline"></i></button>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center wi-muted py-5">
                        <i class="mdi mdi-image-multiple" style="font-size: 32px"></i><br>{{ __('No images yet.') }} <a href="{{ \App\Support\Seo::url('home') }}">{{ __('Convert your first images') }}</a>
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $rows->links() }}</div>
    </div>
</div>
