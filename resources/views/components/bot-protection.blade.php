{{-- Inside a Livewire form using App\Livewire\Concerns\ProtectsForm: honeypot + Turnstile widget. --}}
@props(['action' => 'form'])
<div class="wi-hp" aria-hidden="true">
    <label for="hp-website">Website</label>
    <input id="hp-website" type="text" name="website" tabindex="-1" autocomplete="off" wire:model="website">
</div>
{{-- shown until this browser passes once (HumanCheck), so it never runs twice in a session --}}
@if (\App\Support\HumanCheck::required())
    <div wire:ignore wire:key="turnstile-{{ $action }}" class="wi-turnstile" x-data="wiTurnstile(@js(\App\Services\Security\Turnstile::siteKey()), @js($action), (t) => $wire.set('turnstileToken', t, false))"
         x-on:turnstile-reset.window="reset()"><div class="wi-turnstile-box"></div><div class="wi-turnstile-wait" role="status" aria-live="polite" style="display:none"></div></div>
@endif
