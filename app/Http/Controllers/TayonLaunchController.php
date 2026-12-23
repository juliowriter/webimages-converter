<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Tayon\TayonLaunch;
use App\Services\Tayon\TayonLaunchException;
use App\Support\TayonLaunchLogin;
use App\Support\Visitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * GET /tayon/connect?code=: app.tayon.ai Apps → Image Converter. The code is exchanged server to
 * server, then the user is signed in (created on first launch, confirmed once when an unlinked
 * account already has the email).
 */
class TayonLaunchController extends Controller
{
    public function connect(Request $request, TayonLaunch $tayon)
    {
        $code = $request->query('code');
        if (! is_string($code) || ! preg_match('/^[A-Za-z0-9_-]{64}$/', $code)) {
            return $this->failed('expired');
        }

        $guest = Visitor::guestToken();
        try {
            $data = $tayon->exchange($code);
        } catch (TayonLaunchException $e) {
            if ($e->kind === 'unauthorized') {
                Log::error('Tayon launch: the exchange secret was refused (check TAYON_LAUNCH_SECRET)');
            } else {
                Log::warning('Tayon launch failed', ['kind' => $e->kind, 'error' => $e->getMessage()]);
            }

            return $this->failed($e->kind);
        }
        $uid = $data['tayon_account_uid'];

        // signed in as somebody else: sign them out first
        if (($current = $request->user()) && ! $this->samePerson($current, $data)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        TayonLaunchLogin::forgetPending();

        $outcome = 'login';
        $user = User::where('tayon_account_uid', $uid)->first();
        if (! $user) {
            $byEmail = User::whereRaw('lower(email) = ?', [$data['email']])->first();
            if ($byEmail && $byEmail->tayon_account_uid !== null) {
                // the email belongs to an account linked to a different Tayon login
                Log::warning('Tayon launch: email linked to another Tayon account', ['tayon_account_uid' => $uid, 'user_id' => $byEmail->id]);

                return $this->failed('linked_elsewhere');
            }
            if ($byEmail) {
                if ($why = TayonLaunchLogin::refusal($byEmail)) {
                    return $this->refused($byEmail, $uid, $why);
                }
                // already signed in to that very account: the session already proves it is theirs
                if ($request->user()?->is($byEmail)) {
                    $byEmail->forceFill(['tayon_account_uid' => $uid])->save();

                    return redirect(TayonLaunchLogin::finish($byEmail, $data, $guest, 'linked'));
                }
                TayonLaunchLogin::storePending($byEmail, $data, $guest);
                Log::info('Tayon launch: confirmation needed', ['tayon_account_uid' => $uid, 'user_id' => $byEmail->id]);

                return redirect()->route('tayon.link');
            }

            $name = trim($data['first_name'].' '.$data['last_name']);
            $user = new User;
            $user->forceFill([
                'name' => mb_substr($name !== '' ? $name : Str::before($data['email'], '@'), 0, 120),
                'email' => $data['email'],
                'password' => Str::password(40),
                'locale' => $data['locale'] ?? app()->getLocale(),
                'created_via' => 'tayon',
                'tayon_account_uid' => $uid,
            ])->save();
            $outcome = 'created';
        }

        if ($why = TayonLaunchLogin::refusal($user)) {
            return $this->refused($user, $uid, $why);
        }

        return redirect(TayonLaunchLogin::finish($user, $data, $guest, $outcome));
    }

    /** GET /tayon/link/confirm/{user}/{nonce} (signed, 30 min): the emailed link, valid only in the browser session that asked for it. */
    public function confirmEmail(Request $request, User $user, string $nonce)
    {
        $pending = $request->hasValidSignature() ? TayonLaunchLogin::pending() : null;
        if (! $pending || $pending['user_id'] !== $user->id || ! hash_equals($pending['nonce'], $nonce)) {
            return $this->failed('other_session');
        }
        $url = TayonLaunchLogin::confirmPending($pending);

        return $url ? redirect($url) : $this->failed('expired');
    }

    protected function samePerson(User $current, array $data): bool
    {
        return $current->tayon_account_uid !== null
            ? $current->tayon_account_uid === $data['tayon_account_uid']
            : mb_strtolower($current->email) === $data['email'];
    }

    protected function refused(User $user, string $uid, string $why)
    {
        Log::info('Tayon launch refused', ['tayon_account_uid' => $uid, 'user_id' => $user->id, 'blocked' => $user->isBlocked(), 'admin' => (bool) $user->is_admin]);

        return $this->failed('refused', $why);
    }

    /** One friendly page with a "Back to Tayon" link. Never redirects back to Tayon on its own (that would loop). */
    public static function failed(string $kind, ?string $message = null)
    {
        $message ??= match ($kind) {
            'expired' => __('This link has expired. Open the Image Converter again from Tayon.'),
            'rate_limit' => __('Too many connections right now. Wait a minute and open the Image Converter again from Tayon.'),
            'linked_elsewhere' => __('This email is already linked to a different Tayon account. Sign in with your password instead.'),
            'other_session' => __('This confirmation link has expired or was opened in another browser. Open the Image Converter again from Tayon and use the link in the same browser.'),
            default => __('We could not connect to Tayon right now. Try again in a few minutes.'),
        };

        return response()->view('tayon.failed', [
            'message' => $message,
            'tayonUrl' => config('services.tayon_launch.app_url'),
            'title' => __('Open from Tayon'),
        ], $kind === 'rate_limit' ? 429 : 200);
    }
}
