<?php

namespace App\Livewire\Admin;

use App\Models\AdminAction;
use App\Models\Batch;
use App\Services\SettingsSchema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Batch metadata for admins (files can be opened while they still exist). */
#[Layout('layouts.app')]
class BatchShow extends Component
{
    #[Locked]
    public int $batchId;

    public function mount(Batch $batch): void
    {
        $this->batchId = $batch->id;
    }

    public function deleteBatch()
    {
        $b = Batch::findOrFail($this->batchId);
        AdminAction::log('delete', 'batch', $b->id, ['uuid' => $b->uuid, 'files' => $b->file_count]);
        $b->delete();
        session()->flash('toast', __('Batch deleted'));

        return $this->redirect(route('admin.batches'));
    }

    public function render()
    {
        $b = Batch::with(['user:id,name,email', 'images.outputs'])->findOrFail($this->batchId);

        return view('livewire.admin.batch-show', [
            'b' => $b,
            'summary' => SettingsSchema::summary($b->settingsNormalized()),
        ])->title(__('Batch'));
    }
}
