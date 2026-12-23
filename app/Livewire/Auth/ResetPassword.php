<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.auth')]
class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public function mount(string $token)
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function save()
    {
        $this->validate(['email' => 'required|email', 'password' => ['required', PasswordRule::min(8)]]);

        $status = Password::broker()->reset(
            ['email' => mb_strtolower(trim($this->email)), 'password' => $this->password, 'token' => $this->token],
            function (User $user, string $password) {
                $user->forceFill(['password' => $password])->setRememberToken(null);
                $user->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            $this->addError('email', __('This reset link is invalid or has expired.'));

            return;
        }
        session()->flash('success', __('Password changed. You can sign in now.'));

        return $this->redirect(route('login'));
    }

    public function render()
    {
        return view('livewire.auth.reset-password')->title(__('Choose a new password'));
    }
}
