<?php

namespace App\Livewire\Admin;

use App\Models\AdminAction;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class UserShow extends Component
{
    #[Locked]
    public int $userId;

    public function mount(User $user): void
    {
        $this->userId = $user->id;
    }

    protected function user(): User
    {
        return User::findOrFail($this->userId);
    }

    public function toggleBlock(): void
    {
        $u = $this->user();
        if ($u->id === auth()->id()) {
            return;
        }
        $u->update(['status' => $u->isBlocked() ? 'active' : 'blocked']);
        if ($u->isBlocked()) {
            $u->forceFill(['remember_token' => null])->save();
        }
        AdminAction::log($u->isBlocked() ? 'block' : 'unblock', 'user', $u->id, ['email' => $u->email]);
        $this->dispatch('toast', type: 'success', text: $u->isBlocked() ? __('User blocked') : __('User unblocked'));
    }

    public function toggleAdmin(): void
    {
        $u = $this->user();
        if ($u->id === auth()->id()) {
            return;
        }
        $u->forceFill(['is_admin' => ! $u->is_admin])->save();
        AdminAction::log($u->is_admin ? 'promote' : 'demote', 'user', $u->id, ['email' => $u->email]);
        $this->dispatch('toast', type: 'success', text: __('Saved'));
    }

    public function deleteUser()
    {
        $u = $this->user();
        if ($u->id === auth()->id()) {
            return;
        }
        AdminAction::log('delete', 'user', $u->id, ['email' => $u->email, 'name' => $u->name]);
        $u->deleteWithFiles();
        session()->flash('toast', __('User deleted'));

        return $this->redirect(route('admin.users'));
    }

    public function render()
    {
        $u = $this->user();

        return view('livewire.admin.user-show', [
            'u' => $u,
            'batches' => $u->batches()->latest()->limit(50)->get(),
            'connections' => $u->tayonConnections()->count(),
            'actions' => AdminAction::with('admin:id,name')->where('target_type', 'user')->where('target_id', $u->id)->latest()->limit(20)->get(),
            'stats' => [
                'batches' => $u->batches()->count(),
                'images' => $u->images()->count(),
                'done' => $u->images()->where('images.status', 'done')->count(),
                'bytes_in' => (int) $u->images()->where('images.status', 'done')->sum('images.bytes_in'),
                'bytes_out' => (int) $u->images()->where('images.status', 'done')->sum('images.bytes_out'),
                'presets' => $u->presets()->count(),
            ],
        ])->title($u->name);
    }
}
