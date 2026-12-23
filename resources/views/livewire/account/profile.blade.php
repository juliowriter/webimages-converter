<div>
    <div class="wi-page-head">
        <div>
            <h1 class="wi-title">{{ __('Account') }}</h1>
            <p class="wi-subtitle">{{ __('Member since :date', ['date' => auth()->user()->created_at->translatedFormat('M j, Y')]) }}</p>
        </div>
    </div>
    <div class="row">
        <div class="col-xl-6">
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('Profile') }}</h5>
                <form wire:submit="saveProfile">
                    <div class="form-group">
                        <label for="pn">{{ __('Name') }}</label>
                        <input id="pn" type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name">
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group">
                        <label for="pe">{{ __('Email') }}</label>
                        <input id="pe" type="email" class="form-control @error('email') is-invalid @enderror" wire:model.blur="email">
                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    @if (mb_strtolower(trim($email)) !== auth()->user()->email)
                        <div class="form-group">
                            <label for="pep">{{ __('Current password, to confirm the new email') }}</label>
                            <input id="pep" type="password" class="form-control @error('emailPassword') is-invalid @enderror" wire:model="emailPassword" autocomplete="current-password">
                            @error('emailPassword') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    <div class="form-group">
                        <label for="pl">{{ __('Language') }}</label>
                        <select id="pl" class="custom-select" wire:model="locale">
                            @foreach ($locales as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <button class="btn btn-primary" type="submit">{{ __('Save') }}</button>
                </form>
            </div>
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('Change password') }}</h5>
                <form wire:submit="changePassword">
                    <div class="form-group">
                        <label for="cp">{{ __('Current password') }}</label>
                        <input id="cp" type="password" class="form-control @error('currentPassword') is-invalid @enderror" wire:model="currentPassword" autocomplete="current-password">
                        @error('currentPassword') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group">
                        <label for="np">{{ __('New password') }}</label>
                        <input id="np" type="password" class="form-control @error('newPassword') is-invalid @enderror" wire:model="newPassword" autocomplete="new-password">
                        @error('newPassword') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <button class="btn btn-primary" type="submit">{{ __('Change password') }}</button>
                </form>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('Tayon connections') }}</h5>
                <p class="wi-muted" style="font-size:.86rem">{{ __('Integration Keys you saved to use your Tayon media library. They are stored encrypted. With a connection there is no hourly conversion limit.') }}</p>
                @forelse ($connections as $c)
                    <div class="d-flex justify-content-between align-items-center py-2" style="border-top:1px solid var(--wi-border)">
                        <div><strong>{{ $c->source === 'tayon_launch' ? __('Tayon (automatic)') : $c->label }}</strong> <span class="wi-hint">{{ $c->maskedToken() }}</span>
                            @if ($c->source === 'tayon_launch') <span class="badge badge-soft-primary" title="{{ __('Created when you open the Image Converter from Tayon. Opening it again restores it.') }}">{{ __('Automatic') }}</span> @endif
                            <div class="wi-hint">{{ $c->last_used_at ? __('Last used :d', ['d' => $c->last_used_at->diffForHumans()]) : '' }}</div></div>
                        <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeConnection({{ $c->id }})" wire:confirm="{{ __('Remove this connection?') }}">{{ __('Remove') }}</button>
                    </div>
                @empty
                    <p class="wi-hint mb-0">{{ __('No saved connections.') }} <a href="{{ \App\Support\Seo::url('home') }}">{{ __('Connect Tayon from the converter') }}</a></p>
                @endforelse
            </div>
            <div class="wi-card">
                <h5 class="wi-card-title">{{ __('My presets') }}</h5>
                <p class="wi-muted" style="font-size:.86rem">{{ __('Save presets from the settings panel of the converter.') }}</p>
                @forelse ($presets as $p)
                    <div class="d-flex justify-content-between align-items-center py-2" style="border-top:1px solid var(--wi-border)">
                        <div><strong>{{ $p->name }}</strong>
                            <div class="wi-hint">{{ implode(' · ', \App\Services\SettingsSchema::summary(\App\Services\SettingsSchema::normalize($p->settings))) }}</div></div>
                        <button type="button" class="btn btn-sm btn-outline-danger" wire:click="deletePreset({{ $p->id }})" wire:confirm="{{ __('Delete this preset?') }}">{{ __('Remove') }}</button>
                    </div>
                @empty
                    <p class="wi-hint mb-0">{{ __('No presets yet.') }}</p>
                @endforelse
            </div>
            <div class="wi-card" x-data="{ open: false }">
                <h5 class="wi-card-title text-danger">{{ __('Delete account') }}</h5>
                <p class="wi-muted" style="font-size:.86rem">{{ __('Deletes your account, your batches and files, presets and saved connections. This cannot be undone.') }}</p>
                <button type="button" class="btn btn-sm btn-outline-danger" x-show="!open" x-on:click="open = true">{{ __('Delete my account') }}</button>
                <form x-show="open" x-cloak wire:submit="deleteAccount" class="mt-2">
                    <div class="form-group">
                        <label for="dp">{{ __('Confirm with your password') }}</label>
                        <input id="dp" type="password" class="form-control @error('deletePassword') is-invalid @enderror" wire:model="deletePassword">
                        @error('deletePassword') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <button class="btn btn-danger btn-sm" type="submit">{{ __('Delete permanently') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
