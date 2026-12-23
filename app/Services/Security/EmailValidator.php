<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Normalizer;
use Throwable;

/**
 * Email check used on sign-up, in this order:
 *   1. typo domains of big providers (gamil.com, hotmial.com, gmailcom…) → rejected, with a suggestion
 *   2. disposable / temporary domains (resources/data/disposable_domains.txt, same CC0 list) and parents
 *   3. syntax (character whitelist)
 *   4. MX record, and MX hosts of known spam traps / typosquatter networks / parked domains
 *
 * With TAYON_EMAIL_API_KEY set, the check is delegated to the Tayon email validation API
 * (one credit per call); when the key is missing or the API fails, the
 * local port below gives the same verdicts.
 *
 * @return array{valid: bool, reason: ?string, suggestion: ?string}  reason: typo|disposable|syntax|mx|other
 */
class EmailValidator
{
    protected const REAL_PROVIDERS = ['gmail.com', 'hotmail.com', 'hotmail.com.br', 'outlook.com', 'outlook.com.br', 'yahoo.com', 'yahoo.com.br', 'icloud.com', 'live.com', 'aol.com', 'bol.com.br', 'uol.com.br', 'terra.com.br'];

    protected const FUZZY = ['gmail' => 1, 'hotmail' => 2, 'outlook' => 2, 'yahoo' => 1, 'icloud' => 1];

    protected const PROTECTED_NAMES = ['email', 'ymail', 'mail', 'gmx', 'cloud', 'ucloud', 'yopmail', 'hotmart', 'bmail', 'fmail', 'kmail', 'xmail', 'gail'];

    protected const NAME_ALIASES = ['aol' => 'aol', 'a0l' => 'aol', 'bol' => 'bol', 'uol' => 'uol', 'live' => 'live', 'terra' => 'terra', '0utlook' => 'outlook', '0utl00k' => 'outlook', 'g-mail' => 'gmail'];

    protected const TYPOS = [
        'aol.com' => 'aol.cm,a0l.com,aol.co',
        'gmail.com' => 'gmail.cm,gmail.co,gmal.com,g-mail.com,gmaill.com',
        'hotmail.com' => 'hotmail.cm,hoymail.com,homail.com,hotmai.com,hotmail.co,hotmal.com,hotmil.com,hotmain.com,hatmail.com,htomail.com',
        'yahoo.com' => 'yahoo.cm,yahoo.co,yaho.com,yaoo.com,yahooo.com,yhaoo.com,ayhoo.com,dyahoo.com,ahoo.com,yhoo.com,yahool.com,yahoomail.com,tyahoo.com,yahoo.net,yshoo.com,myshoo.com,yahho.com,yaqhoo.com,ayahoo.com,yah00.com,yohoo.com,olyahoo.com,yahaoo.com,yahioo.com,yahooc.com,yahopo.com,yajoo.com,yhool.com,yyahoo.com,yayoo.com,ysahoo.com,ywhoo.com,yaghoo.com,hahoo.com,qyahoo.com,yahoo0.com,yanoo.com,yaho0o.com,yahoom.com,youhoo.com,ytahoo.com,yahoo.org,yahoop.com,yhahoo.com,yzhoo.com,iyahoo.com,y7ahoo.com,yaboo.com,yajhoo.com,yaool.com,ydhoo.com,51yahoo.com,yafoo.com,yahgoo.com,yahoord.com,yhaooo.com,yhoo.net,yuhoo.com',
        'outlook.com' => 'outlok.com,otlook.com,0utlook.com,0utl00k.com,outl00k.com,outlo0k.com,outl0ok.com,oulook.com',
    ];

    protected const SUSPICIOUS_MX = ['barracudanetworks', 'junkemailfilter', 'spamfighter.com', 'mxguardian.net', 'h-email.net', 'park-mx.above.com', 'invalid'];

    protected static ?array $disposable = null;

    public function validate(string $email): array
    {
        $email = trim($email);
        if (($key = config('services.tayon_email.key')) && ($api = $this->viaApi($email, $key)) !== null) {
            return $api;
        }

        return $this->local($email);
    }

    /** The message shown under the email field for a result of validate(), or null when it is valid. */
    public static function message(array $check): ?string
    {
        if ($check['valid']) {
            return null;
        }
        $msg = match ($check['reason']) {
            'disposable' => __('Temporary or disposable email addresses are not accepted. Please use your real email.'),
            'typo' => __('This email address looks mistyped.'),
            default => __('This email address does not seem to be able to receive email. Please check it.'),
        };
        if (! empty($check['suggestion'])) {
            $msg .= ' '.__('Did you mean :email?', ['email' => $check['suggestion']]);
        }

        return $msg;
    }

    /** contact-api.tayon.ai/api/validate-email; null when the API cannot answer (then the local check runs). */
    protected function viaApi(string $email, string $key): ?array
    {
        try {
            $res = Http::baseUrl((string) config('services.tayon_email.url'))->withToken($key)->acceptJson()->timeout(12)
                ->post('/api/validate-email', ['email' => $email]);
            $d = $res->json('data');
            if (! $res->successful() || ! is_array($d) || ! in_array($d['result'] ?? null, ['valid', 'bad'], true)) {
                Log::warning('email-validate: API unavailable', ['status' => $res->status()]);

                return null;
            }
            if ($d['result'] === 'valid') {
                return ['valid' => true, 'reason' => null, 'suggestion' => null];
            }

            return ['valid' => false, 'reason' => $this->mapReason((string) ($d['reason'] ?? '')), 'suggestion' => ($d['suggestion'] ?? null) ?: $this->suggestion($email)];
        } catch (Throwable $e) {
            Log::warning('email-validate: API error: '.$e->getMessage());

            return null;
        }
    }

    protected function mapReason(string $r): string
    {
        $r = strtolower($r);

        return match (true) {
            str_contains($r, 'typo') => 'typo',
            str_contains($r, 'disposable') => 'disposable',
            str_contains($r, 'sintax') || str_contains($r, 'syntax') => 'syntax',
            str_contains($r, 'mx') => 'mx',
            default => 'other',
        };
    }

    public function local(string $email): array
    {
        $domain = self::domainOf($email);
        $bad = fn (string $reason) => ['valid' => false, 'reason' => $reason, 'suggestion' => $this->suggestion($email)];

        if ($domain !== '' && ($fixed = self::correctDomain($domain)) !== '' && $fixed !== $domain) {
            return $bad('typo');
        }
        if ($domain !== '' && self::isDisposableDomain($domain)) {
            return $bad('disposable');
        }
        if (! self::checkSyntax($email)) {
            return $bad('syntax');
        }
        if (config('webimage.email_mx_check', true) && ! $this->checkMx(substr(strtolower($email), strrpos($email, '@') + 1))) {
            return $bad('mx');
        }

        return ['valid' => true, 'reason' => null, 'suggestion' => null];
    }

    /** "user@gmial.com" → "user@gmail.com", or null. */
    public function suggestion(string $email): ?string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0 || $at === strlen($email) - 1) {
            return null;
        }
        $user = trim(substr($email, 0, $at));
        $fixed = self::correctDomain(self::normalizeDomain(substr($email, $at + 1)));
        $s = $user.'@'.$fixed;

        return $fixed !== '' && $user !== '' && strcasecmp($s, $email) !== 0 ? $s : null;
    }

    // ------------------------------------------------------------------ local checks

    public static function checkSyntax(string $email): bool
    {
        $e = strtolower($email);
        $at = strpos($e, '@');
        if ($at === false || $at === 0 || ! str_contains($e, '.') || str_contains($e, '..') || str_contains($e, '@-') || str_contains($e, ' ')
            || str_ends_with($e, '.') || str_ends_with($e, '-')) {
            return false;
        }
        $local = substr($e, 0, $at);
        $domain = substr($e, $at + 1);

        return preg_match("/^[a-z0-9.!#$%&'*+\\-\\/=?^_`{|}~]+$/", $local) === 1
            && preg_match('/^[a-z0-9.\-]+$/', $domain) === 1;
    }

    public static function domainOf(string $email): string
    {
        $at = strrpos($email, '@');

        return $at !== false && $at < strlen($email) - 1 ? self::normalizeDomain(substr($email, $at + 1)) : '';
    }

    public static function normalizeDomain(string $d): string
    {
        $d = mb_strtolower($d);
        if (class_exists(Normalizer::class)) {
            $d = preg_replace('/\p{M}/u', '', Normalizer::normalize($d, Normalizer::FORM_D));
        }
        $d = str_replace(',', '.', preg_replace('/\s+/u', '', $d));
        while (str_contains($d, '..')) {
            $d = str_replace('..', '.', $d);
        }

        return trim($d, '.');
    }

    public static function correctDomain(string $domain): string
    {
        if ($domain === '' || in_array($domain, self::REAL_PROVIDERS, true)) {
            return $domain;
        }
        foreach (self::TYPOS as $real => $list) {
            if (in_array($domain, explode(',', $list), true)) {
                return $real;
            }
        }

        return self::suggestDomain($domain);
    }

    protected static function suggestDomain(string $domain): string
    {
        $name = $domain;
        $suffix = '';
        if (($dot = strpos($domain, '.')) !== false) {
            $name = substr($domain, 0, $dot);
            $suffix = substr($domain, $dot + 1);
        } elseif (str_ends_with($domain, 'combr') && strlen($domain) > 5) {
            $name = substr($domain, 0, -5);
            $suffix = 'com.br';
        } elseif (str_ends_with($domain, 'com') && strlen($domain) > 3) {
            $name = substr($domain, 0, -3);
            $suffix = 'com';
        }
        $suffix = self::fixSuffix($suffix);
        if ($suffix === null || ($provider = self::matchProvider($name)) === null) {
            return '';
        }
        $candidate = $provider.'.'.$suffix;
        if (! in_array($candidate, self::REAL_PROVIDERS, true) && $suffix === 'com.br') {
            $candidate = $provider.'.com';
        }

        return in_array($candidate, self::REAL_PROVIDERS, true) ? $candidate : '';
    }

    protected static function fixSuffix(string $s): ?string
    {
        if ($s === '') {
            return 'com';
        }
        if (preg_match('/^(com|con|cm|co|cim|col|cpm|vom|xom|om|cok|comn)\.?(br|bt|b|brr|br\.com)$/', $s)) {
            return 'com.br';
        }
        if (in_array($s, ['com.com', 'com.co', 'co.com'], true)) {
            return 'com';
        }
        if (preg_match('/^(com[a-z]{0,2}|con|cm|co|cim|col|cpm|vom|xom|om|cok|ocm|cmo|comm?)$/', $s)) {
            return 'com';
        }

        return null;
    }

    protected static function matchProvider(string $name): ?string
    {
        if (isset(self::NAME_ALIASES[$name])) {
            return self::NAME_ALIASES[$name];
        }
        if (strlen($name) < 4 || in_array($name, self::PROTECTED_NAMES, true)) {
            return null;
        }
        $best = null;
        $bestD = PHP_INT_MAX;
        $tie = false;
        foreach (self::FUZZY as $p => $max) {
            $d = self::damerauLevenshtein($name, $p);
            if ($d > $max || ($d > 1 && $name[0] !== $p[0])) {
                continue;
            }
            if ($d < $bestD) {
                [$best, $bestD, $tie] = [$p, $d, false];
            } elseif ($d === $bestD) {
                $tie = true;
            }
        }

        return $tie ? null : $best;
    }

    protected static function damerauLevenshtein(string $a, string $b): int
    {
        $la = strlen($a);
        $lb = strlen($b);
        $d = [];
        for ($i = 0; $i <= $la; $i++) {
            $d[$i][0] = $i;
        }
        for ($j = 0; $j <= $lb; $j++) {
            $d[0][$j] = $j;
        }
        for ($i = 1; $i <= $la; $i++) {
            for ($j = 1; $j <= $lb; $j++) {
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $d[$i][$j] = min($d[$i - 1][$j] + 1, $d[$i][$j - 1] + 1, $d[$i - 1][$j - 1] + $cost);
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $d[$la][$lb];
    }

    public static function isDisposableDomain(string $domain): bool
    {
        if (self::$disposable === null) {
            self::$disposable = [];
            $file = resource_path('data/disposable_domains.txt');
            if (is_file($file)) {
                foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
                    $l = strtolower(trim($l));
                    if ($l !== '' && $l[0] !== '#') {
                        self::$disposable[$l] = true;
                    }
                }
            }
        }
        // the domain and every parent (x.mailinator.com → mailinator.com)
        $parts = explode('.', $domain);
        for ($i = 0; $i < count($parts) - 1; $i++) {
            if (isset(self::$disposable[implode('.', array_slice($parts, $i))])) {
                return true;
            }
        }

        return false;
    }

    /** First MX host (lowest priority value), cached for a day; outlook/yahoo pass, spam-trap networks fail. */
    protected function checkMx(string $domain): bool
    {
        $mx = Cache::remember('mx:'.$domain, 86400, function () use ($domain) {
            $recs = @dns_get_record($domain.'.', DNS_MX);
            if (! $recs) {
                return '';
            }
            usort($recs, fn ($a, $b) => ($a['pri'] ?? 0) <=> ($b['pri'] ?? 0));

            return strtolower((string) ($recs[0]['target'] ?? ''));
        });
        if ($mx === '') {
            return false;
        }
        if (str_contains($mx, 'outlook.com') || str_contains($mx, 'yahoo')) {
            return true;
        }
        foreach (self::SUSPICIOUS_MX as $s) {
            if (str_contains($mx, $s)) {
                return false;
            }
        }

        return true;
    }
}
