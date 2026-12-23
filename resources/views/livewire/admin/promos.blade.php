<div>
    <div class="wi-page-head">
        <div>
            <h1 class="wi-title">{{ __('Promo boxes') }}</h1>
            <p class="wi-subtitle">{{ __('Two quiet spots to promote Tayon. Each one shows your HTML or a single image (one file per screen size).') }}</p>
        </div>
    </div>

    @foreach (\App\Support\Promo::SLOTS as $key => $def)
        @php
            $f = $form[$key];
            $saved = $slots[$key] ?? null;
            $locales = \App\Http\Middleware\SetLocale::LOCALES;
        @endphp
        <div class="wi-card" wire:key="slot-{{ $key }}">
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap:.5rem">
                <h5 class="wi-card-title mb-0"><i class="mdi mdi-bullhorn-outline text-primary"></i> {{ __($def['label']) }}</h5>
                <div class="wi-seg">
                    @foreach (['off' => __('Off'), 'html' => 'HTML', 'image' => __('Image')] as $m => $lbl)
                        <button type="button" class="{{ $f['mode'] === $m ? 'is-active' : '' }}" wire:click="$set('form.{{ $key }}.mode', '{{ $m }}')">{{ $lbl }}</button>
                    @endforeach
                </div>
            </div>

            <div class="row">
                <div class="col-lg-7">
                    @if ($f['mode'] !== 'image')
                        <div class="wi-seg mb-2">
                            @foreach ($locales as $code => $label)
                                <button type="button" class="{{ $tab[$key] === $code ? 'is-active' : '' }}" wire:click="$set('tab.{{ $key }}', '{{ $code }}')">{{ $label }}</button>
                            @endforeach
                        </div>
                        @foreach ($locales as $code => $label)
                            <div @class(['d-none' => $tab[$key] !== $code])>
                                <textarea class="form-control wi-code" rows="10" wire:model.live.debounce.500ms="form.{{ $key }}.html.{{ $code }}" spellcheck="false" placeholder="{{ $code === 'en' ? '' : __('Empty = use the English HTML') }}"></textarea>
                                @error("form.$key.html.$code") <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                        <div class="wi-hint mt-1">{{ __('Classes you can use: wi-promo-kicker, wi-card-title, wi-muted, btn btn-sm btn-outline-primary (home); wi-promo-box, wi-promo-title, wi-promo-text, wi-promo-cta (sidebar). Icons: mdi mdi-…') }}</div>
                        <button type="button" class="btn btn-sm btn-light mt-2" wire:click="restoreDefault('{{ $key }}')" wire:confirm="{{ __('Replace the HTML in all languages with the default text?') }}"><i class="mdi mdi-restore"></i> {{ __('Restore default HTML') }}</button>
                    @else
                        @foreach ($def['breakpoints'] as $bp => $b)
                            @php $cur = $saved?->images[$bp] ?? null; @endphp
                            <div class="d-flex align-items-start mb-3 pb-3" style="gap:1rem; border-bottom:1px solid var(--wi-border)" wire:key="bp-{{ $key }}-{{ $bp }}">
                                <div style="width:120px; flex-shrink:0">
                                    @if (! empty($uploads[$key][$bp]))
                                        <img src="{{ $uploads[$key][$bp]->temporaryUrl() }}" style="width:100%; border-radius:8px" alt="">
                                    @elseif ($cur)
                                        <img src="{{ route('promo.image', $cur['file']) }}" style="width:100%; border-radius:8px" alt="">
                                    @else
                                        <div class="wi-promo-preview text-center wi-hint" style="padding:.75rem .25rem"><i class="mdi mdi-image-outline"></i><br>{{ __('No image') }}</div>
                                    @endif
                                </div>
                                <div style="min-width:0; flex:1">
                                    <div class="font-weight-bold">{{ __($b['label']) }}</div>
                                    <div class="wi-hint mb-1">{{ __('Recommended: :w × :h px (JPG, PNG, WebP or GIF, up to 1 MB).', ['w' => $b['w'], 'h' => $b['h']]) }}
                                        @if ($cur) · {{ __('Current: :w × :h px', ['w' => $cur['w'], 'h' => $cur['h']]) }} @endif</div>
                                    <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="form-control-file" wire:model="uploads.{{ $key }}.{{ $bp }}">
                                    @error("uploads.$key.$bp") <div class="text-danger small">{{ $message }}</div> @enderror
                                    @if ($cur)
                                        <button type="button" class="btn btn-sm btn-link text-danger px-0" wire:click="removeImage('{{ $key }}', '{{ $bp }}')" wire:confirm="{{ __('Remove this image?') }}"><i class="mdi mdi-delete-outline"></i> {{ __('Remove') }}</button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        @if (count($def['breakpoints']) > 1)
                            <div class="wi-hint mb-3">{{ __('Sizes without their own image use the next one you uploaded, so a single image works everywhere.') }}</div>
                        @endif
                        @error("uploads.$key") <div class="text-danger small mb-2">{{ $message }}</div> @enderror
                        <div class="form-group">
                            <label class="small font-weight-bold">{{ __('Link (opens in a new tab)') }}</label>
                            <input type="url" class="form-control form-control-sm" wire:model="form.{{ $key }}.link_url" placeholder="https://tayon.ai/">
                            @error("form.$key.link_url") <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <label class="small font-weight-bold">{{ __('Image description (alt text)') }}</label>
                        @foreach ($locales as $code => $label)
                            <div class="input-group input-group-sm mb-1">
                                <div class="input-group-prepend"><span class="input-group-text" style="width:3.2rem">{{ strtoupper(substr($code, 0, 2)) }}</span></div>
                                <input type="text" class="form-control" wire:model="form.{{ $key }}.alt.{{ $code }}" maxlength="200">
                            </div>
                        @endforeach
                    @endif
                </div>
                <div class="col-lg-5 mt-3 mt-lg-0">
                    <div class="wi-hint mb-1">{{ __('Preview') }} @if ($f['mode'] !== 'image') ({{ $locales[$tab[$key]] }}) @endif</div>
                    <div class="wi-promo-preview wi-promo-preview--{{ $key }}">
                        <div>
                            @php $p = $this->preview($key); @endphp
                            @if ($p->isVisible())
                                @include('partials.promo', ['promo' => $p, 'promoKey' => $key])
                            @else
                                <div class="wi-hint text-center py-3">{{ $f['mode'] === 'off' ? __('This box is hidden.') : __('Nothing to show yet.') }}</div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex align-items-center mt-3" style="gap:.75rem">
                <button type="button" class="btn btn-gradient-primary btn-sm" wire:click="save('{{ $key }}')" wire:loading.attr="disabled" wire:target="save('{{ $key }}'), uploads">{{ __('Save') }}</button>
                @if (session("saved.$key"))<span class="text-success small"><i class="mdi mdi-check"></i> {{ __('Saved') }}</span>@endif
                @if ($saved?->updated_at)<span class="wi-hint">{{ __('Last saved :when', ['when' => $saved->updated_at->diffForHumans()]) }}</span>@endif
            </div>
        </div>
    @endforeach
</div>
