# Email Validation

How sign-up and an email change on the account page reject mistyped, disposable and undeliverable email addresses with `App\Services\Security\EmailValidator`: the Tayon contact-api first, then a local PHP port of the same rules. Read it when a real user can't sign up, or before changing the rules.

---

## Where it runs

In two places. `App\Livewire\Auth\Register::register()`, in this order:

1. The email is lower-cased and trimmed; `validate()` checks `name`, `email` (`required|email|max:190|unique:users,email`) and `password` (min 8).
2. `passesBotCheck('register')` ([BOT-PROTECTION.md](BOT-PROTECTION.md)).
3. `app(EmailValidator::class)->validate($this->email)`.
4. The `register:{ip}` rate limit (5 per hour), then the user is created.

The email check runs after the bot check, so bots never spend an API credit.

`App\Livewire\Account\Profile::saveProfile()`, only when the email changes: after the field validation and the current-password check (`emailPassword`), `validate($email)` runs and `EmailValidator::message()` becomes the `email` error ([../accounts/AUTH.md](../accounts/AUTH.md#account-page)).

## Result shape

`validate(string $email): array` returns:

| Key | Type | Values |
|---|---|---|
| `valid` | bool | |
| `reason` | ?string | `typo`, `disposable`, `syntax`, `mx`, `other` (null when valid) |
| `suggestion` | ?string | a corrected address such as `maria@gmail.com`, or null |

## Messages: `EmailValidator::message(array $check): ?string`

Builds the error for a `validate()` result; null when `valid`. Register and Profile both use it.

| `reason` | Error on the `email` field |
|---|---|
| `disposable` | "Temporary or disposable email addresses are not accepted. Please use your real email." |
| `typo` | "This email address looks mistyped." |
| anything else (`syntax`, `mx`, `other`) | "This email address does not seem to be able to receive email. Please check it." |

When `suggestion` is set, " Did you mean :email?" is appended (`maria@gmial.com` → "…Did you mean maria@gmail.com?").

## Step 1: Tayon contact-api

| Setting | Config | Env |
|---|---|---|
| Base URL | `services.tayon_email.url` | `TAYON_EMAIL_API_URL` (default `https://contact-api.tayon.ai`) |
| Key | `services.tayon_email.key` | `TAYON_EMAIL_API_KEY` |

With a key, `viaApi()` sends `POST /api/validate-email` with JSON `{"email": "…"}`, `Authorization: Bearer <key>`, `Accept: application/json`, 12 s timeout. Each call costs **one Tayon `email_validation` credit**, charged to the account that owns the key (a Tayon Integration Key).

- `data.result === 'valid'` → valid.
- `data.result === 'bad'` → invalid; `reason` comes from `mapReason(data.reason)`, `suggestion` from `data.suggestion`, or from the local `suggestion()` when the API gives none.
- Anything else (non-2xx, no `data`, an unknown `result`, an exception) logs `email-validate: API unavailable` / `email-validate: API error: …` and returns null, so the local check decides.

`mapReason()` lower-cases the API text and matches substrings in this order:

| Contains | Reason |
|---|---|
| `typo` | `typo` |
| `disposable` | `disposable` |
| `sintax` or `syntax` | `syntax` |
| `mx` | `mx` |
| otherwise | `other` |

## Step 2: the local port (`local()`)

Runs when there is no key or the API can't answer. Checks in order; the first failure wins, and every failure carries `suggestion($email)`:

| # | Check | Reason |
|---|---|---|
| 1 | `correctDomain(domainOf($email))` returns a different, non-empty domain | `typo` |
| 2 | `isDisposableDomain($domain)` | `disposable` |
| 3 | `checkSyntax($email)` fails | `syntax` |
| 4 | `config('webimage.email_mx_check')` is on and `checkMx($domain)` fails (domain = after the last `@`, `strrpos`, like `domainOf()`) | `mx` |

### Typo domains
- `REAL_PROVIDERS` (never corrected): `gmail.com`, `hotmail.com`, `hotmail.com.br`, `outlook.com`, `outlook.com.br`, `yahoo.com`, `yahoo.com.br`, `icloud.com`, `live.com`, `aol.com`, `bol.com.br`, `uol.com.br`, `terra.com.br`.
- `TYPOS`: explicit misspellings for `aol.com`, `gmail.com`, `hotmail.com`, `yahoo.com` (about 60 variants) and `outlook.com`.
- `suggestDomain()` splits the domain into name and suffix (also handles a missing dot: `gmailcom`, `hotmailcombr`), repairs the suffix with `fixSuffix()` (`con`, `cm`, `co`, `cpm`… → `com`; `com.bt`, `cm.br`… → `com.br`), and matches the name with `matchProvider()`:
  - `NAME_ALIASES` first (`a0l` → `aol`, `0utlook` → `outlook`, `g-mail` → `gmail`, …);
  - names shorter than 4 characters and `PROTECTED_NAMES` (`email`, `ymail`, `mail`, `gmx`, `cloud`, `yopmail`, `hotmart`, `gail`, …) are never corrected;
  - otherwise a Damerau-Levenshtein distance against `FUZZY` (`gmail` ≤1, `hotmail` ≤2, `outlook` ≤2, `yahoo` ≤1, `icloud` ≤1); a distance above 1 also needs the same first letter; a tie gives no match.
  - A `.com.br` candidate that isn't a real provider falls back to `.com`.
- `normalizeDomain()` lower-cases, strips accents (`Normalizer` FORM_D), removes whitespace, turns commas into dots, collapses `..` and trims dots.
- `suggestion()` rebuilds `user@<corrected domain>` and returns null when nothing changed.

### Disposable domains
`resources/data/disposable_domains.txt` (one domain per line, `#` comments allowed; CC0 list) is loaded once per process into a static set. The domain **and every parent** is checked, so `x.mailinator.com` matches `mailinator.com`. To block a new provider, add a line to that file.

### Syntax
`checkSyntax()` fails on: no `@`, `@` first, no dot, `..`, `@-`, a space, a trailing `.` or `-`. The local part must match ``[a-z0-9.!#$%&'*+\-/=?^_`{|}~]+`` and the domain `[a-z0-9.\-]+` (no IDN).

### MX
`checkMx()` reads the MX records with `dns_get_record($domain.'.', DNS_MX)`, takes the host with the lowest priority value and caches it for 24 h under `mx:{domain}`.
- No MX record → fail.
- A host containing `outlook.com` or `yahoo` → pass.
- A host containing one of `SUSPICIOUS_MX` → fail: `barracudanetworks`, `junkemailfilter`, `spamfighter.com`, `mxguardian.net`, `h-email.net`, `park-mx.above.com`, `invalid`.
- Otherwise pass.

`webimage.email_mx_check` (env `WI_EMAIL_MX_CHECK`, default true) turns the MX step off; `phpunit.xml` turns it off for tests.

## Tests

`tests/Feature/BotProtectionTest.php`:
- `test_disposable_and_typo_emails_are_rejected`: `mailinator.com`, a subdomain of it, and `gmial.com` with the `gmail.com` suggestion.
- `test_email_validator_port`: `local()` and `suggestion()` cases (`hotmial.com`, `gmailcom`, `hotmail.combr`, `yopmail.com` disposable but not a typo, syntax errors, a valid `.com.br`).
- `test_email_validation_uses_the_tayon_api_when_configured`: the API's `invalid mx server` maps to `mx`; a 500 falls back to the local check.

`tests/Feature/ConverterFlowTest.php`: `test_changing_the_email_needs_the_password_and_a_real_address` (profile email change without the password, then with a disposable address, then valid).

## Troubleshooting

| Symptom | Cause / fix |
|---|---|
| A real company domain is refused as "cannot receive email" | Its first MX host matches `SUSPICIOUS_MX`, or DNS had no MX at the time (cached 24 h). Check `dig MX domain`, then `php artisan cache:forget mx:domain` (file cache) |
| A domain is refused as disposable | It (or a parent) is in `resources/data/disposable_domains.txt` |
| Validation is slow | The API timeout is 12 s; `email-validate: API …` warnings in the daily log mean the API is failing and the local check runs |
| Credits drain | Each sign-up attempt that passes the bot check calls the API once |
