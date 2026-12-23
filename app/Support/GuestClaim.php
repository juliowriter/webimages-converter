<?php

namespace App\Support;

use App\Models\Batch;
use App\Models\User;

/** Moves what an anonymous browser created into the account it signs into. */
class GuestClaim
{
    public static function claim(User $user, ?string $guestToken): int
    {
        if (! $guestToken) {
            return 0;
        }

        $mine = fn () => Batch::whereNull('user_id')->where('guest_token', $guestToken);
        // accounts keep files longer: extend the expiry of batches that still have their files
        $mine()->whereNull('purged_at')->update(['expires_at' => now()->addMinutes(Limits::retentionMinutes(true))]);

        return $mine()->update(['user_id' => $user->id, 'guest_token' => null]);
    }
}
