{{-- Image editor (Alpine wiEditor in public/js/webimage.js). wire:ignore: Livewire never morphs the Cropper DOM. --}}
@php
    $aspectList = ['original' => __('No crop'), 'free' => __('Free')] + collect(\App\Services\SettingsSchema::ASPECTS)->except(['original', 'free'])->map(fn ($a) => __($a[2]))->all();
    $ovTypes = [
        'full' => __('Whole image'), 'rect' => __('Rectangle'), 'square' => __('Square'), 'rounded' => __('Rounded rectangle'),
        'circle' => __('Circle'), 'ellipse' => __('Ellipse'), 'gradient' => __('Gradient'), 'vignette' => __('Vignette'),
    ];
@endphp
<div wire:ignore>
    <div x-data="wiEditor($wire)" x-on:wi-edit.window="open($event.detail)" x-on:keydown.escape.window="isOpen && close()"
         x-show="isOpen" x-cloak class="wi-editor" role="dialog" aria-modal="true" aria-label="{{ __('Image editor') }}">
        <div class="wi-editor-dialog">
            <header class="wi-editor-head">
                <div class="wi-editor-title">
                    <i class="mdi mdi-crop-rotate text-primary"></i>
                    <strong x-text="scope === 'all' ? @js(__('Edit for all images')) : (img ? img.name : '')"></strong>
                    <span class="wi-hint" x-show="scope === 'all'">{{ __('Previewed on the first image. Crop area is centred on each image.') }}</span>
                </div>
                <div class="d-flex" style="gap:.5rem">
                    <button type="button" class="btn btn-light" x-on:click="close()">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-primary" x-on:click="save()" :disabled="saving">
                        <i class="mdi" :class="saving ? 'mdi-loading mdi-spin' : 'mdi-check'"></i>
                        <span x-text="scope === 'all' ? @js(__('Apply to all')) : @js(__('Save'))"></span>
                    </button>
                </div>
            </header>
            <div class="wi-editor-body">
                <div class="wi-editor-stage"><div class="wi-editor-canvas" x-ref="stage"><img x-ref="img" alt=""></div></div>
                <aside class="wi-editor-side">
                    <div class="wi-seg wi-seg--full mb-3">
                        <button type="button" :class="tab === 'crop' && 'is-active'" x-on:click="setTab('crop')"><i class="mdi mdi-crop"></i> {{ __('Crop') }}</button>
                        <button type="button" :class="tab === 'adjust' && 'is-active'" x-on:click="setTab('adjust')"><i class="mdi mdi-tune"></i> {{ __('Adjust') }}</button>
                        <button type="button" :class="tab === 'overlays' && 'is-active'" x-on:click="setTab('overlays')"><i class="mdi mdi-layers-outline"></i> {{ __('Overlays') }}</button>
                    </div>

                    {{-- crop --}}
                    <div x-show="tab === 'crop'">
                        <label class="wi-set-label">{{ __('Aspect ratio') }}</label>
                        <div class="wi-chips mb-2">
                            @foreach ($aspectList as $k => $label)
                                <button type="button" class="wi-chip" :class="aspect === '{{ $k }}' && 'is-active'" x-on:click="setAspect('{{ $k }}')"
                                        @if ($k === 'free') x-show="scope !== 'all'" @endif>{{ $label }}</button>
                            @endforeach
                        </div>
                        <div class="wi-hint mb-3" x-show="scope !== 'all'">{{ __('Drag the corners of the box to choose the area.') }} <span x-text="cropInfo"></span></div>
                        <label class="wi-set-label">{{ __('Rotate and flip') }}</label>
                        <div class="d-flex flex-wrap" style="gap:.4rem">
                            <button type="button" class="btn btn-sm btn-light" x-on:click="rotateBy(-90)" title="{{ __('Rotate left') }}"><i class="mdi mdi-rotate-left"></i></button>
                            <button type="button" class="btn btn-sm btn-light" x-on:click="rotateBy(90)" title="{{ __('Rotate right') }}"><i class="mdi mdi-rotate-right"></i></button>
                            <button type="button" class="btn btn-sm btn-light" :class="flipH && 'active'" x-on:click="flip('h')" title="{{ __('Flip horizontally') }}"><i class="mdi mdi-flip-horizontal"></i></button>
                            <button type="button" class="btn btn-sm btn-light" :class="flipV && 'active'" x-on:click="flip('v')" title="{{ __('Flip vertically') }}"><i class="mdi mdi-flip-vertical"></i></button>
                        </div>
                    </div>

                    {{-- adjust --}}
                    <div x-show="tab === 'adjust'" x-cloak>
                        @foreach (['brightness' => __('Brightness'), 'contrast' => __('Contrast'), 'saturation' => __('Saturation')] as $k => $label)
                            <label class="wi-set-label d-flex justify-content-between"><span>{{ $label }}</span><span class="wi-muted" x-text="adjust.{{ $k }}"></span></label>
                            <input type="range" class="custom-range mb-2" min="-100" max="100" x-model.number="adjust.{{ $k }}" x-on:input="applyFilters()">
                        @endforeach
                        <label class="wi-set-label d-flex justify-content-between"><span>{{ __('Blur') }}</span><span class="wi-muted" x-text="adjust.blur"></span></label>
                        <input type="range" class="custom-range mb-2" min="0" max="30" x-model.number="adjust.blur" x-on:input="applyFilters()">
                        <div class="custom-control custom-switch mb-3">
                            <input type="checkbox" class="custom-control-input" id="wiGray" x-model="adjust.grayscale" x-on:change="applyFilters()">
                            <label class="custom-control-label" for="wiGray">{{ __('Black and white') }}</label>
                        </div>
                        <button type="button" class="btn btn-sm btn-link wi-muted px-0" x-on:click="resetAdjust()"><i class="mdi mdi-restore"></i> {{ __('Reset adjustments') }}</button>
                    </div>

                    {{-- overlays --}}
                    <div x-show="tab === 'overlays'" x-cloak>
                        <label class="wi-set-label">{{ __('Quick overlays for text on images') }}</label>
                        <div class="wi-ov-presets mb-3">
                            @foreach ([
                                'darken' => ['mdi-brightness-4', __('Darken all')],
                                'bottom' => ['mdi-gradient', __('Bottom gradient')],
                                'top' => ['mdi-gradient mdi-rotate-180', __('Top gradient')],
                                'left' => ['mdi-gradient mdi-rotate-90', __('Side gradient')],
                                'box' => ['mdi-card-text-outline', __('Text box')],
                                'spot' => ['mdi-spotlight-beam', __('Spotlight')],
                                'vignette' => ['mdi-blur-radial', __('Vignette')],
                            ] as $k => [$icon, $label])
                                <button type="button" class="wi-ov-preset" x-on:click="addOverlay('{{ $k }}')" :disabled="overlays.length >= 5"><i class="mdi {{ $icon }}"></i><span>{{ $label }}</span></button>
                            @endforeach
                        </div>
                        <div class="d-flex align-items-center flex-wrap mb-3" style="gap:.35rem">
                            <span class="wi-hint mr-1">{{ __('Shapes') }}:</span>
                            @foreach (['rect' => 'mdi-rectangle-outline', 'square' => 'mdi-square-outline', 'rounded' => 'mdi-rectangle-outline', 'circle' => 'mdi-circle-outline', 'ellipse' => 'mdi-ellipse-outline'] as $k => $icon)
                                <button type="button" class="btn btn-sm btn-light" title="{{ $ovTypes[$k] }}" x-on:click="addOverlay('{{ $k }}')" :disabled="overlays.length >= 5"><i class="mdi {{ $icon }}" @if ($k === 'rounded') style="border-radius:6px" @endif></i></button>
                            @endforeach
                        </div>

                        <p class="wi-hint" x-show="!overlays.length">{{ __('No overlays yet. Add one above, then drag it on the image and resize it with the round handle.') }}</p>

                        <template x-for="(o, i) in overlays" :key="i">
                            <div class="wi-layer" :class="selected === i && 'is-selected'" x-on:click="selected = i; renderOverlay()">
                                <div class="d-flex align-items-center justify-content-between mb-2" style="gap:.35rem">
                                    <select class="custom-select custom-select-sm" x-model="o.type" x-on:change="renderOverlay()">
                                        @foreach ($ovTypes as $k => $label)
                                            <option value="{{ $k }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <input type="color" class="wi-color" x-model="o.color" x-on:input="renderOverlay()" title="{{ __('Colour') }}">
                                    <button type="button" class="btn btn-sm btn-light" x-on:click.stop="moveOverlay(i, -1)" :disabled="i === 0" title="{{ __('Move up') }}"><i class="mdi mdi-arrow-up"></i></button>
                                    <button type="button" class="btn btn-sm btn-light" x-on:click.stop="removeOverlay(i)" title="{{ __('Remove') }}"><i class="mdi mdi-delete-outline"></i></button>
                                </div>
                                <label class="wi-hint d-flex justify-content-between mb-0"><span>{{ __('Opacity') }}</span><span x-text="o.opacity + '%'"></span></label>
                                <input type="range" class="custom-range" min="0" max="100" x-model.number="o.opacity" x-on:input="renderOverlay()">
                                <template x-if="o.type === 'gradient'">
                                    <div class="d-flex align-items-center mt-1" style="gap:.5rem">
                                        <span class="wi-hint">{{ __('Darker towards') }}</span>
                                        <select class="custom-select custom-select-sm" x-model="o.direction" x-on:change="renderOverlay()">
                                            <option value="to-bottom">{{ __('bottom') }}</option>
                                            <option value="to-top">{{ __('top') }}</option>
                                            <option value="to-left">{{ __('left') }}</option>
                                            <option value="to-right">{{ __('right') }}</option>
                                        </select>
                                    </div>
                                </template>
                                <template x-if="!['full', 'vignette', 'gradient'].includes(o.type)">
                                    <div>
                                        <label class="wi-hint d-flex justify-content-between mb-0 mt-1"><span>{{ __('Soft edge') }}</span><span x-text="o.feather"></span></label>
                                        <input type="range" class="custom-range" min="0" max="50" x-model.number="o.feather" x-on:input="renderOverlay()">
                                        <template x-if="o.type === 'rounded'">
                                            <div>
                                                <label class="wi-hint d-flex justify-content-between mb-0 mt-1"><span>{{ __('Corner radius') }}</span><span x-text="o.radius"></span></label>
                                                <input type="range" class="custom-range" min="0" max="50" x-model.number="o.radius" x-on:input="renderOverlay()">
                                            </div>
                                        </template>
                                        <div class="custom-control custom-checkbox mt-1">
                                            <input type="checkbox" class="custom-control-input" :id="'inv' + i" x-model="o.invert" x-on:change="renderOverlay()">
                                            <label class="custom-control-label wi-hint" :for="'inv' + i">{{ __('Invert: cover everything outside the shape') }}</label>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</div>
