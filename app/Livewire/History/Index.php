<?php

namespace App\Livewire\History;

use App\Models\Batch;
use App\Support\Limits;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/** The visitor's batches (files are kept for 1 h as a guest, 24 h with an account; rows stay). */
#[Layout('layouts.app')]
class Index extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public function deleteBatch(string $uuid): void
    {
        $b = Batch::ownedByVisitor()->where('uuid', $uuid)->first();
        if ($b && ! $b->isBusy()) {
            $b->delete();
            $this->dispatch('toast', type: 'success', text: __('Batch deleted'));
        }
    }

    public function render()
    {
        $rows = Batch::ownedByVisitor()
            ->where('file_count', '>', 0)
            ->withCount(['images as done_count' => fn ($q) => $q->where('status', 'done')])
            ->latest()->paginate(20);

        return view('livewire.history.index', [
            'rows' => $rows,
            'retention' => Limits::retentionMinutes(auth()->check()),
        ])->title(__('My images'));
    }
}
