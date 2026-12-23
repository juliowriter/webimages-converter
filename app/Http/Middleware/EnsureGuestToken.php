<?php

namespace App\Http\Middleware;

use App\Support\Visitor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Gives every browser a long-lived anonymous id so guests own their batches (cookie wi_guest). */
class EnsureGuestToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie(Visitor::COOKIE);
        if (! is_string($token) || ! Str::isUuid($token)) {
            $token = (string) Str::uuid();
            Cookie::queue(Cookie::make(Visitor::COOKIE, $token, 60 * 24 * 365 * 2, null, null, null, true, false, 'lax'));
        }
        Visitor::setGuestToken($token);

        return $next($request);
    }
}
