<?php

namespace App\Livewire\Concerns;

use App\Services\Tayon\TayonException;
use App\Services\Tayon\TayonMedia;
use App\Support\TayonSession;

/**
 * Connect a Tayon account with an Integration Key. The key never goes back to the browser:
 * it lives in the session (guests, or accounts that chose not to save it) or encrypted in
 * tayon_connections. The session also remembers which saved connection is active.
 */
trait UsesTayonConnection
{
    public string $tokenInput = '';

    public bool $saveToken = true;

    public string $label = '';

    public bool $connected = false;

    public string $accountName = '';

    public string $tayonError = '';

    /** from GET /me: false for a team member with view-only access to the Media library */
    public bool $canUpload = true;

    protected function api(): TayonMedia
    {
        return app(TayonMedia::class);
    }

    protected function bootConnection(): void
    {
        $token = TayonSession::token();
        if (! $token) {
            $this->connected = false;

            return;
        }
        try {
            $me = $this->api()->me($token);
            TayonSession::verified($token);
            $this->connected = true;
            $this->accountName = $me['account']['name'];
            $this->canUpload = (bool) $me['can_upload'];
        } catch (TayonException $e) {
            $this->connected = false;
            if ($e->isAuth()) {
                TayonSession::rejected(); // revoked or deleted key: stop counting it as connected
            }
            $this->tayonError = $e->getMessage();
        }
    }

    public function connect(): void
    {
        $this->tayonError = '';
        $this->validate(['tokenInput' => 'required|string|min:10|max:200'], [], ['tokenInput' => __('Integration Key')]);
        $token = trim($this->tokenInput);
        try {
            $me = $this->api()->me($token);
        } catch (TayonException $e) {
            $this->addError('tokenInput', $e->getMessage());

            return;
        }
        TayonSession::verified($token);

        if (auth()->check() && $this->saveToken) {
            $c = auth()->user()->tayonConnections()->create([
                'label' => trim($this->label) ?: ($me['account']['name'] ?: __('Tayon account')),
                'token' => $token,
                'last_used_at' => now(),
            ]);
            TayonSession::useConnection($c->id);
        } else {
            TayonSession::useKey($token);
        }
        $this->tokenInput = '';
        $this->connected = true;
        $this->accountName = $me['account']['name'];
        $this->canUpload = (bool) $me['can_upload'];
        $this->dispatch('tayon-connected');
        $this->afterConnect();
    }

    public function useConnection(int $id): void
    {
        $c = auth()->user()?->tayonConnections()->find($id);
        if (! $c) {
            return;
        }
        $c->update(['last_used_at' => now()]);
        TayonSession::useConnection($c->id);
        $this->bootConnection();
        if ($this->connected) {
            $this->afterConnect();
        }
    }

    public function disconnect(): void
    {
        TayonSession::forget();
        $this->connected = false;
        $this->accountName = '';
        $this->dispatch('tayon-connected');
    }

    protected function afterConnect(): void {}

    protected function savedConnections()
    {
        return auth()->check() ? auth()->user()->tayonConnections()->orderBy('label')->get() : collect();
    }
}
