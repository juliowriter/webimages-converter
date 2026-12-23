<?php

namespace App\Services\Tayon;

/** Trades a one-time launch code from app.tayon.ai for the user's profile and Integration Key. */
interface TayonLaunch
{
    /**
     * @return array{tayon_account_uid: string, email: string, first_name: string, last_name: string, locale: ?string, integration_key: ?string}
     *
     * @throws TayonLaunchException
     */
    public function exchange(string $code): array;
}
