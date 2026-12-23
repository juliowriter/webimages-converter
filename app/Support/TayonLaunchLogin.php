<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * What happens after a Tayon launch exchange: who may be signed
 * in, the confirm-once pending link kept in the session, and the sign-in that saves the automatic
 * connection, makes it the active Tayon key and claims the guest's batches.
 */
class TayonLaunchLogin
{
    public const PENDING = 'tayon_pending_link';

    public const PENDING_MINUTES = 30;

    public const LABEL = 'Tayon (automatic)';

    /** Why the launch must not sign this user in, or null. Admins and blocked users always sign in with their password. */
    public static function refusal(User $user): ?string
    {
        if ($user->isBlocked()) {
            return __('This account has been blocked. Contact support if you think this is a mistake.');
        }
        if ($user->is_admin) {
            return __('Admin accounts cannot be opened from Tayon. Sign in with your password instead.');
        }

        return null;
    }

    /** An unlinked account already uses this email: keep the exchange result until the user confirms it's theirs. */
    public static function storePending(User $user, array $data, ?string $guest): void
    {
        $key = $data['integration_key'];
        unset($data['integration_key']);
        session([self::PENDING => [
            'user_id' => $user->id,
            'data' => $data,
            'key' => $key === null ? null : Crypt::encryptString($key),
            'guest' => $guest,
            'nonce' => Str::random(40),
            'expires_at' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
        ]]);
    }

    /** The pending link of this session with the key decrypted, or null when there is none or it expired. */
    public static function pending(): ?array
    {
        $p = session(self::PENDING);
        if (! is_array($p) || ($p['expires_at'] ?? 0) < time()) {
            self::forgetPending();

            return null;
        }
        try {
            $p['data']['integration_key'] = $p['key'] === null ? null : Crypt::decryptString($p['key']);
        } catch (Throwable) {
            self::forgetPending();

            return null;
        }

        return $p;
    }

    public static function forgetPending(): void
    {
        session()->forget(self::PENDING);
    }

    /**
     * Link the pending user once they proved the account is theirs. Returns the redirect URL, or
     * null when the link can no longer be made (the account changed in the meantime).
     */
    public static function confirmPending(array $pending): ?string
    {
        $user = User::find($pending['user_id']);
        $uid = $pending['data']['tayon_account_uid'];
        if (! $user || $user->tayon_account_uid !== null || self::refusal($user)
            || User::where('tayon_account_uid', $uid)->exists()) {
            self::forgetPending();

            return null;
        }
        $user->forceFill(['tayon_account_uid' => $uid])->save();
        self::forgetPending();

        return self::finish($user, $pending['data'], $pending['guest'], 'linked');
    }

    /**
     * Sign the user in (remember me), save and activate the automatic connection, claim the
     * guest's batches and set the locale. $outcome: created | login | linked. Returns the home URL.
     */
    public static function finish(User $user, array $data, ?string $guest, string $outcome): string
    {
        Auth::login($user, true);
        session()->regenerate();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->save();

        if (($key = $data['integration_key']) !== null) {
            $conn = $user->tayonConnections()->firstOrNew(['source' => 'tayon_launch']);
            $conn->fill([
                'label' => self::LABEL,
                'token' => $key,
                'tayon_account_uid' => $data['tayon_account_uid'],
                'last_used_at' => now(),
            ])->save();
            // the key Tayon just issued is the active one: connected perks on the very first page
            TayonSession::useConnection($conn->id);
            TayonSession::verified($key);
        }

        GuestClaim::claim($user, $guest);

        // a new account takes Tayon's language; a linked one keeps its own choice
        $locale = $outcome === 'created' ? ($data['locale'] ?? $user->locale) : $user->locale;
        if ($locale) {
            session(['locale' => $locale]);
            app()->setLocale($locale);
        }

        Log::info('Tayon launch', [
            'tayon_account_uid' => $data['tayon_account_uid'],
            'user_id' => $user->id,
            'outcome' => $outcome,
            'connected' => $key !== null,
        ]);
        session()->flash('toast', __('Connected to Tayon as :email.', ['email' => $user->email]));

        return Seo::url('home');
    }
}
