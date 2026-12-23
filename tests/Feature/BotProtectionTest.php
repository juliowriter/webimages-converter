<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Converter;
use App\Models\Batch;
use App\Models\User;
use App\Services\Security\EmailValidator;
use App\Support\HumanCheck;
use App\Support\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class BotProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function turnstileOn(bool $passes = true): void
    {
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret']);
        Http::swap(new \Illuminate\Http\Client\Factory); // drop earlier stubs
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => $passes])]);
    }

    protected function register(array $extra = [])
    {
        return Livewire::test(Register::class)
            ->set('name', 'Ana')->set('email', $extra['email'] ?? 'ana@gmail.com')->set('password', 'secret-pass-1')
            ->set('website', $extra['website'] ?? '')->set('turnstileToken', $extra['token'] ?? 'tok')
            ->call('register');
    }

    public function test_honeypot_blocks_sign_up(): void
    {
        $this->register(['website' => 'http://spam.example'])->assertHasErrors('email');
        $this->assertSame(0, User::count());
    }

    public function test_too_fast_submission_is_blocked(): void
    {
        config(['webimage.min_form_seconds' => 5]);
        $this->register()->assertHasErrors('email');
        $this->assertSame(0, User::count());
    }

    public function test_turnstile_failure_blocks_and_success_passes(): void
    {
        $this->turnstileOn(false);
        $this->register()->assertHasErrors('email');
        $this->assertSame(0, User::count());

        $this->turnstileOn(true);
        $this->register()->assertHasNoErrors();
        $this->assertSame(1, User::count());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'siteverify') && $r['secret'] === 'secret' && $r['response'] === 'tok');
    }

    public function test_turnstile_on_login(): void
    {
        $this->turnstileOn(false);
        User::factory()->create(['email' => 'bo@gmail.com', 'password' => 'secret-pass-1']);
        Livewire::test(Login::class)->set('email', 'bo@gmail.com')->set('password', 'secret-pass-1')->call('authenticate')->assertHasErrors('email');
        $this->assertGuest();
    }

    public function test_turnstile_runs_once_per_session_and_the_widget_then_disappears(): void
    {
        $this->turnstileOn(true);
        User::factory()->create(['email' => 'bo@gmail.com', 'password' => 'secret-pass-1']);
        $cloudflare = fn () => collect(Http::recorded())->filter(fn ($r) => str_contains($r[0]->url(), 'cloudflare'))->count();

        $lw = Livewire::test(Login::class)->assertSeeHtml('wi-turnstile');
        // a wrong password after passing: refused for the password, the check is not run again
        $lw->set('email', 'bo@gmail.com')->set('password', 'wrong-pass-1')->set('turnstileToken', 'tok')->call('authenticate')
            ->assertHasErrors('email')->assertDontSeeHtml('wi-turnstile')->assertNotDispatched('turnstile-reset');
        $this->assertSame(1, $cloudflare());
        $lw->set('password', 'secret-pass-1')->set('turnstileToken', '')->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticated();
        $this->assertSame(1, $cloudflare());
    }

    public function test_passing_the_converter_check_also_covers_the_forms(): void
    {
        $this->turnstileOn(false); // Cloudflare would refuse: it must not be asked
        HumanCheck::markHuman();
        Livewire::test(Register::class)->assertDontSeeHtml('wi-turnstile');
        $this->register(['token' => ''])->assertHasNoErrors();
        $this->assertSame(1, User::count());
        Http::assertNothingSent();
    }

    public function test_disposable_and_typo_emails_are_rejected(): void
    {
        $this->register(['email' => 'x@mailinator.com'])->assertHasErrors('email');
        $this->register(['email' => 'x@sub.mailinator.com'])->assertHasErrors('email');
        $c = $this->register(['email' => 'maria@gmial.com'])->assertHasErrors('email');
        $this->assertStringContainsString('maria@gmail.com', $c->errors()->first('email'));
        $this->assertSame(0, User::count());
    }

    public function test_email_validator_port(): void
    {
        $v = app(EmailValidator::class);
        $this->assertTrue($v->local('ana.silva+tag@gmail.com')['valid']);
        $this->assertSame('typo', $v->local('a@hotmial.com')['reason']);
        $this->assertSame('a@hotmail.com', $v->local('a@hotmial.com')['suggestion']);
        $this->assertSame('a@gmail.com', $v->suggestion('a@gmailcom'));
        $this->assertSame('a@hotmail.com.br', $v->suggestion('a@hotmail.combr'));
        $this->assertNull($v->suggestion('a@yopmail.com')); // protected name, not a typo of hotmail
        $this->assertSame('disposable', $v->local('a@yopmail.com')['reason']);
        $this->assertSame('syntax', $v->local('a b@site.com')['reason']);
        $this->assertSame('syntax', $v->local('a@site..com')['reason']);
        $this->assertTrue($v->local('a@my-company.com.br')['valid']);
    }

    public function test_email_validation_uses_the_tayon_api_when_configured(): void
    {
        config(['services.tayon_email.key' => 'k', 'services.tayon_email.url' => 'https://contact-api.example.test']);
        Http::fake(['contact-api.example.test/api/validate-email' => Http::response(['success' => true, 'data' => ['result' => 'bad', 'reason' => 'invalid mx server']])]);
        $r = app(EmailValidator::class)->validate('a@nowhere-xyz.com');
        $this->assertFalse($r['valid']);
        $this->assertSame('mx', $r['reason']);
        Http::assertSent(fn ($req) => $req->hasHeader('Authorization', 'Bearer k') && $req['email'] === 'a@nowhere-xyz.com');

        // API down -> the local checks decide
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response('oops', 500)]);
        $this->assertTrue(app(EmailValidator::class)->validate('ana@gmail.com')['valid']);
    }

    public function test_scripted_uploads_are_refused(): void
    {
        $guest = (string) Str::uuid();
        Visitor::setGuestToken($guest);
        $b = new Batch(['status' => 'draft']);
        $b->fillOwner();
        $b->save();
        $file = UploadedFile::fake()->image('a.jpg', 50, 50);
        $this->withUnencryptedCookie(Visitor::COOKIE, $guest)
            ->post(route('batches.upload', $b->uuid), ['file' => $file], ['Accept' => 'application/json', 'User-Agent' => 'python-requests/2.31'])
            ->assertForbidden();
    }

    public function test_guest_must_pass_turnstile_before_uploading(): void
    {
        $this->turnstileOn(true);
        $guest = (string) Str::uuid();
        Visitor::setGuestToken($guest);
        $b = new Batch(['status' => 'draft']);
        $b->fillOwner();
        $b->save();

        $this->withUnencryptedCookie(Visitor::COOKIE, $guest)
            ->post(route('batches.upload', $b->uuid), ['file' => UploadedFile::fake()->image('a.jpg', 50, 50)], ConverterFlowTest::BROWSER)
            ->assertForbidden()->assertJsonPath('human', false);

        $this->withUnencryptedCookie(Visitor::COOKIE, $guest)->postJson(route('human-check'), ['token' => 'tok'], ConverterFlowTest::BROWSER)->assertOk();
        $this->assertTrue(HumanCheck::isHuman());
        $this->withUnencryptedCookie(Visitor::COOKIE, $guest)
            ->post(route('batches.upload', $b->uuid), ['file' => UploadedFile::fake()->image('a.jpg', 50, 50)], ConverterFlowTest::BROWSER)
            ->assertOk();
    }

    public function test_a_connected_tayon_account_counts_as_human(): void
    {
        $this->turnstileOn(true);
        $this->assertTrue(HumanCheck::required());
        session([\App\Support\TayonSession::KEY => 'demo-key-123456']);
        $this->assertFalse(HumanCheck::required());
    }

    public function test_public_pages_never_load_turnstile(): void
    {
        $this->turnstileOn(true);
        foreach (['/', '/pt-br', '/jpg-to-webp', '/how-it-works'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            // the loader only injects the script when a protected action needs it
            $this->assertDoesNotMatchRegularExpression('~<script[^>]+src="https://challenges\.cloudflare\.com~', $html);
            $this->assertStringNotContainsString('X-Robots-Tag', $html);
        }
        $this->get('/')->assertHeaderMissing('X-Robots-Tag');
    }
}
