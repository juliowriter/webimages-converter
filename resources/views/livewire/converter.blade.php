@php
    use App\Services\SettingsSchema;
    use Illuminate\Support\Number;
    $fmt = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1).' MB' : max(1, round($b / 1024)).' KB';
    $locked = $batch && $batch->isBusy();
    $purged = $batch && $batch->isPurged();
    $r = $norm['resize'];
    $statusLabels = [
        'importing' => __('Importing from Tayon…'), 'pending' => __('Ready'), 'queued' => __('Waiting…'),
        'processing' => __('Converting…'), 'done' => __('Done'), 'failed' => __('Failed'),
    ];
    $firstEditable = $images->first(fn ($i) => $i->hasPreview() && $i->status !== 'failed');
    $editorData = function ($img) use ($norm) {
        $eff = $img->effectiveSettings($norm);

        return [
            'uuid' => $img->uuid,
            'name' => $img->original_name,
            'preview' => route('images.preview', $img->uuid),
            'width' => $img->width,
            'height' => $img->height,
            'crop' => $eff['crop'],
            'adjust' => $eff['adjust'],
            'overlays' => $eff['overlays'],
            'custom' => (bool) $img->overrides,
        ];
    };
@endphp
<div class="wi-conv" x-data="wiConverter({
        maxFiles: {{ $limits['max_files'] }},
        maxBytes: {{ $limits['max_mb'] * 1048576 }},
        count: {{ $images->count() }},
        locked: @js($locked),
        needsHuman: @js($needsHuman),
        siteKey: @js(\App\Services\Security\Turnstile::enabled() ? \App\Services\Security\Turnstile::siteKey() : null),
        texts: {
            type: @js(__('Only JPG, PNG and WebP images are supported.')),
            size: @js(__('is larger than :mb MB.', ['mb' => $limits['max_mb']])),
            many: @js(__('A batch can have up to :n images.', ['n' => $limits['max_files']])),
            failed: @js(__('The upload failed. Please try again.')),
            humanLoad: @js(__('The human check could not load. Reload the page, or try another browser or network.')),
            copied: @js(__('Copied')),
        }
    })"
    x-on:dragover.window.prevent x-on:drop.window.prevent
    @if ($busy) wire:poll.2s @endif>

    @if ($hero)
        <header class="wi-hero">
            <div class="wi-hero-icon"><i class="mdi mdi-image-edit-outline"></i></div>
            <div>
                <h1 class="wi-title">{{ trans('marketing.home.h1') }}</h1>
                <p class="wi-subtitle">{{ trans('marketing.home.lead') }}</p>
            </div>
        </header>
    @endif

    @if ($purged)
        <div class="alert alert-warning"><i class="mdi mdi-timer-off"></i> {{ __('The files of this batch expired and were deleted. The settings are kept: start a new batch to use them again.') }}
            <button type="button" class="btn btn-sm btn-primary ml-2" wire:click="newBatch">{{ __('New batch') }}</button></div>
    @endif

    <div class="row">
        {{-- ============================== files ============================== --}}
        <div class="col-xl-8 col-lg-7">
            <div class="wi-card">
                <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap:.5rem">
                    <h2 class="wi-card-title mb-0" style="font-size:1.02rem">
                        <i class="mdi mdi-image-multiple text-primary"></i> {{ __('Images') }}
                        <span class="wi-muted" style="font-weight:400">{{ $images->count() }} / {{ $limits['max_files'] }}</span>
                    </h2>
                    <div class="d-flex flex-wrap" style="gap:.5rem">
                        @if (! $purged && ! $locked)
                            <button type="button" class="btn btn-sm btn-outline-primary" x-on:click="Livewire.dispatch('tayon-open', { mode: 'pick' })" @disabled($images->count() >= $limits['max_files'])>
                                <i class="mdi mdi-folder-image"></i> {{ __('From Tayon') }}
                            </button>
                        @endif
                        @if ($images->count() && ! $locked && ! $purged)
                            <button type="button" class="btn btn-sm btn-link wi-muted" wire:click="clearAll" wire:confirm="{{ __('Remove all images from this batch?') }}"><i class="mdi mdi-delete-sweep-outline"></i> {{ __('Remove all') }}</button>
                        @endif
                    </div>
                </div>

                @if (! $purged && ! $locked)
                    <label class="wi-drop {{ $images->isNotEmpty() ? 'wi-drop--compact' : '' }}" :class="{ 'is-over': over }"
                           x-on:dragenter.prevent="over = true" x-on:dragover.prevent="over = true" x-on:dragleave.prevent="over = false"
                           x-on:drop.prevent="over = false; addFiles($event.dataTransfer.files)">
                        <input type="file" class="d-none" multiple accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" x-ref="file" x-on:change="addFiles($event.target.files); $event.target.value = ''">
                        <i class="mdi mdi-cloud-upload-outline"></i>
                        <strong>{{ __('Drop JPG or PNG images here, or click to choose') }}</strong>
                        <span class="wi-hint">{{ __('Up to :n images, :mb MB each. WebP files can be re-compressed too.', ['n' => $limits['max_files'], 'mb' => $limits['max_mb']]) }}</span>
                    </label>
                @endif

                {{-- uploads in progress (browser side) --}}
                <template x-if="uploads.length">
                    <ul class="wi-uploads">
                        <template x-for="u in uploads" :key="u.id">
                            <li :class="{ 'is-error': u.error }">
                                <span class="wi-uploads-name" x-text="u.name"></span>
                                <span x-show="!u.error" class="wi-progress"><div :style="'width:' + u.progress + '%'"></div></span>
                                <span x-show="u.error" class="text-danger" x-text="u.error"></span>
                                <button type="button" x-show="u.error" x-on:click="dismiss(u.id)" aria-label="{{ __('Close') }}">&times;</button>
                            </li>
                        </template>
                    </ul>
                </template>

                @if ($notice)
                    <div class="alert alert-warning py-2 mt-3 mb-0" style="font-size:.88rem"><i class="mdi mdi-information-outline"></i> {{ $notice }}</div>
                @endif

                @if ($images->isNotEmpty())
                    <div class="wi-grid mt-3">
                        @foreach ($images as $img)
                            @php
                                $main = $img->mainOutput();
                                $extra = $img->outputs->where('is_main', false);
                                $snippet = $main ? view('partials.picture-snippet', ['image' => $img, 'main' => $main, 'extra' => $extra])->render() : null;
                            @endphp
                            <div class="wi-file wi-file--{{ $img->status }}" wire:key="img-{{ $img->uuid }}">
                                <div class="wi-file-thumb">
                                    @if ($main && $main->exists())
                                        <img src="{{ $main->url() }}?v={{ $main->id }}" alt="" loading="lazy">
                                    @elseif ($img->hasPreview())
                                        <img src="{{ route('images.preview', $img->uuid) }}" alt="" loading="lazy">
                                    @elseif ($img->status === 'failed')
                                        <i class="mdi mdi-image-broken-variant"></i>
                                    @elseif ($purged)
                                        <i class="mdi mdi-timer-off" title="{{ __('Deleted') }}"></i>
                                    @else
                                        <i class="mdi mdi-loading mdi-spin"></i>
                                    @endif
                                    @if (in_array($img->status, ['queued', 'processing'], true))
                                        <div class="wi-file-busy"><i class="mdi mdi-loading mdi-spin"></i> {{ $statusLabels[$img->status] }}</div>
                                    @endif
                                    @if ($img->overrides)
                                        <span class="wi-file-badge" title="{{ __('This image has its own crop, adjustments or overlays') }}"><i class="mdi mdi-tune"></i> {{ __('Custom') }}</span>
                                    @endif
                                    @if ($img->source === 'tayon')
                                        <span class="wi-file-badge wi-file-badge--left" title="{{ __('Imported from Tayon') }}"><i class="mdi mdi-folder-image"></i></span>
                                    @endif
                                </div>
                                <div class="wi-file-body">
                                    <div class="wi-file-name" title="{{ $img->original_name }}">{{ $img->original_name }}</div>
                                    <div class="wi-hint">
                                        @if ($img->width){{ $img->width }}×{{ $img->height }} · @endif{{ $img->bytes_in ? $fmt($img->bytes_in) : '' }}
                                        @if ($main)
                                            <i class="mdi mdi-arrow-right"></i> <strong class="wi-text">{{ $main->width }}×{{ $main->height }} · {{ $fmt($main->bytes) }}</strong>
                                        @endif
                                    </div>
                                    @if ($img->status === 'failed')
                                        <div class="text-danger wi-file-error">{{ $img->error ?: __('Failed') }}</div>
                                    @elseif ($img->status === 'done' && ($p = $img->savingsPercent()) !== null)
                                        <span class="wi-pill {{ $p >= 0 ? 'wi-pill--ok' : 'wi-pill--bad' }}">{{ $p >= 0 ? '−'.$p.'%' : '+'.abs($p).'%' }}</span>
                                        @if ($main->quality && $norm['output']['target_kb'] && $main->quality < $norm['output']['quality'])
                                            <span class="wi-pill wi-pill--muted" title="{{ __('Quality lowered to reach the target size') }}">Q{{ $main->quality }}</span>
                                        @endif
                                        @if ($main->tayon_saved_at)
                                            <span class="wi-pill wi-pill--muted"><i class="mdi mdi-check"></i> Tayon</span>
                                        @endif
                                    @elseif ($img->status === 'importing')
                                        <span class="wi-hint"><i class="mdi mdi-loading mdi-spin"></i> {{ $statusLabels['importing'] }}</span>
                                    @endif
                                </div>
                                <div class="wi-file-actions">
                                    @if ($main && $main->exists())
                                        <a href="{{ $main->url(true) }}" class="btn btn-sm btn-primary" title="{{ __('Download') }}"><i class="mdi mdi-download"></i> WebP</a>
                                        @if ($extra->isNotEmpty())
                                            <div class="dropdown d-inline-block">
                                                <button class="btn btn-sm btn-outline-primary dropdown-toggle" data-toggle="dropdown" type="button" title="{{ __('Other sizes') }}">{{ $extra->count() }}</button>
                                                <div class="dropdown-menu">
                                                    @foreach ($extra as $o)
                                                        <a class="dropdown-item" href="{{ $o->url(true) }}"><i class="mdi mdi-download"></i> {{ $o->width }}×{{ $o->height }} · {{ $fmt($o->bytes) }}</a>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif
                                        <button type="button" class="btn btn-sm btn-light" title="{{ __('Copy HTML') }}" x-on:click="copy(@js($snippet))"><i class="mdi mdi-code-tags"></i></button>
                                    @endif
                                    @if (! $locked && ! $purged && $img->hasPreview() && $img->status !== 'failed')
                                        <button type="button" class="btn btn-sm btn-light" title="{{ __('Edit: crop, adjust, overlays') }}" x-on:click="$dispatch('wi-edit', @js(['image' => $editorData($img), 'scope' => 'image']))"><i class="mdi mdi-crop-rotate"></i></button>
                                    @endif
                                    @if ($img->overrides && ! $locked && ! $purged)
                                        <button type="button" class="btn btn-sm btn-light" title="{{ __('Use the batch settings again') }}" wire:click="resetOverrides('{{ $img->uuid }}')"><i class="mdi mdi-restore"></i></button>
                                    @endif
                                    @if (! $locked && ! $purged)
                                        <button type="button" class="btn btn-sm btn-light" title="{{ __('Remove') }}" wire:click="removeImage('{{ $img->uuid }}')"><i class="mdi mdi-close"></i></button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @elseif (! $purged)
                    <p class="wi-hint text-center mt-3 mb-0"><i class="mdi mdi-lock-outline"></i> {{ __('Your images are processed on our server and deleted automatically after :t.', ['t' => $limits['retention'] >= 60 ? trans_choice(':count hour|:count hours', intdiv($limits['retention'], 60), ['count' => intdiv($limits['retention'], 60)]) : __(':m minutes', ['m' => $limits['retention']])]) }}</p>
                @endif
            </div>

            {{-- results bar --}}
            @if ($done->isNotEmpty() && ! $purged)
                @php
                    $in = $done->sum('bytes_in');
                    $out = $done->sum('bytes_out');
                    $saved = $in > 0 ? round((1 - $out / $in) * 100) : 0;
                @endphp
                <div class="wi-card wi-results">
                    <div>
                        <div class="wi-results-big">{{ $saved >= 0 ? '−'.$saved.'%' : '+'.abs($saved).'%' }}</div>
                        <div class="wi-hint">{{ trans_choice(':count image|:count images', $done->count(), ['count' => $done->count()]) }} · {{ $fmt($in) }} → {{ $fmt($out) }}
                            @if ($batch->expires_at) · {{ __('files deleted :when', ['when' => $batch->expires_at->diffForHumans()]) }} @endif</div>
                    </div>
                    <div class="d-flex flex-wrap" style="gap:.5rem">
                        <a href="{{ route('batches.zip', $batch->uuid) }}" class="btn btn-primary"><i class="mdi mdi-folder-zip-outline"></i> {{ __('Download all (ZIP)') }}</a>
                        <button type="button" class="btn btn-outline-primary" x-on:click="Livewire.dispatch('tayon-open', { mode: 'save', batch: '{{ $batch->uuid }}' })"><i class="mdi mdi-cloud-upload-outline"></i> {{ __('Save to Tayon') }}</button>
                        <button type="button" class="btn btn-light" wire:click="newBatch"><i class="mdi mdi-plus"></i> {{ __('New batch') }}</button>
                    </div>
                </div>
            @endif

            @if ($hero)
                @include('partials.promo', ['promoKey' => 'home'])
            @endif
        </div>

        {{-- ============================== settings ============================== --}}
        <div class="col-xl-4 col-lg-5">
            <div class="wi-card wi-settings">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="wi-card-title mb-0" style="font-size:1.02rem"><i class="mdi mdi-tune-vertical text-primary"></i> {{ __('Settings') }}</h2>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button" data-toggle="dropdown" @disabled($locked)><i class="mdi mdi-star-outline"></i> {{ __('Presets') }}</button>
                        <div class="dropdown-menu dropdown-menu-right wi-presets">
                            @foreach ($presets as $key => $p)
                                <button type="button" class="dropdown-item" wire:click="applyPreset('{{ $key }}')">
                                    <i class="mdi {{ $p['icon'] }}"></i> <span><strong>{{ $p['label'] }}</strong><small>{{ $p['hint'] }}</small></span>
                                </button>
                            @endforeach
                            @if ($userPresets->isNotEmpty())
                                <div class="dropdown-divider"></div>
                                <h6 class="dropdown-header">{{ __('My presets') }}</h6>
                                @foreach ($userPresets as $p)
                                    <div class="d-flex align-items-center">
                                        <button type="button" class="dropdown-item" wire:click="applyPreset('u:{{ $p->id }}')"><i class="mdi mdi-star"></i> <span><strong>{{ $p->name }}</strong></span></button>
                                        <button type="button" class="btn btn-sm btn-link wi-muted" wire:click="deletePreset({{ $p->id }})" wire:confirm="{{ __('Delete this preset?') }}" title="{{ __('Delete') }}"><i class="mdi mdi-delete-outline"></i></button>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>

                <fieldset @disabled($locked || $purged)>
                    {{-- resize --}}
                    <div class="wi-set">
                        <label class="wi-set-label"><i class="mdi mdi-resize"></i> {{ __('Resize') }}</label>
                        <select class="custom-select custom-select-sm" wire:model.live="settings.resize.mode">
                            <option value="none">{{ __('Keep original size') }}</option>
                            <option value="width">{{ __('Set width') }}</option>
                            <option value="height">{{ __('Set height') }}</option>
                            <option value="fit">{{ __('Fit inside a box (keep proportions)') }}</option>
                            <option value="fill">{{ __('Fill a box (crop the excess)') }}</option>
                            <option value="exact">{{ __('Exact size (may stretch)') }}</option>
                            <option value="percent">{{ __('Scale by percentage') }}</option>
                        </select>
                        @php $m = $settings['resize']['mode'] ?? 'none'; @endphp
                        @if (in_array($m, ['width', 'fit', 'fill', 'exact', 'height'], true))
                            <div class="form-row mt-2">
                                @if ($m !== 'height')
                                    <div class="col"><div class="input-group input-group-sm"><div class="input-group-prepend"><span class="input-group-text">W</span></div>
                                        <input type="number" min="1" max="{{ config('webimage.max_output_side') }}" class="form-control" wire:model.live.debounce.500ms="settings.resize.width" placeholder="1920"><div class="input-group-append"><span class="input-group-text">px</span></div></div></div>
                                @endif
                                @if ($m !== 'width')
                                    <div class="col"><div class="input-group input-group-sm"><div class="input-group-prepend"><span class="input-group-text">H</span></div>
                                        <input type="number" min="1" max="{{ config('webimage.max_output_side') }}" class="form-control" wire:model.live.debounce.500ms="settings.resize.height" placeholder="1080"><div class="input-group-append"><span class="input-group-text">px</span></div></div></div>
                                @endif
                            </div>
                        @elseif ($m === 'percent')
                            <div class="input-group input-group-sm mt-2" style="max-width:160px"><input type="number" min="1" max="400" class="form-control" wire:model.live.debounce.500ms="settings.resize.percent"><div class="input-group-append"><span class="input-group-text">%</span></div></div>
                        @endif
                        @if ($m !== 'none' && $m !== 'exact')
                            <div class="custom-control custom-checkbox mt-2">
                                <input type="checkbox" class="custom-control-input" id="up" wire:model.live="settings.resize.upscale">
                                <label class="custom-control-label wi-hint" for="up">{{ __('Allow enlarging small images') }}</label>
                            </div>
                        @endif
                        @if ($m === 'fit' && ($settings['resize']['width'] ?? null) && ($settings['resize']['height'] ?? null))
                            <div class="mt-2">
                                <label class="wi-hint mb-1">{{ __('Empty space around the image') }}</label>
                                <div class="d-flex align-items-center" style="gap:.5rem">
                                    <select class="custom-select custom-select-sm" wire:model.live="settings.background.mode">
                                        <option value="none">{{ __('None: output keeps the image proportions') }}</option>
                                        <option value="color">{{ __('Fill with a colour') }}</option>
                                        <option value="blur">{{ __('Fill with a blurred copy') }}</option>
                                    </select>
                                    @if (($settings['background']['mode'] ?? 'none') === 'color')
                                        <input type="color" class="wi-color" wire:model.live.debounce.300ms="settings.background.color">
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- crop --}}
                    <div class="wi-set">
                        <label class="wi-set-label"><i class="mdi mdi-crop"></i> {{ __('Crop') }}</label>
                        <select class="custom-select custom-select-sm" wire:model.live="settings.crop.aspect">
                            @foreach ($aspects as $k => $a)
                                @continue($k === 'free')
                                <option value="{{ $k }}">{{ $k === 'original' ? __('No crop') : __($a[2]) }}</option>
                            @endforeach
                        </select>
                        <div class="wi-hint mt-1">{{ __('Crops from the centre. Use the editor (:icon) on an image to choose the exact area.', ['icon' => '✂']) }}</div>
                    </div>

                    {{-- quality --}}
                    <div class="wi-set">
                        <label class="wi-set-label d-flex justify-content-between"><span><i class="mdi mdi-tune"></i> {{ __('Quality') }}</span>
                            <span class="wi-muted">{{ ($settings['output']['lossless'] ?? false) ? __('Lossless') : ($settings['output']['quality'] ?? 80) }}</span></label>
                        <input type="range" class="custom-range" min="1" max="100" wire:model.live.debounce.250ms="settings.output.quality" @disabled($settings['output']['lossless'] ?? false)>
                        <div class="d-flex justify-content-between wi-hint" style="margin-top:-4px"><span>{{ __('Smaller file') }}</span><span>{{ __('Better quality') }}</span></div>
                        <div class="custom-control custom-switch mt-2">
                            <input type="checkbox" class="custom-control-input" id="lossless" wire:model.live="settings.output.lossless">
                            <label class="custom-control-label" for="lossless">{{ __('Lossless') }} <span class="wi-hint">({{ __('logos, screenshots') }})</span></label>
                        </div>
                        <div class="custom-control custom-switch mt-1">
                            <input type="checkbox" class="custom-control-input" id="strip" wire:model.live="settings.output.strip">
                            <label class="custom-control-label" for="strip">{{ __('Remove metadata') }} <span class="wi-hint">(EXIF, GPS)</span></label>
                        </div>
                        @unless ($settings['output']['lossless'] ?? false)
                            <div class="d-flex align-items-center mt-2" style="gap:.5rem">
                                <label class="wi-hint mb-0" for="tkb">{{ __('Max file size') }}</label>
                                <div class="input-group input-group-sm" style="max-width:140px"><input id="tkb" type="number" min="5" class="form-control" placeholder="{{ __('any') }}" wire:model.live.debounce.500ms="settings.output.target_kb"><div class="input-group-append"><span class="input-group-text">KB</span></div></div>
                            </div>
                        @endunless
                    </div>

                    {{-- sizes --}}
                    <div class="wi-set">
                        <label class="wi-set-label"><i class="mdi mdi-monitor-cellphone"></i> {{ __('Extra sizes (srcset)') }}</label>
                        <div class="wi-chips">
                            @foreach ($sizeChoices as $w)
                                <button type="button" class="wi-chip {{ in_array($w, $norm['sizes'], true) ? 'is-active' : '' }}" wire:click="toggleSize({{ $w }})">{{ $w }}</button>
                            @endforeach
                        </div>
                        <div class="wi-hint mt-1">{{ __('Also creates smaller copies at these widths for responsive images. Wider than the image are skipped.') }}</div>
                    </div>

                    {{-- effects --}}
                    <div class="wi-set">
                        <label class="wi-set-label"><i class="mdi mdi-layers-outline"></i> {{ __('Overlays and adjustments') }}</label>
                        <div class="wi-hint mb-2">
                            @if ($norm['overlays'])
                                {{ trans_choice(':count overlay on every image|:count overlays on every image', count($norm['overlays']), ['count' => count($norm['overlays'])]) }}.
                            @else
                                {{ __('Darken the image or part of it so text reads well, plus brightness, contrast, blur and more.') }}
                            @endif
                        </div>
                        <div class="d-flex flex-wrap" style="gap:.5rem">
                            @if ($firstEditable)
                                <button type="button" class="btn btn-sm btn-outline-primary" x-on:click="$dispatch('wi-edit', @js(['image' => array_merge($editorData($firstEditable), ['crop' => ['aspect' => $norm['crop']['aspect'], 'rect' => null], 'adjust' => $norm['adjust'], 'overlays' => $norm['overlays']]), 'scope' => 'all']))">
                                    <i class="mdi mdi-palette-outline"></i> {{ __('Edit for all images') }}
                                </button>
                            @else
                                <span class="wi-hint"><i class="mdi mdi-information-outline"></i> {{ __('Add an image to edit visually.') }}</span>
                            @endif
                            @if ($norm['overlays'] || array_filter($norm['adjust']))
                                <button type="button" class="btn btn-sm btn-link wi-muted" wire:click="clearEffects">{{ __('Clear') }}</button>
                            @endif
                        </div>
                    </div>

                    {{-- naming --}}
                    <div class="wi-set">
                        <label class="wi-set-label"><i class="mdi mdi-rename-box"></i> {{ __('File names') }}</label>
                        <select class="custom-select custom-select-sm" wire:model.live="settings.naming.mode">
                            <option value="slug">{{ __('SEO-friendly (my-photo.webp)') }}</option>
                            <option value="original">{{ __('Keep the original name') }}</option>
                            <option value="custom">{{ __('Custom name') }}</option>
                        </select>
                        @if (($settings['naming']['mode'] ?? 'slug') === 'custom')
                            <input type="text" class="form-control form-control-sm mt-2" maxlength="80" wire:model.live.debounce.500ms="settings.naming.custom" placeholder="{{ __('e.g. summer-sale-banner') }}">
                            <div class="wi-hint mt-1">{{ __('Several images get -1, -2… at the end.') }}</div>
                        @endif
                    </div>
                </fieldset>

                {{-- convert --}}
                <div class="wi-convert">
                    {{-- the label says what Convert will do: only new images and images whose settings changed are converted --}}
                    @php $todoCount = $work['new'] + $work['changed']; $upToDate = $done->isNotEmpty() && $todoCount === 0; @endphp
                    <button type="button" class="btn btn-primary btn-block btn-lg" wire:click="convert" wire:loading.attr="disabled" @disabled($locked || $purged || ! $images->count() || $upToDate)>
                        <span wire:loading.remove wire:target="convert">
                            @if ($locked)<i class="mdi mdi-loading mdi-spin"></i> {{ __('Converting…') }}
                            @elseif ($upToDate)<i class="mdi mdi-check-all"></i> {{ __('All images converted') }}
                            @elseif ($done->isEmpty())<i class="mdi mdi-image-edit"></i> {{ __('Convert to WebP') }}
                            @elseif ($work['changed'] === 0)<i class="mdi mdi-plus-circle"></i> {{ trans_choice('{1} Convert 1 new image|[2,*] Convert :count new images', $work['new']) }}
                            @elseif ($work['new'] === 0)<i class="mdi mdi-refresh"></i> {{ trans_choice('{1} Apply the new settings to 1 image|[2,*] Apply the new settings to :count images', $work['changed']) }}
                            @else<i class="mdi mdi-refresh"></i> {{ trans_choice('{1} Convert 1 image|[2,*] Convert :count images', $todoCount) }}@endif
                        </span>
                        <span wire:loading wire:target="convert"><i class="mdi mdi-loading mdi-spin"></i></span>
                    </button>
                    @if (! $locked && ! $purged && $done->isNotEmpty())
                        <div class="wi-hint text-center mt-2">
                            @if ($upToDate){{ __('Add images or change a setting to convert again.') }}
                            @elseif ($work['new'] && $work['changed']){{ __(':new new, :changed with changed settings. Images already converted with these settings are skipped.', ['new' => $work['new'], 'changed' => $work['changed']]) }}
                            @else{{ __('Images already converted with these settings are skipped.') }}@endif
                        </div>
                    @endif
                    <div class="wi-hint text-center mt-2">
                        @if ($limits['per_hour'] === null)
                            <i class="mdi mdi-infinity"></i> {{ __('No hourly limit: your Tayon account is connected.') }}
                        @else
                            {{ __(':r of :n images left this hour.', ['r' => $limits['remaining'], 'n' => $limits['per_hour']]) }}
                            @guest <a href="{{ route('register') }}">{{ __('Get :n with a free account', ['n' => config('webimage.limits.user.per_hour')]) }}</a>@endguest
                            @auth <a href="#" x-on:click.prevent="Livewire.dispatch('tayon-open', { mode: 'pick' })">{{ __('Connect Tayon for no limit') }}</a>@endauth
                        @endif
                    </div>
                </div>

                @auth
                    <form class="wi-set mt-3 mb-0" wire:submit="savePreset">
                        <label class="wi-set-label"><i class="mdi mdi-star-outline"></i> {{ __('Save these settings as a preset') }}</label>
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control @error('presetName') is-invalid @enderror" wire:model="presetName" maxlength="80" placeholder="{{ __('e.g. Blog hero') }}">
                            <div class="input-group-append"><button class="btn btn-outline-primary" type="submit">{{ __('Save') }}</button></div>
                            @error('presetName')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </form>
                @endauth
            </div>
        </div>
    </div>

    {{-- guest human check (Cloudflare Turnstile), shown before the first upload of the session --}}
    <div class="wi-modal" x-show="humanOpen" x-cloak wire:ignore>
        <div class="wi-modal-dialog" style="width:min(400px,100%)">
            <header class="wi-modal-head"><strong><i class="mdi mdi-shield-check text-primary"></i> {{ __('Quick check') }}</strong>
                <button type="button" class="wi-modal-close" x-on:click="cancelHuman()" aria-label="{{ __('Close') }}"><i class="mdi mdi-close"></i></button></header>
            <div class="wi-modal-body text-center">
                <p class="wi-muted">{{ __('Confirm you are human to start converting. This keeps the tool free and fast for everyone.') }}</p>
                <div x-ref="human" class="d-flex justify-content-center" style="min-height:70px"></div>
                <p class="text-danger mt-2 mb-0" x-show="humanError" x-text="humanError"></p>
            </div>
        </div>
    </div>

    @include('partials.editor')
    <livewire:tayon-panel :batch-uuid="$batchUuid" />

    @assets
        <link href="{{ asset('plugins/cropperjs/cropper.min.css') }}" rel="stylesheet">
        <script src="{{ asset('plugins/cropperjs/cropper.min.js') }}"></script>
        <script src="{{ asset('js/webimage.js') }}?v={{ config('app.asset_version') }}"></script>
    @endassets
</div>
