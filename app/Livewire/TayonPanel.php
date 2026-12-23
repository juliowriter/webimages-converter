<?php

namespace App\Livewire;

use App\Jobs\SaveToTayon;
use App\Livewire\Concerns\UsesTayonConnection;
use App\Models\Batch;
use App\Services\Tayon\TayonException;
use App\Support\TayonSession;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The Tayon modal: connect, then either pick images from the media library ("pick") or save the
 * converted WebP files into a folder ("save"). Opened from the converter with an Alpine event.
 */
class TayonPanel extends Component
{
    use UsesTayonConnection;

    #[Locked]
    public ?string $batchUuid = null;

    public string $mode = 'pick'; // pick | save

    public bool $open = false;

    // picker
    public array $folders = [];

    public ?string $folder = null;

    public string $search = '';

    public int $page = 1;

    public array $items = [];

    public array $meta = [];

    /** uid => item */
    public array $selected = [];

    // save
    public string $saveFolder = '';

    public string $newFolder = 'WebImage';

    public bool $allSizes = false;

    public bool $saving = false;

    public array $saveState = [];

    public bool $fake = false;

    public function mount(?string $batchUuid = null): void
    {
        $this->batchUuid = $batchUuid;
        $this->fake = (bool) config('services.tayon.fake');
    }

    #[On('tayon-open')]
    public function openPanel(string $mode = 'pick', ?string $batch = null): void
    {
        $this->mode = in_array($mode, ['pick', 'save'], true) ? $mode : 'pick';
        if ($batch) {
            $this->batchUuid = $batch;
        }
        $this->open = true;
        $this->tayonError = '';
        $this->bootConnection();
        if ($this->connected) {
            $this->afterConnect();
        }
        if ($this->mode === 'save' && $this->batchUuid) {
            $this->saveState = Cache::get(SaveToTayon::cacheKey($this->batchUuid), []);
            $this->saving = $this->saveState && empty($this->saveState['finished']);
        }
    }

    public function close(): void
    {
        $this->open = false;
        $this->selected = [];
    }

    protected function afterConnect(): void
    {
        $this->loadFolders();
        if ($this->mode === 'pick') {
            $this->loadItems();
        }
    }

    protected function loadFolders(): void
    {
        try {
            $this->folders = $this->api()->folders(TayonSession::token());
            if ($this->saveFolder === '' && ($f = collect($this->folders)->firstWhere('title', 'WebImage'))) {
                $this->saveFolder = $f['uid'];
            }
        } catch (TayonException $e) {
            $this->fail($e);
        }
    }

    protected function loadItems(): void
    {
        $token = TayonSession::token();
        if (! $token) {
            $this->connected = false;

            return;
        }
        try {
            $res = $this->api()->media($token, $this->folder, trim($this->search), $this->page, 24);
            $this->items = $res['items'];
            $this->meta = $res['meta'];
            $this->tayonError = '';
        } catch (TayonException $e) {
            $this->fail($e);
        }
    }

    protected function fail(TayonException $e): void
    {
        $this->tayonError = $e->getMessage();
        if ($e->isAuth()) {
            $this->connected = false;
        }
    }

    public function setFolder(?string $uid): void
    {
        $this->folder = $uid ?: null;
        $this->page = 1;
        $this->loadItems();
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
        $this->loadItems();
    }

    public function goPage(int $p): void
    {
        $this->page = max(1, min($p, (int) ($this->meta['last_page'] ?? 1)));
        $this->loadItems();
    }

    public function toggle(string $uid): void
    {
        if (isset($this->selected[$uid])) {
            unset($this->selected[$uid]);

            return;
        }
        $item = collect($this->items)->firstWhere('uid', $uid);
        if ($item) {
            $this->selected[$uid] = array_intersect_key($item, array_flip(['uid', 'title', 'ext', 'bytes', 'width', 'height', 'thumb_url', 'url']));
        }
    }

    public function addSelected(): void
    {
        if (! $this->selected) {
            return;
        }
        $this->dispatch('tayon-picked', items: array_values($this->selected));
        $this->close();
    }

    public function save(): void
    {
        $b = $this->batchUuid ? Batch::where('uuid', $this->batchUuid)->first() : null;
        $token = TayonSession::token();
        if (! $b || ! $b->isOwnedByVisitor() || ! $token) {
            return;
        }
        if (! $this->canUpload) {
            $this->tayonError = __('This Tayon key can only view the Media library. Ask the account owner for editor access, or use another key.');

            return;
        }
        if ($this->saveFolder === '' && trim($this->newFolder) === '') {
            $this->addError('newFolder', __('Choose a folder or type a name for a new one.'));

            return;
        }
        $ids = $b->outputs()->when(! $this->allSizes, fn ($q) => $q->where('is_main', true))->whereNotNull('outputs.path')->pluck('outputs.id')->all();
        if (! $ids) {
            $this->tayonError = __('There are no converted files to save.');

            return;
        }
        $this->saveState = ['total' => count($ids), 'done' => 0, 'failed' => 0, 'error' => null, 'finished' => false];
        Cache::put(SaveToTayon::cacheKey($b->uuid), $this->saveState, 3600);
        SaveToTayon::dispatch($b->uuid, $ids, $token, $this->saveFolder ?: null, $this->saveFolder ? null : mb_substr(trim($this->newFolder), 0, 100));
        $this->saving = true;
    }

    public function pollSave(): void
    {
        if (! $this->batchUuid) {
            return;
        }
        $this->saveState = Cache::get(SaveToTayon::cacheKey($this->batchUuid), $this->saveState);
        if (! empty($this->saveState['finished'])) {
            $this->saving = false;
            $this->dispatch('tayon-saved');
        }
    }

    public function render()
    {
        return view('livewire.tayon-panel', [
            'connections' => $this->savedConnections(),
        ]);
    }
}
