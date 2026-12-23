<?php

namespace App\Livewire;

use App\Jobs\ImportFromTayon;
use App\Jobs\ProcessImage;
use App\Models\Batch;
use App\Models\Image;
use App\Models\Preset;
use App\Services\SettingsSchema;
use App\Support\HumanCheck;
use App\Support\Limits;
use App\Support\Presets;
use App\Support\TayonSession;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The converter: files grid, batch settings, the per-image editor (Alpine + Cropper.js, see
 * public/js/webimage.js), conversion and results. Files are uploaded by the browser one per
 * request to UploadController; this component only manages state.
 */
class Converter extends Component
{
    #[Locked]
    public ?string $batchUuid = null;

    /** raw settings bound to the form; normalized when saved */
    public array $settings = [];

    public string $presetName = '';

    public bool $hero = true;

    /** a use-case page can start with a built-in preset (e.g. "darken") */
    #[Locked]
    public ?string $initial = null;

    public string $notice = '';

    /** true on /b/{uuid}; on the home page a conversion redirects there */
    #[Locked]
    public bool $onBatchPage = false;

    public function mount(?Batch $batch = null, bool $hero = true, ?string $initial = null): void
    {
        $this->hero = $hero;
        $this->initial = $initial;

        if ($batch?->exists) {
            abort_unless($batch->isOwnedByVisitor() || auth()->user()?->is_admin, 404);
            $this->batchUuid = $batch->uuid;
            $this->settings = $batch->settingsNormalized();
            $this->onBatchPage = true;

            return;
        }

        // pick up the visitor's unfinished batch (files uploaded but not converted yet)
        $draft = Batch::ownedByVisitor()->where('status', 'draft')->whereNull('purged_at')
            ->where('expires_at', '>', now())->where('file_count', '>', 0)->latest()->first();
        if ($draft) {
            $this->batchUuid = $draft->uuid;
            $this->settings = $draft->settingsNormalized();

            return;
        }

        $this->settings = session('wi_settings') ?: SettingsSchema::defaults();
        if (! session()->has('wi_settings') && $initial && ($p = Presets::builtIn($initial))) {
            $this->settings = SettingsSchema::normalize($p['settings']);
        }
    }

    protected function batch(): ?Batch
    {
        if (! $this->batchUuid) {
            return null;
        }
        $b = Batch::where('uuid', $this->batchUuid)->first();

        return $b && ($b->isOwnedByVisitor() || auth()->user()?->is_admin) ? $b : null;
    }

    /** Called by the uploader before the first file: returns the batch uuid to upload into. */
    public function ensureBatch(): string
    {
        abort_if(HumanCheck::required(), 403);
        $b = $this->batch();
        if (! $b || $b->isPurged()) {
            $b = new Batch([
                'ip' => request()->ip(),
                'settings' => SettingsSchema::normalize($this->settings),
                'status' => 'draft',
            ]);
            $b->fillOwner();
            $b->touchExpiry();
            $b->save();
            $this->batchUuid = $b->uuid;
        }

        return $b->uuid;
    }

    public function updatedSettings(): void
    {
        if ($this->settingsLocked()) {
            return;
        }
        if ($b = $this->batch()) {
            $b->update(['settings' => SettingsSchema::normalize($this->settings)]);
        }
    }

    /**
     * While a batch converts, its settings must not change (ProcessImage reads them when it runs).
     * The panel is disabled in the browser; this refuses direct requests and restores the saved settings.
     */
    protected function settingsLocked(): bool
    {
        $b = $this->batch();
        if ($b && $b->isBusy()) {
            $this->settings = SettingsSchema::normalize($b->settings ?? []);
            $this->notice = __('Settings cannot change while the images are being converted.');

            return true;
        }

        return false;
    }

    public function toggleSize(int $w): void
    {
        if ($this->settingsLocked()) {
            return;
        }
        $sizes = array_map('intval', $this->settings['sizes'] ?? []);
        $sizes = in_array($w, $sizes, true) ? array_values(array_diff($sizes, [$w])) : [...$sizes, $w];
        sort($sizes);
        $this->settings['sizes'] = array_slice($sizes, 0, (int) config('webimage.max_sizes', 6));
        $this->updatedSettings();
    }

    // ------------------------------------------------------------------ files

    public function removeImage(string $uuid): void
    {
        $b = $this->batch();
        if (! $b || $b->isBusy()) {
            return;
        }
        $b->images()->where('uuid', $uuid)->first()?->delete();
        $b->refreshTotals();
    }

    public function clearAll(): void
    {
        $b = $this->batch();
        if (! $b || $b->isBusy()) {
            return;
        }
        $b->images()->get()->each->delete();
        $b->refreshTotals();
        $b->update(['status' => 'draft', 'submitted_at' => null]);
    }

    /** Start over with the same settings (the current batch stays in the history). */
    public function newBatch()
    {
        $settings = SettingsSchema::normalize($this->settings);
        $this->batchUuid = null;
        session()->flash('wi_settings', $settings);

        return $this->redirect(\App\Support\Seo::url('home'));
    }

    /** Selected Tayon media → images that the queue downloads. */
    #[On('tayon-picked')]
    public function addFromTayon(array $items): void
    {
        $token = TayonSession::token();
        if (! $token || ! $items) {
            return;
        }
        $b = $this->batch();
        if ($b && $b->isBusy()) {
            $this->notice = __('Wait until the conversion finishes to add more images.');

            return;
        }
        if (! $b || $b->isPurged()) {
            $b = Batch::where('uuid', $this->ensureBatch())->first();
        }
        $room = Limits::maxFiles() - $b->images()->count();
        if ($room <= 0) {
            $this->notice = __('A batch can have up to :n images.', ['n' => Limits::maxFiles()]);

            return;
        }
        $pos = (int) $b->images()->max('position');
        foreach (array_slice($items, 0, $room) as $it) {
            if (! is_array($it) || empty($it['uid'])) {
                continue;
            }
            $image = $b->images()->create([
                'position' => ++$pos,
                'source' => 'tayon',
                'tayon_media_uid' => Str::limit((string) $it['uid'], 64, ''),
                'original_name' => Str::limit((string) ($it['title'] ?? 'tayon-image'), 160, '').'.'.preg_replace('/[^a-z]/', '', strtolower((string) ($it['ext'] ?? 'jpg'))),
                // a hint until ImportFromTayon probes the downloaded file
                'mime' => ['png' => 'image/png', 'webp' => 'image/webp'][strtolower((string) ($it['ext'] ?? ''))] ?? 'image/jpeg',
                'bytes_in' => (int) ($it['bytes'] ?? 0),
                'width' => (int) ($it['width'] ?? 0),
                'height' => (int) ($it['height'] ?? 0),
                'status' => 'importing',
            ]);
            ImportFromTayon::dispatch($image->id, $token);
        }
        if (count($items) > $room) {
            $this->notice = __('Only :n images were added: a batch can have up to :max.', ['n' => $room, 'max' => Limits::maxFiles()]);
        }
        $b->touchExpiry();
        $b->save();
        $b->refreshTotals();
    }

    /** Re-render after a Tayon connect/disconnect (the hourly limit depends on it) or a save. */
    #[On('tayon-connected')]
    #[On('tayon-saved')]
    public function refreshState(): void {}

    // ------------------------------------------------------------------ editor

    /**
     * Save the editor: scope "image" stores overrides on one image; scope "all" applies the
     * aspect, adjustments and overlays to the whole batch.
     */
    public function saveEdit(string $uuid, string $scope, array $data): void
    {
        $b = $this->batch();
        if (! $b || $b->isBusy()) {
            return;
        }
        $clean = SettingsSchema::normalize([
            'crop' => $data['crop'] ?? [],
            'adjust' => $data['adjust'] ?? [],
            'overlays' => $data['overlays'] ?? [],
        ]);

        if ($scope === 'all') {
            $this->settings['crop'] = ['aspect' => $clean['crop']['aspect'], 'rect' => null];
            $this->settings['adjust'] = $clean['adjust'];
            $this->settings['overlays'] = $clean['overlays'];
            $this->updatedSettings();
            $this->dispatch('toast', type: 'success', text: __('Applied to all images'));

            return;
        }

        $image = $b->images()->where('uuid', $uuid)->first();
        if (! $image) {
            return;
        }
        $image->update(['overrides' => [
            'crop' => $clean['crop'],
            'adjust' => $clean['adjust'],
            'overlays' => $clean['overlays'],
        ]]);
        $this->dispatch('toast', type: 'success', text: __('Saved for this image'));
    }

    public function clearEffects(): void
    {
        if ($this->settingsLocked()) {
            return;
        }
        $this->settings['overlays'] = [];
        $this->settings['adjust'] = SettingsSchema::defaults()['adjust'];
        $this->updatedSettings();
    }

    public function resetOverrides(string $uuid): void
    {
        $b = $this->batch();
        if ($b && ! $b->isBusy()) {
            $b->images()->where('uuid', $uuid)->update(['overrides' => null]);
        }
    }

    // ------------------------------------------------------------------ presets

    public function applyPreset(string $key): void
    {
        if (str_starts_with($key, 'u:') && auth()->check()) {
            $p = auth()->user()->presets()->find((int) substr($key, 2));
            $settings = $p?->settings;
        } else {
            $settings = Presets::builtIn($key)['settings'] ?? null;
        }
        if (! $settings || $this->settingsLocked()) {
            return;
        }
        $this->settings = SettingsSchema::normalize($settings);
        $this->updatedSettings();
        $this->dispatch('toast', type: 'success', text: __('Preset applied'));
    }

    public function savePreset(): void
    {
        if (! auth()->check()) {
            return;
        }
        $this->validate(['presetName' => 'required|string|max:80'], [], ['presetName' => __('preset name')]);
        if (auth()->user()->presets()->count() >= 30 && ! auth()->user()->presets()->where('name', trim($this->presetName))->exists()) {
            $this->addError('presetName', __('You can save up to 30 presets.'));

            return;
        }
        $s = SettingsSchema::normalize($this->settings);
        $s['crop']['rect'] = null;
        auth()->user()->presets()->updateOrCreate(['name' => trim($this->presetName)], ['settings' => $s]);
        $this->presetName = '';
        $this->dispatch('toast', type: 'success', text: __('Preset saved'));
    }

    public function deletePreset(int $id): void
    {
        auth()->user()?->presets()->whereKey($id)->delete();
    }

    // ------------------------------------------------------------------ convert

    public function convert()
    {
        $this->notice = '';
        $b = $this->batch();
        if (! $b || $b->isPurged()) {
            $this->notice = __('Add some images first.');

            return;
        }
        if (HumanCheck::required()) {
            $this->dispatch('wi-human-needed');

            return;
        }
        $settings = SettingsSchema::normalize($this->settings);
        $b->update(['settings' => $settings]);

        $images = $b->images()->get();
        if ($images->contains(fn ($i) => $i->status === 'importing')) {
            $this->notice = __('Wait until the Tayon images finish importing.');

            return;
        }
        $todo = array_map(fn ($t) => [$t[0], $t[1]], $this->pendingWork($images, $settings));
        if (! $todo) {
            $this->notice = $images->isEmpty() ? __('Add some images first.') : __('Nothing to convert: the images are already converted with these settings.');

            return;
        }

        $remaining = Limits::remaining();
        if ($remaining !== null && count($todo) > $remaining) {
            $this->notice = $remaining === 0
                ? __('You reached the limit of :n images per hour. Try again in :m min.', ['n' => Limits::perHour(), 'm' => Limits::resetsInMinutes()])
                : __('You can convert :r more images this hour (limit :n per hour).', ['r' => $remaining, 'n' => Limits::perHour()]);
            $this->notice .= ' '.(Limits::isUser()
                ? __('Connect your Tayon account to convert without an hourly limit.')
                : __('Create a free account for :u images per hour, or connect Tayon for no hourly limit.', ['u' => config('webimage.limits.user.per_hour')]));

            return;
        }
        Limits::hit(count($todo));

        foreach ($todo as [$image, $hash]) {
            $image->update(['status' => 'queued', 'settings_hash' => $hash, 'error' => null]);
            ProcessImage::dispatch($image->id, $hash);
        }
        $b->forceFill(['status' => 'queued', 'submitted_at' => now()]);
        $b->touchExpiry();
        $b->save();
        $b->refresh()->refreshTotals();

        if (! $this->onBatchPage) {
            return $this->redirect(route('batches.show', $b));
        }
    }

    /**
     * Images that Convert would queue: never converted ("new"), or converted with other settings
     * ("changed"). Done images with the same settings are skipped. Returns [image, hash, kind].
     */
    protected function pendingWork($images, array $settings): array
    {
        $todo = [];
        foreach ($images as $image) {
            if (! $image->path_original || in_array($image->status, ['importing', 'queued', 'processing'], true)) {
                continue;
            }
            $eff = $image->effectiveSettings($settings);
            $hash = sha1(json_encode($eff).'|'.$image->baseName($eff));
            $converted = $image->status === 'done' && $image->outputs->isNotEmpty();
            if ($converted && $image->settings_hash === $hash) {
                continue;
            }
            $todo[] = [$image, $hash, $converted ? 'changed' : 'new'];
        }

        return $todo;
    }

    public function render()
    {
        $b = $this->batch();
        $images = $b ? $b->images()->with('outputs')->get() : collect();
        $s = SettingsSchema::normalize($this->settings);

        $busy = $images->contains(fn ($i) => in_array($i->status, ['importing', 'queued', 'processing'], true)
            || ($i->status === 'pending' && ! $i->hasPreview()));

        $work = collect($this->pendingWork($images, $s))->countBy(fn ($t) => $t[2]);

        return view('livewire.converter', [
            'work' => ['new' => $work->get('new', 0), 'changed' => $work->get('changed', 0)],
            'batch' => $b,
            'images' => $images,
            'norm' => $s,
            'busy' => $busy,
            'done' => $images->where('status', 'done'),
            'limits' => [
                'max_files' => Limits::maxFiles(),
                'max_mb' => Limits::maxMb(),
                'per_hour' => Limits::perHour(),
                'remaining' => Limits::remaining(),
                'retention' => Limits::retentionMinutes(auth()->check()),
                'tayon' => Limits::tayonConnected(),
            ],
            'presets' => Presets::all(),
            'userPresets' => auth()->check() ? auth()->user()->presets()->orderBy('name')->get() : collect(),
            'aspects' => SettingsSchema::ASPECTS,
            'sizeChoices' => SettingsSchema::SIZE_CHOICES,
            'needsHuman' => HumanCheck::required(),
        ]);
    }
}
