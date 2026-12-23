<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\RexsetMailer;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use App\Livewire\Concerns\ProtectsForm;
use Livewire\Component;

#[Layout('layouts.auth')]
class ForgotPassword extends Component
{
    use ProtectsForm;

    public string $email = '';

    public bool $sent = false;

    public function send(RexsetMailer $mailer)
    {
        $this->validate(['email' => 'required|email']);
        if (! $this->passesBotCheck('forgot')) {
            return;
        }
        $key = 'forgot:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', __('Too many attempts. Try again in :s seconds.', ['s' => RateLimiter::availableIn($key)]));

            return;
        }
        RateLimiter::hit($key, 3600);

        $user = User::where('email', mb_strtolower(trim($this->email)))->first();
        if ($user && ! $user->isBlocked()) {
            $token = Password::broker()->createToken($user);
            $url = route('password.reset', ['token' => $token, 'email' => $user->email]);
            $mailer->send($user->email, __('Reset your WebImage password'), view('emails.reset-password', [
                'name' => $user->name, 'url' => $url,
            ])->render());
        }
        // same answer whether or not the account exists
        $this->sent = true;
    }

    public function render()
    {
        return view('livewire.auth.forgot-password')->title(__('Forgot password'));
    }
}
