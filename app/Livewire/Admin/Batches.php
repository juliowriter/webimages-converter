<?php

namespace App\Livewire\Admin;

use App\Models\Batch;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Batches extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(except: 'all')]
    public string $owner = 'all'; // all | accounts | guests

    #[Url(except: '')]
    public string $status = '';

    public function updating(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $rows = Batch::with('user:id,name,email')
            ->where('file_count', '>', 0)
            ->when($this->owner === 'accounts', fn ($q) => $q->whereNotNull('user_id'))
            ->when($this->owner === 'guests', fn ($q) => $q->whereNull('user_id'))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest()->paginate(30);

        return view('livewire.admin.batches', compact('rows'))->title(__('All batches'));
    }
}
