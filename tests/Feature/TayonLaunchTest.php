<?php

namespace Tests\Feature;

use App\Livewire\Auth\TayonLink;
use App\Models\Batch;
use App\Models\TayonConnection;
use App\Models\User;
use App\Support\Limits;
use App\Support\TayonLaunchLogin;
use App\Support\TayonSession;
use App\Support\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** The Tayon launch against a faked exchange endpoint. */
class TayonLaunchTest extends TestCase
{
    use RefreshDatabase;

    protected const EXCHANGE = 'https://tayon.example.test/api/v1/free-tools/exchange';

    protected string $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->code = Str::random(64);
        Visitor::reset();
    }

    protected function profile(array $over = []): array
    {
        return array_merge([
            'tayon_account_uid' => 'Qm3xUID',
            'email' => 'ana@example.com',
            'first_name' => 'Ana',
            'last_name' => 'Souza',
            'phone' => null,
            'locale' => 'pt_BR',
            'country' => 'BR',
            'is_team_member' => false,
            'integration_key' => str_repeat('k', 40),
            'integration_key_name' => 'Image Converter (automatic connection)',
        ], $over);
    }

    protected function fakeExchange(array $over = [], int $status = 200): void
    {
        Http::fake([self::EXCHANGE => $status === 200
            ? Http::response(['success' => true, 'message' => 'OK', 'data' => $this->profile($over)])
            : Http::response(['success' => false, 'code' => 'X', 'error' => 'x'], $status)]);
    }

    protected function launch()
    {
        return $this->get('/tayon/connect?code='.$this->code);
    }

    public function test_a_new_user_is_created_signed_in_and_connected(): void
    {
        $this->fakeExchange();
        $res = $this->launch();

        $res->assertRedirect()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $user = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Ana Souza', $user->name);
        $this->assertSame('tayon', $user->created_via);
        $this->assertSame('Qm3xUID', $user->tayon_account_uid);
        $this->assertSame('pt_BR', $user->locale);
        $this->assertSame('pt_BR', session('locale'));

        $conn = $user->tayonConnections()->sole();
        $this->assertSame('tayon_launch', $conn->source);
        $this->assertSame(str_repeat('k', 40), $conn->token);
        $this->assertSame((string) $conn->id, (string) session(TayonSession::CONNECTION));
        // the perks apply right away, without a call to Tayon
        $this->assertTrue(TayonSession::connected());
        $this->assertNull(Limits::perHour(), 'no hourly limit');
        Http::assertSent(fn (Request $r) => $r->url() === self::EXCHANGE
            && $r->hasHeader('Authorization', 'Bearer test-launch-secret') && $r['code'] === $this->code);
        Http::assertSentCount(1);
    }

    public function test_a_linked_user_is_signed_in_and_the_token_is_replaced(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'locale' => 'es']);
        $user->forceFill(['tayon_account_uid' => 'Qm3xUID'])->save();
        $old = $user->tayonConnections()->create(['source' => 'tayon_launch', 'label' => 'Tayon (automatic)', 'token' => 'old-key']);
        $manual = $user->tayonConnections()->create(['label' => 'Mine', 'token' => 'manual-key']);

        $this->fakeExchange(['email' => 'renamed@example.com']);
        $this->launch()->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(str_repeat('k', 40), $old->fresh()->token);
        $this->assertSame(2, $user->tayonConnections()->count());
        $this->assertSame('manual-key', $manual->fresh()->token);
        $this->assertSame('es', session('locale'), 'a linked user keeps their own language');
    }

    public function test_a_null_key_signs_in_and_keeps_manual_connections(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $user->forceFill(['tayon_account_uid' => 'Qm3xUID'])->save();
        $manual = $user->tayonConnections()->create(['label' => 'Mine', 'token' => 'manual-key']);

        $this->fakeExchange(['integration_key' => null]);
        $this->launch()->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertSame([$manual->id], $user->tayonConnections()->pluck('id')->all());
    }

    public function test_guest_batches_are_claimed(): void
    {
        $guest = (string) Str::uuid();
        $batch = Batch::create(['uuid' => (string) Str::uuid(), 'guest_token' => $guest, 'expires_at' => now()->addHour()]);

        $this->fakeExchange();
        $this->withUnencryptedCookie(Visitor::COOKIE, $guest)->launch()->assertRedirect();

        $this->assertSame(User::where('email', 'ana@example.com')->value('id'), $batch->fresh()->user_id);
    }

    public function test_an_expired_code_shows_the_friendly_page_without_looping(): void
    {
        $this->fakeExchange(status: 404);
        $res = $this->launch();

        $res->assertOk()->assertSee('This link has expired')->assertSee('https://tayon.example.test', false);
        $this->assertGuest();
        $this->assertNull($res->headers->get('Location'));
    }

    public function test_a_malformed_code_never_reaches_tayon(): void
    {
        Http::fake();
        $this->get('/tayon/connect?code=short')->assertOk()->assertSee('This link has expired');
        $this->get('/tayon/connect')->assertOk();
        Http::assertNothingSent();
    }

    public function test_a_refused_secret_is_logged_as_an_error_without_secrets(): void
    {
        Log::spy();
        $this->fakeExchange(status: 401);
        $this->launch()->assertOk()->assertSee('We could not connect to Tayon');

        Log::shouldHaveReceived('error')->once()->withArgs(fn ($msg, $ctx = []) => ! str_contains($msg.json_encode($ctx), $this->code)
            && ! str_contains($msg.json_encode($ctx), 'test-launch-secret'));
    }

    public function test_tayon_down_shows_the_friendly_page(): void
    {
        Http::fake([self::EXCHANGE => fn () => throw new \Illuminate\Http\Client\ConnectionException('down')]);
        $this->launch()->assertOk()->assertSee('We could not connect to Tayon');
        $this->assertGuest();
    }

    public function test_a_different_signed_in_user_is_signed_out_first(): void
    {
        $other = User::factory()->create(['email' => 'bob@example.com']);
        $this->fakeExchange();
        $this->actingAs($other)->launch()->assertRedirect();

        $this->assertAuthenticatedAs(User::where('email', 'ana@example.com')->first());
    }

    public function test_the_same_signed_in_unlinked_user_is_linked_without_asking(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->fakeExchange();
        $this->actingAs($user)->launch()->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Qm3xUID', $user->fresh()->tayon_account_uid);
    }

    public function test_a_blocked_user_is_refused(): void
    {
        $blocked = User::factory()->create(['email' => 'ana@example.com']);
        $blocked->forceFill(['tayon_account_uid' => 'Qm3xUID', 'status' => 'blocked'])->save();
        $this->fakeExchange();
        $this->launch()->assertOk()->assertSee('This account has been blocked');
        $this->assertGuest();
    }

    public function test_an_admin_is_never_signed_in_by_the_launch(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $admin->forceFill(['is_admin' => true])->save();
        $this->fakeExchange(['tayon_account_uid' => 'BossUID', 'email' => 'boss@example.com']);
        $this->launch()->assertOk()->assertSee('Admin accounts cannot be opened from Tayon');
        $this->assertGuest();
        $this->assertNull($admin->fresh()->tayon_account_uid);
    }

    public function test_an_email_linked_to_another_tayon_login_is_refused(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $user->forceFill(['tayon_account_uid' => 'OtherUID'])->save();
        $this->fakeExchange();
        $this->launch()->assertOk()->assertSee('already linked to a different Tayon account');
        $this->assertGuest();
    }

    // ---- confirm once ----

    protected function pendingUser(): User
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'password' => 'right-password']);
        $this->fakeExchange();
        $this->launch()->assertRedirect(route('tayon.link'));
        $this->assertGuest();
        $this->assertIsArray(session(TayonLaunchLogin::PENDING));
        $this->assertNotSame(str_repeat('k', 40), session(TayonLaunchLogin::PENDING)['key'], 'the key is kept encrypted');

        return $user;
    }

    public function test_a_wrong_password_does_not_link(): void
    {
        $user = $this->pendingUser();
        Livewire::test(TayonLink::class)
            ->assertSee('A WebImage account already exists for ana@example.com')
            ->set('password', 'nope')->call('confirmPassword')->assertHasErrors('password');

        $this->assertGuest();
        $this->assertNull($user->fresh()->tayon_account_uid);
        $this->assertSame(0, TayonConnection::count());
    }

    public function test_the_right_password_links(): void
    {
        $user = $this->pendingUser();
        Livewire::test(TayonLink::class)->set('password', 'right-password')->call('confirmPassword')->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Qm3xUID', $user->fresh()->tayon_account_uid);
        $this->assertSame(str_repeat('k', 40), $user->tayonConnections()->sole()->token);
        $this->assertNull(session(TayonLaunchLogin::PENDING));
    }

    public function test_the_email_link_links_in_the_same_session(): void
    {
        $user = $this->pendingUser();
        Http::fake(['*' => Http::response(['ok' => true])]);
        config(['services.rexset.key' => 'test']);
        Livewire::test(TayonLink::class)->call('emailLink')->assertSet('sent', true);

        $sent = collect(Http::recorded())->map(fn ($p) => $p[0])->first(fn (Request $r) => str_contains($r->url(), 'rexset'));
        $this->assertNotNull($sent);
        $this->assertSame('ana@example.com', $sent['to']);
        preg_match('~href="([^"]+/tayon/link/confirm/[^"]+)"~', $sent['body'], $m);
        $url = html_entity_decode($m[1]);

        $this->get($url)->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Qm3xUID', $user->fresh()->tayon_account_uid);
    }

    public function test_the_email_link_does_not_work_in_another_session(): void
    {
        $user = $this->pendingUser();
        $nonce = session(TayonLaunchLogin::PENDING)['nonce'];
        $url = URL::temporarySignedRoute('tayon.link.confirm', now()->addMinutes(30), ['user' => $user->id, 'nonce' => $nonce]);

        // another browser: a fresh session without the pending link
        $this->flushSession();
        $this->get($url)->assertOk()->assertSee('opened in another browser');
        $this->assertGuest();
        $this->assertNull($user->fresh()->tayon_account_uid);
    }

    public function test_cancel_leaves_both_accounts_untouched(): void
    {
        $user = $this->pendingUser();
        Livewire::test(TayonLink::class)->call('cancel')->assertRedirect();

        $this->assertGuest();
        $this->assertNull($user->fresh()->tayon_account_uid);
        $this->assertNull(session(TayonLaunchLogin::PENDING));
        $this->assertSame(1, User::count());
    }

    public function test_the_link_page_without_a_pending_link_is_the_friendly_page(): void
    {
        $this->get('/tayon/link')->assertOk()->assertSee('This link has expired')->assertHeader('Referrer-Policy', 'no-referrer');
    }
}
