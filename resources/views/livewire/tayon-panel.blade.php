<div>
    @if ($open)
        <div class="wi-modal" x-data x-on:keydown.escape.window="$wire.close()">
            <div class="wi-modal-dialog {{ $mode === 'pick' && $connected ? 'wi-modal-dialog--wide' : '' }}">
                <header class="wi-modal-head">
                    <strong>
                        <i class="mdi {{ $mode === 'save' ? 'mdi-cloud-upload-outline' : 'mdi-folder-image' }} text-primary"></i>
                        {{ $mode === 'save' ? __('Save to your Tayon media library') : __('Pick images from Tayon') }}
                    </strong>
                    <button type="button" class="wi-modal-close" wire:click="close" aria-label="{{ __('Close') }}"><i class="mdi mdi-close"></i></button>
                </header>
                <div class="wi-modal-body">
                    @if ($fake)
                        <div class="alert alert-warning py-2" style="font-size:.85rem">
                            <i class="mdi mdi-flask-outline"></i> {{ __('Demo mode: the Tayon media API is not live yet, so this uses a sample library. Any key works.') }}
                        </div>
                    @endif

                    @if (! $connected)
                        <p class="wi-muted">{!! __('Create an Integration Key in Tayon under <strong>Profile → Integration keys</strong> and paste it here. WebImage only reads and adds images in your media library.') !!}</p>
                        <p class="wi-hint"><i class="mdi mdi-infinity"></i> {{ __('With a Tayon account connected there is no hourly conversion limit.') }}</p>

                        @if ($connections->isNotEmpty())
                            <div class="mb-3">
                                <label>{{ __('Saved connections') }}</label>
                                <div>
                                    @foreach ($connections as $c)
                                        <button type="button" class="btn btn-sm btn-outline-primary mr-2 mb-2" wire:click="useConnection({{ $c->id }})">
                                            <i class="mdi mdi-link-variant"></i> {{ $c->label }} <span class="wi-muted">{{ $c->maskedToken() }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <form wire:submit="connect">
                            <div class="form-group">
                                <label for="tok">{{ __('Tayon Integration Key') }}</label>
                                <input id="tok" type="password" class="form-control @error('tokenInput') is-invalid @enderror" wire:model="tokenInput" autocomplete="off" placeholder="••••••••••••••••">
                                @error('tokenInput') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            @auth
                                <div class="form-row align-items-center">
                                    <div class="col-sm-6 mb-2">
                                        <div class="custom-control custom-switch">
                                            <input type="checkbox" class="custom-control-input" id="saveTok" wire:model.live="saveToken">
                                            <label class="custom-control-label" for="saveTok">{{ __('Save this connection (encrypted)') }}</label>
                                        </div>
                                    </div>
                                    @if ($saveToken)
                                        <div class="col-sm-6 mb-2">
                                            <input type="text" class="form-control form-control-sm" wire:model="label" maxlength="60" placeholder="{{ __('Label, e.g. My store') }}">
                                        </div>
                                    @endif
                                </div>
                            @else
                                <p class="wi-hint">{{ __('The key is kept only for this browser session. Sign in to save it.') }}</p>
                            @endauth
                            @if ($tayonError)<div class="text-danger mb-2">{{ $tayonError }}</div>@endif
                            <button class="btn btn-primary px-4" type="submit" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="connect"><i class="mdi mdi-link-variant"></i> {{ __('Connect') }}</span>
                                <span wire:loading wire:target="connect"><i class="mdi mdi-loading mdi-spin"></i> {{ __('Checking…') }}</span>
                            </button>
                        </form>
                    @else
                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap:.5rem">
                            <span class="wi-muted"><i class="mdi mdi-check-circle text-success"></i> {{ __('Connected to :name', ['name' => $accountName ?: 'Tayon']) }}</span>
                            <button type="button" class="btn btn-sm btn-link wi-muted" wire:click="disconnect"><i class="mdi mdi-link-variant-off"></i> {{ __('Disconnect') }}</button>
                        </div>
                        @if ($tayonError)<div class="alert alert-danger py-2">{{ $tayonError }}</div>@endif

                        @if ($mode === 'pick')
                            <div class="wi-picker">
                                <nav class="wi-picker-folders">
                                    <button type="button" class="{{ $folder === null ? 'is-active' : '' }}" wire:click="setFolder(null)"><i class="mdi mdi-image-multiple"></i> {{ __('All images') }}</button>
                                    @foreach ($folders as $f)
                                        <button type="button" class="{{ $folder === $f['uid'] ? 'is-active' : '' }}" wire:click="setFolder('{{ $f['uid'] }}')">
                                            <i class="mdi mdi-folder-outline"></i> {{ $f['title'] }} <span class="wi-muted">{{ $f['count'] }}</span>
                                        </button>
                                    @endforeach
                                </nav>
                                <div class="wi-picker-main">
                                    <input type="search" class="form-control form-control-sm mb-3" wire:model.live.debounce.400ms="search" placeholder="{{ __('Search by name…') }}">
                                    <div class="wi-picker-grid" wire:loading.class="opacity-50" wire:target="setFolder,goPage,search">
                                        @forelse ($items as $it)
                                            <button type="button" class="wi-pick {{ isset($selected[$it['uid']]) ? 'is-selected' : '' }}" wire:click="toggle('{{ $it['uid'] }}')" wire:key="pick-{{ $it['uid'] }}">
                                                <img src="{{ $it['thumb_url'] ?? $it['url'] }}" alt="" loading="lazy">
                                                <span class="wi-pick-check"><i class="mdi mdi-check"></i></span>
                                                <span class="wi-pick-name">{{ $it['title'] }}</span>
                                                <span class="wi-pick-meta">{{ strtoupper($it['ext']) }}@if (! empty($it['width'])) · {{ $it['width'] }}×{{ $it['height'] }}@endif</span>
                                            </button>
                                        @empty
                                            <p class="wi-hint">{{ __('No JPG, PNG or WebP images here.') }}</p>
                                        @endforelse
                                    </div>
                                    @if (($meta['last_page'] ?? 1) > 1)
                                        <div class="d-flex justify-content-center align-items-center mt-3" style="gap:.5rem">
                                            <button type="button" class="btn btn-sm btn-light" wire:click="goPage({{ $page - 1 }})" @disabled($page <= 1)><i class="mdi mdi-chevron-left"></i></button>
                                            <span class="wi-hint">{{ __('Page :p of :n', ['p' => $page, 'n' => $meta['last_page']]) }}</span>
                                            <button type="button" class="btn btn-sm btn-light" wire:click="goPage({{ $page + 1 }})" @disabled($page >= $meta['last_page'])><i class="mdi mdi-chevron-right"></i></button>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @else
                            @if ($saving || ($saveState['finished'] ?? false))
                                @php $t = max(1, $saveState['total'] ?? 1); @endphp
                                <div class="text-center py-3" @if ($saving) wire:poll.1s="pollSave" @endif>
                                    <i class="mdi {{ $saving ? 'mdi-cloud-upload-outline' : 'mdi-cloud-check' }} text-primary" style="font-size:42px"></i>
                                    <h5 class="mt-2">{{ $saving ? __('Saving to Tayon…') : __('Saved to Tayon') }}</h5>
                                    <p class="wi-muted">{{ __(':d of :t files saved', ['d' => $saveState['done'] ?? 0, 't' => $t]) }}@if (($saveState['failed'] ?? 0) > 0) · <span class="text-danger">{{ __(':n failed', ['n' => $saveState['failed']]) }}</span>@endif</p>
                                    <div class="wi-progress mx-auto" style="max-width:360px"><div style="width: {{ (($saveState['done'] ?? 0) + ($saveState['failed'] ?? 0)) / $t * 100 }}%"></div></div>
                                    @if (! empty($saveState['error']))<p class="text-danger mt-2 mb-0">{{ $saveState['error'] }}</p>@endif
                                    @if (! $saving)
                                        <button type="button" class="btn btn-primary mt-3" wire:click="close">{{ __('Done') }}</button>
                                    @endif
                                </div>
                            @elseif (! $canUpload)
                                <div class="alert alert-warning mb-0"><i class="mdi mdi-lock-outline"></i> {{ __('This Tayon key can only view the Media library. Ask the account owner for editor access, or use another key.') }}</div>
                            @else
                                <form wire:submit="save">
                                    <div class="form-group">
                                        <label for="sf">{{ __('Folder') }}</label>
                                        <select id="sf" class="custom-select" wire:model.live="saveFolder">
                                            <option value="">{{ __('New folder…') }}</option>
                                            @foreach ($folders as $f)
                                                <option value="{{ $f['uid'] }}">{{ $f['title'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @if ($saveFolder === '')
                                        <div class="form-group">
                                            <label for="nf">{{ __('New folder name') }}</label>
                                            <input id="nf" type="text" class="form-control @error('newFolder') is-invalid @enderror" maxlength="100" wire:model="newFolder">
                                            @error('newFolder')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>
                                    @endif
                                    <div class="custom-control custom-switch mb-3">
                                        <input type="checkbox" class="custom-control-input" id="allSizes" wire:model="allSizes">
                                        <label class="custom-control-label" for="allSizes">{{ __('Also save the extra sizes (srcset)') }}</label>
                                    </div>
                                    <p class="wi-hint">{{ __('Tayon accepts files of up to 8 MB.') }}</p>
                                    <button type="submit" class="btn btn-primary px-4" wire:loading.attr="disabled"><i class="mdi mdi-cloud-upload-outline"></i> {{ __('Save') }}</button>
                                </form>
                            @endif
                        @endif
                    @endif
                </div>
                @if ($connected && $mode === 'pick')
                    <footer class="wi-modal-foot">
                        <span class="wi-muted">{{ trans_choice(':count image selected|:count images selected', count($selected), ['count' => count($selected)]) }}</span>
                        <div>
                            <button type="button" class="btn btn-light" wire:click="close">{{ __('Cancel') }}</button>
                            <button type="button" class="btn btn-primary" wire:click="addSelected" @disabled(! $selected)><i class="mdi mdi-plus"></i> {{ __('Add to batch') }}</button>
                        </div>
                    </footer>
                @endif
            </div>
        </div>
    @endif
</div>
