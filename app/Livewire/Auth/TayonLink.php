<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\RexsetMailer;
use App\Support\Seo;
use App\Support\TayonLaunchLogin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * /tayon/link: a Tayon launch found an unlinked WebImage account with the same email.
 * The user confirms once with the account password or an emailed link.
 */
#[Layout('layouts.auth')]
class TayonLink extends Component
{
    #[Locked]
    public string $email = '';

    #[Locked]
    public bool $expired = false;

    public string $password = '';

    public bool $sent = false;

    public function mount(): void
    {
        $user = ($p = TayonLaunchLogin::pending()) ? User::find($p['user_id']) : null;
        $this->expired = $user === null;
        $this->email = $user?->email ?? '';
    }

    protected function pendingOrExpire(): ?array
    {
        $p = TayonLaunchLogin::pending();
        if (! $p) {
            $this->expired = true;
        }

        return $p;
    }

    public function confirmPassword()
    {
        $this->validate(['password' => 'required']);
        if (! $p = $this->pendingOrExpire()) {
            return;
        }
        $user = User::find($p['user_id']);

        // the login form's limit and lockout
        $key = 'login:'.request()->ip().'|'.mb_strtolower($this->email);
        if (RateLimiter::tooManyAttempts($key, 6)) {
            $this->addError('password', __('Too many attempts. Try again in :s seconds.', ['s' => RateLimiter::availableIn($key)]));

            return;
        }
        if (! $user || ! Hash::check($this->password, $user->password)) {
            RateLimiter::hit($key, 300);
            $this->addError('password', __('This password is not correct.'));

            return;
        }
        RateLimiter::clear($key);

        return $this->finish($p);
    }

    public function emailLink(RexsetMailer $mailer): void
    {
        if (! $p = $this->pendingOrExpire()) {
            return;
        }
        $key = 'tayon-link-mail:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->addError('password', __('Too many attempts. Try again in :s seconds.', ['s' => RateLimiter::availableIn($key)]));

            return;
        }
        RateLimiter::hit($key, 600);
        $user = User::find($p['user_id']);
        $url = URL::temporarySignedRoute('tayon.link.confirm', now()->addMinutes(TayonLaunchLogin::PENDING_MINUTES), ['user' => $user->id, 'nonce' => $p['nonce']]);
        $mailer->send($user->email, __('Link your WebImage account to Tayon'), view('emails.tayon-link', [
            'name' => $user->name,
            'url' => $url,
        ])->render());
        $this->sent = true;
    }

    public function cancel()
    {
        TayonLaunchLogin::forgetPending();

        return $this->redirect(Seo::url('home'));
    }

    protected function finish(array $p)
    {
        if (! $url = TayonLaunchLogin::confirmPending($p)) {
            $this->expired = true;

            return;
        }

        return $this->redirect($url);
    }

    public function render()
    {
        return view('livewire.auth.tayon-link', ['tayonUrl' => config('services.tayon_launch.app_url')])
            ->title(__('Link your account to Tayon'));
    }
}
