@php
    $fmt = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1).' MB' : max(0, round($b / 1024)).' KB';
    $statusLabels = ['draft' => __('Not converted'), 'queued' => __('Waiting'), 'processing' => __('Converting'), 'done' => __('Done'), 'partial' => __('Partly done'), 'failed' => __('Failed')];
@endphp
<div>
    <div class="wi-page-head">
        <div>
            <a href="{{ route('admin.users') }}" class="wi-hint"><i class="mdi mdi-arrow-left"></i> {{ __('Users') }}</a>
            <h1 class="wi-title mt-1">{{ $u->name }}
                @if ($u->isBlocked())<span class="wi-pill wi-pill--bad align-middle">{{ __('Blocked') }}</span>@else<span class="wi-pill wi-pill--ok align-middle">{{ __('Active') }}</span>@endif
                @if ($u->is_admin)<span class="wi-pill align-middle">admin</span>@endif
            </h1>
            <p class="wi-subtitle">{{ $u->email }} · {{ __('Member since :date', ['date' => $u->created_at->translatedFormat('M j, Y')]) }} · {{ __('Last sign-in') }}: {{ $u->last_login_at?->diffForHumans() ?? '—' }} @if ($u->last_login_ip)({{ $u->last_login_ip }})@endif</p>
        </div>
        @if ($u->id !== auth()->id())
            <div class="d-flex flex-wrap" style="gap:.5rem">
                <button type="button" class="btn {{ $u->isBlocked() ? 'btn-outline-primary' : 'btn-outline-danger' }}" wire:click="toggleBlock" wire:confirm="{{ $u->isBlocked() ? __('Unblock this user?') : __('Block this user? They will be signed out.') }}">
                    <i class="mdi {{ $u->isBlocked() ? 'mdi-lock-open-outline' : 'mdi-block-helper' }}"></i> {{ $u->isBlocked() ? __('Unblock') : __('Block') }}</button>
                <button type="button" class="btn btn-light" wire:click="toggleAdmin" wire:confirm="{{ __('Change admin access for this user?') }}">{{ $u->is_admin ? __('Remove admin') : __('Make admin') }}</button>
                <button type="button" class="btn btn-danger" wire:click="deleteUser" wire:confirm="{{ __('Delete this user and all their batches and files? This cannot be undone.') }}"><i class="mdi mdi-delete-outline"></i> {{ __('Delete') }}</button>
            </div>
        @endif
    </div>

    <div class="wi-stats">
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Batches') }}</div><div class="wi-stat-value">{{ number_format($stats['batches']) }}</div></div>
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Images') }}</div><div class="wi-stat-value">{{ number_format($stats['images']) }}</div><div class="wi-stat-foot">{{ __(':n converted', ['n' => number_format($stats['done'])]) }}</div></div>
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Data saved') }}</div><div class="wi-stat-value">{{ $fmt(max(0, $stats['bytes_in'] - $stats['bytes_out'])) }}</div><div class="wi-stat-foot">{{ $fmt($stats['bytes_in']) }} → {{ $fmt($stats['bytes_out']) }}</div></div>
        <div class="wi-stat"><div class="wi-stat-label">{{ __('Tayon') }}</div><div class="wi-stat-value">{{ $connections ? __('Connected') : '—' }}</div><div class="wi-stat-foot">{{ trans_choice(':count preset|:count presets', $stats['presets'], ['count' => $stats['presets']]) }}</div></div>
    </div>

    <div class="row">
        <div class="col-xl-8">
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('Batches') }}</h5>
                <div class="wi-table-wrap">
                    <table class="wi-table">
                        <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Images') }}</th><th class="text-right">{{ __('Size') }}</th></tr></thead>
                        <tbody>
                        @forelse ($batches as $b)
                            <tr><td class="text-nowrap"><a href="{{ route('admin.batches.show', $b) }}">{{ $b->created_at->translatedFormat('M j, Y H:i') }}</a></td><td>{{ $statusLabels[$b->status] ?? $b->status }}</td><td class="text-right">{{ $b->file_count }}</td><td class="text-right text-nowrap">{{ $fmt($b->bytes_in) }} → {{ $fmt($b->bytes_out) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-center wi-muted py-4">{{ __('No batches yet.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            @if ($actions->isNotEmpty())
                <div class="wi-card wi-card--tight">
                    <h5 class="wi-card-title">{{ __('Admin log') }}</h5>
                    @foreach ($actions as $a)
                        <div class="wi-hint py-1">{{ $a->created_at->translatedFormat('M j, Y H:i') }} · <strong>{{ $a->action }}</strong> {{ __('by') }} {{ $a->admin?->name ?? '—' }}</div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
