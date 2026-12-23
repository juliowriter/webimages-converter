<?php

namespace App\Http\Controllers;

use App\Services\Security\Turnstile;
use App\Support\HumanCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The converter's Turnstile gate: a guest proves once (per 3 h) that they are human before uploading. */
class HumanCheckController extends Controller
{
    public function store(Request $request, Turnstile $turnstile): JsonResponse
    {
        if (HumanCheck::looksScripted($request)) {
            HumanCheck::logBlocked('human-check', 'scripted');

            return response()->json(['ok' => false], 403);
        }
        if (! $turnstile->verify((string) $request->input('token'), $request->ip(), 'upload')) {
            return response()->json(['ok' => false, 'error' => __('Please confirm you are human and try again.')], 422);
        }
        HumanCheck::markHuman();

        return response()->json(['ok' => true]);
    }
}
