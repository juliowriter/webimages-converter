<?php

namespace App\Livewire\Account;

use App\Http\Middleware\SetLocale;
use App\Services\Security\EmailValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Profile extends Component
{
    public string $name = '';

    public string $email = '';

    public string $locale = 'en';

    /** asked only when the email changes */
    public string $emailPassword = '';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $deletePassword = '';

    public function mount(): void
    {
        $u = auth()->user();
        $this->name = $u->name;
        $this->email = $u->email;
        $this->locale = $u->locale ?: app()->getLocale();
    }

    public function saveProfile(): void
    {
        $u = auth()->user();
        $this->email = mb_strtolower(trim($this->email));
        $data = $this->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($u->id)],
            'locale' => ['required', Rule::in(array_keys(SetLocale::LOCALES))],
        ]);
        if ($data['email'] !== $u->email) {
            // a new address must pass the same checks as at sign-up, confirmed with the password
            if (! Hash::check($this->emailPassword, $u->password)) {
                $this->addError('emailPassword', __('Enter your current password to change your email.'));

                return;
            }
            if ($msg = EmailValidator::message(app(EmailValidator::class)->validate($data['email']))) {
                $this->addError('email', $msg);

                return;
            }
        }
        $u->update($data);
        $this->emailPassword = '';
        session(['locale' => $this->locale]);
        session()->flash('toast', __('Saved'));
        $this->redirect(route('account'));
    }

    public function changePassword(): void
    {
        $this->validate([
            'currentPassword' => 'required',
            'newPassword' => ['required', Password::min(8)],
        ]);
        $u = auth()->user();
        if (! Hash::check($this->currentPassword, $u->password)) {
            $this->addError('currentPassword', __('The current password is not correct.'));

            return;
        }
        $u->update(['password' => $this->newPassword]);
        $this->reset('currentPassword', 'newPassword');
        $this->dispatch('toast', type: 'success', text: __('Password changed'));
    }

    public function removeConnection(int $id): void
    {
        auth()->user()->tayonConnections()->whereKey($id)->delete();
        if ((int) session(\App\Support\TayonSession::CONNECTION) === $id) {
            session()->forget(\App\Support\TayonSession::CONNECTION);
        }
        $this->dispatch('toast', type: 'success', text: __('Connection removed'));
    }

    public function deletePreset(int $id): void
    {
        auth()->user()->presets()->whereKey($id)->delete();
        $this->dispatch('toast', type: 'success', text: __('Preset deleted'));
    }

    public function deleteAccount()
    {
        $this->validate(['deletePassword' => 'required']);
        $u = auth()->user();
        if (! Hash::check($this->deletePassword, $u->password)) {
            $this->addError('deletePassword', __('The current password is not correct.'));

            return;
        }
        Auth::logout();
        $u->deleteWithFiles();
        session()->invalidate();
        session()->regenerateToken();

        return $this->redirect(\App\Support\Seo::url('home'));
    }

    public function render()
    {
        return view('livewire.account.profile', [
            'connections' => auth()->user()->tayonConnections()->orderBy('label')->get(),
            'presets' => auth()->user()->presets()->orderBy('name')->get(),
            'locales' => SetLocale::LOCALES,
        ])->title(__('Account'));
    }
}
