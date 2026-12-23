<?php

namespace Tests\Feature;

use App\Livewire\Auth\Register;
use App\Livewire\Converter;
use App\Livewire\TayonPanel;
use App\Models\Batch;
use App\Models\Image;
use App\Models\User;
use App\Support\TayonSession;
use App\Support\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Imagick;
use ImagickPixel;
use Livewire\Livewire;
use Tests\TestCase;

class ConverterFlowTest extends TestCase
{
    use RefreshDatabase;

    protected string $guest;

    public const BROWSER = ['Accept' => 'application/json', 'Accept-Language' => 'en-US,en;q=0.9', 'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'webimage.work_dir' => 'work-testing',
            'services.tayon.fake_dir' => storage_path('framework/testing/fake-tayon'),
        ]);
        File::deleteDirectory(storage_path('app/private/work-testing'));
        RateLimiter::clear('x');
        $this->guest = (string) Str::uuid();
        Visitor::setGuestToken($this->guest);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/private/work-testing'));
        Visitor::reset();
        parent::tearDown();
    }

    protected function jpeg(string $name = 'My Photo.jpg', int $w = 800, int $h = 600): UploadedFile
    {
        $im = new Imagick;
        $im->newImage($w, $h, new ImagickPixel('#3366cc'));
        $im->setImageFormat('jpeg');

        return UploadedFile::fake()->createWithContent($name, $im->getImageBlob());
    }

    protected function newBatch(): Batch
    {
        $uuid = Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(Converter::class)->instance()->ensureBatch();

        return Batch::where('uuid', $uuid)->firstOrFail();
    }

    protected function upload(Batch $b, ?UploadedFile $f = null)
    {
        return $this->withUnencryptedCookie(Visitor::COOKIE, $this->guest)
            ->post(route('batches.upload', $b->uuid), ['file' => $f ?? $this->jpeg()], self::BROWSER);
    }

    protected function convert(Batch $b)
    {
        Visitor::setGuestToken($this->guest); // HTTP requests in between reset the static visitor

        return Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(Converter::class, ['batch' => $b->fresh()])->call('convert');
    }

    public function test_guest_uploads_converts_and_downloads(): void
    {
        $b = $this->newBatch();
        $this->upload($b)->assertOk()->assertJson(['ok' => true]);

        $img = $b->images()->first();
        $this->assertSame('pending', $img->status);
        $this->assertSame([800, 600], [$img->width, $img->height]);
        $this->assertTrue($img->hasPreview(), 'preview is made by the (sync) queue');

        $b->update(['settings' => ['resize' => ['mode' => 'width', 'width' => 400], 'sizes' => [200]]]);
        $this->convert($b)->assertHasNoErrors();

        $img->refresh();
        $this->assertSame('done', $img->status);
        $this->assertSame(['my-photo.webp', 'my-photo-200w.webp'], $img->outputs->pluck('filename')->all());
        $this->assertSame('done', $b->fresh()->status);
        $this->assertGreaterThan(0, $b->fresh()->bytes_out);

        $main = $img->mainOutput();
        $this->withUnencryptedCookie(Visitor::COOKIE, $this->guest)->get($main->url(true))
            ->assertOk()->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('Content-Disposition', 'attachment; filename=my-photo.webp');
        $this->withUnencryptedCookie(Visitor::COOKIE, $this->guest)->get(route('batches.zip', $b->uuid))
            ->assertOk()->assertHeader('Content-Type', 'application/zip');

        // another browser cannot see it
        $this->withUnencryptedCookie(Visitor::COOKIE, (string) Str::uuid())->get($main->url())->assertNotFound();
        $this->withUnencryptedCookie(Visitor::COOKIE, (string) Str::uuid())->get(route('batches.show', $b->uuid))->assertNotFound();

        // converting again with the same settings does nothing
        $this->convert($b)->assertSet('notice', __('Nothing to convert: the images are already converted with these settings.'));
    }

    public function test_upload_rejects_bad_files_and_enforces_batch_limits(): void
    {
        config(['webimage.limits.guest.max_files' => 1, 'webimage.limits.guest.max_mb' => 1]);
        $b = $this->newBatch();
        $this->upload($b, UploadedFile::fake()->createWithContent('x.jpg', 'not an image'))->assertStatus(422);
        $this->upload($b, UploadedFile::fake()->create('big.jpg', 2048, 'image/jpeg'))->assertStatus(422);
        $this->upload($b)->assertOk();
        $this->upload($b)->assertStatus(422)->assertJsonPath('ok', false);
        $this->assertSame(1, $b->images()->count());
    }

    public function test_hourly_limits_guest_account_and_tayon(): void
    {
        config(['webimage.limits.guest.per_hour' => 1]);
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        $this->upload($b, $this->jpeg('second.jpg'))->assertOk();

        $c = $this->convert($b);
        $this->assertStringContainsString('1 per hour', $c->get('notice'));
        $this->assertSame(0, $b->images()->where('status', 'done')->count());

        // a connected Tayon account removes the hourly limit
        session([TayonSession::KEY => 'demo-key-123456']);
        $this->convert($b);
        $this->assertSame(2, $b->images()->where('status', 'done')->count());
    }

    public function test_account_limit_is_50_per_hour(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertSame(50, \App\Support\Limits::perHour());
        $this->assertSame(50, \App\Support\Limits::maxFiles());
        auth()->logout();
        $this->assertSame(20, \App\Support\Limits::perHour());
        $this->assertSame(10, \App\Support\Limits::maxFiles());
    }

    public function test_per_image_overrides_and_editor_scope_all(): void
    {
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        $img = $b->images()->first();

        $lw = Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(Converter::class, ['batch' => $b]);
        $lw->call('saveEdit', $img->uuid, 'image', [
            'crop' => ['aspect' => 'free', 'rect' => ['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5]],
            'adjust' => ['grayscale' => true],
            'overlays' => [['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 0.5, 'opacity' => 50]],
        ]);
        $this->assertSame(0.5, $img->fresh()->overrides['crop']['rect']['w']);

        $lw->call('saveEdit', $img->uuid, 'all', ['crop' => ['aspect' => '16:9'], 'overlays' => [['type' => 'full']]]);
        $s = $b->fresh()->settings;
        $this->assertSame('16:9', $s['crop']['aspect']);
        $this->assertNull($s['crop']['rect']);
        $this->assertCount(1, $s['overlays']);

        $lw->call('convert');
        $out = $img->fresh()->mainOutput();
        $this->assertSame([400, 300], [$out->width, $out->height]); // the image's own crop wins
    }

    public function test_presets(): void
    {
        $lw = Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(Converter::class)->call('applyPreset', 'og');
        $this->assertSame('og', $lw->get('settings')['crop']['aspect']);

        $u = User::factory()->create();
        $this->actingAs($u);
        Livewire::test(Converter::class)->call('applyPreset', 'hero')->set('presetName', 'My hero')->call('savePreset')->assertHasNoErrors();
        $p = $u->presets()->first();
        $this->assertSame('My hero', $p->name);
        $this->assertCount(1, $p->settings['overlays']);
        Livewire::test(Converter::class)->call('applyPreset', 'u:'.$p->id)->assertSet('settings.crop.aspect', 'hero');
    }

    public function test_signing_up_claims_guest_batches(): void
    {
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(Register::class)
            ->set('name', 'Ana')->set('email', 'ana@example.com')->set('password', 'secret-pass-1')
            ->call('register');
        $b->refresh();
        $this->assertSame(User::where('email', 'ana@example.com')->value('id'), $b->user_id);
        $this->assertNull($b->guest_token);
        $this->assertTrue($b->expires_at->gt(now()->addHours(20)));
    }

    public function test_prune_deletes_expired_files_and_keeps_rows(): void
    {
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        $this->convert($b);
        $this->assertDirectoryExists($b->dir());

        $b->update(['expires_at' => now()->subMinute()]);
        $this->artisan('webimage:prune')->assertSuccessful();
        $b->refresh();
        $this->assertNotNull($b->purged_at);
        $this->assertDirectoryDoesNotExist($b->dir());
        $this->assertSame(1, $b->images()->count());
        $this->assertNull($b->images()->first()->path_original);
        $this->withUnencryptedCookie(Visitor::COOKIE, $this->guest)->get(route('batches.zip', $b->uuid))->assertStatus(410);
    }

    public function test_convert_button_says_what_will_be_converted(): void
    {
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        $lw = fn () => Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(Converter::class, ['batch' => $b->fresh()]);
        $lw()->assertSee('Convert to WebP');
        $this->convert($b);
        $lw()->assertSee('All images converted')->assertDontSee('Convert again');

        // a new image: only it is converted
        Visitor::setGuestToken($this->guest);
        $this->upload($b, $this->jpeg('second.jpg'))->assertOk();
        $lw()->assertSee('Convert 1 new image');
        // a changed setting: the converted image needs the new settings too
        $b->update(['settings' => ['output' => ['quality' => 60]]]);
        $lw()->assertSee('Convert 2 images');
        $this->convert($b);
        $this->assertSame(2, $b->images()->where('status', 'done')->count());
        $b->update(['settings' => ['output' => ['quality' => 70]]]);
        $lw()->assertSee('Apply the new settings to 2 images');
    }

    public function test_a_busy_batch_refuses_uploads_settings_and_tayon_adds(): void
    {
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        $b->update(['status' => 'queued', 'settings' => ['output' => ['quality' => 80]]]);

        Visitor::setGuestToken($this->guest);
        $this->upload($b, $this->jpeg('late.jpg'))->assertStatus(409);
        $this->assertSame(1, $b->images()->count());

        Visitor::setGuestToken($this->guest);
        session([TayonSession::KEY => 'demo-key-123456']);
        Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(Converter::class, ['batch' => $b->fresh()])
            ->set('settings.output.quality', 40)
            ->assertSet('settings.output.quality', 80)
            ->call('applyPreset', 'web')
            ->call('addFromTayon', [['uid' => 'x1', 'title' => 'late', 'ext' => 'jpg']]);
        $this->assertSame(80, $b->fresh()->settings['output']['quality']);
        $this->assertSame(1, $b->images()->count());
    }

    public function test_prune_releases_stuck_batches_and_deleting_a_user_deletes_files(): void
    {
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        $b->images()->update(['status' => 'queued', 'updated_at' => now()->subHours(7)]);
        $b->forceFill(['status' => 'queued', 'submitted_at' => now()])->save();
        \Illuminate\Support\Facades\DB::table('batches')->where('id', $b->id)->update(['updated_at' => now()->subHours(7)]);
        $this->artisan('webimage:prune')->assertSuccessful();
        $this->assertSame('failed', $b->fresh()->status);

        $u = User::factory()->create();
        $mine = Batch::create(['user_id' => $u->id, 'status' => 'draft', 'settings' => []]);
        File::ensureDirectoryExists($mine->dir().'/src');
        $u->deleteWithFiles();
        $this->assertDirectoryDoesNotExist($mine->dir());
        $this->assertNull(Batch::find($mine->id));
    }

    public function test_a_revoked_tayon_key_stops_counting_as_connected(): void
    {
        session([TayonSession::KEY => 'demo-key-123456']);
        $this->assertTrue(TayonSession::connected());
        $this->assertNull(\App\Support\Limits::perHour());
        session([TayonSession::KEY => 'invalid']); // the demo library rejects this key like a revoked one
        $this->assertFalse(TayonSession::connected());
        $this->assertNull(session(TayonSession::KEY));
        $this->assertSame(20, \App\Support\Limits::perHour());
    }

    public function test_changing_the_email_needs_the_password_and_a_real_address(): void
    {
        $u = User::factory()->create(['email' => 'ana@gmail.com', 'password' => 'secret-pass-1']);
        $this->actingAs($u);
        $lw = Livewire::test(\App\Livewire\Account\Profile::class)->set('email', 'ana2@gmail.com')->call('saveProfile')
            ->assertHasErrors('emailPassword');
        $this->assertSame('ana@gmail.com', $u->fresh()->email);
        $lw->set('emailPassword', 'secret-pass-1')->set('email', 'ana@mailinator.com')->call('saveProfile')->assertHasErrors('email');
        $this->assertSame('ana@gmail.com', $u->fresh()->email);
        $lw->set('email', 'ana2@gmail.com')->call('saveProfile')->assertHasNoErrors();
        $this->assertSame('ana2@gmail.com', $u->fresh()->email);
        // name or language only: no password needed
        Livewire::test(\App\Livewire\Account\Profile::class)->set('name', 'Ana B')->call('saveProfile')->assertHasNoErrors();
    }

    public function test_queue_retry_after_is_longer_than_every_job_timeout(): void
    {
        $retry = config('queue.connections.database.retry_after');
        foreach ([\App\Jobs\MakePreview::class, \App\Jobs\ProcessImage::class, \App\Jobs\ImportFromTayon::class, \App\Jobs\SaveToTayon::class] as $job) {
            $timeout = (new \ReflectionClass($job))->getProperty('timeout')->getDefaultValue();
            $this->assertGreaterThan($timeout, $retry, "$job: a running job would be handed to a second worker");
        }
    }

    public function test_tayon_pick_import_and_save(): void
    {
        $panel = Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(TayonPanel::class)
            ->call('openPanel', 'pick')
            ->set('tokenInput', 'invalid')->call('connect')->assertHasErrors('tokenInput')
            ->set('tokenInput', 'demo-key-123456')->call('connect')->assertSet('connected', true);
        $items = $panel->get('items');
        $this->assertNotEmpty($items);
        $panel->call('toggle', $items[0]['uid'])->call('addSelected')->assertDispatched('tayon-picked');

        $b = $this->newBatch();
        Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(Converter::class, ['batch' => $b])
            ->call('addFromTayon', [$items[0]]);
        $img = $b->images()->first();
        $this->assertSame('tayon', $img->source);
        $this->assertSame('pending', $img->status, (string) $img->error); // downloaded by the (sync) queue
        $this->assertTrue($img->hasPreview());

        $this->convert($b);
        $this->assertSame('done', $img->fresh()->status);

        Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(TayonPanel::class, ['batchUuid' => $b->uuid])
            ->call('openPanel', 'save', $b->uuid)->set('saveFolder', '')->set('newFolder', 'WebImage')->call('save');
        $this->assertNotNull($img->fresh()->mainOutput()->tayon_saved_uid);
    }

    public function test_view_only_tayon_key_cannot_save(): void
    {
        $this->app->bind(\App\Services\Tayon\TayonMedia::class, fn () => new class extends \App\Services\Tayon\FakeTayonMedia
        {
            public function me(string $token): array
            {
                return ['can_upload' => false] + parent::me($token);
            }
        });
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        $this->convert($b);
        session([\App\Support\TayonSession::KEY => 'demo-key-123456']);
        Livewire::withCookie(Visitor::COOKIE, $this->guest)->test(TayonPanel::class, ['batchUuid' => $b->uuid])
            ->call('openPanel', 'save', $b->uuid)->assertSet('canUpload', false)
            ->assertSee(__('This Tayon key can only view the Media library. Ask the account owner for editor access, or use another key.'))
            ->call('save')->assertSet('saving', false);
        $this->assertNull($b->images()->first()->mainOutput()->tayon_saved_uid);
    }

    public function test_pages_render(): void
    {
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        $this->withUnencryptedCookie(Visitor::COOKIE, $this->guest)->get(route('batches.show', $b->uuid))->assertOk()->assertSee('My Photo.jpg');
        $this->withUnencryptedCookie(Visitor::COOKIE, $this->guest)->get('/history')->assertOk()->assertSee(route('batches.show', $b->uuid), false);
        $this->get('/darken-image-for-text')->assertOk()->assertSee('wiConverter', false);
    }

    public function test_admin_pages(): void
    {
        $b = $this->newBatch();
        $this->upload($b)->assertOk();
        $this->convert($b);
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);
        foreach (['/admin', '/admin/users', '/admin/users/'.$admin->id, '/admin/batches', '/admin/batches/'.$b->id, '/admin/queue', '/admin/promos'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->actingAs(User::factory()->create());
        $this->get('/admin')->assertNotFound();
    }
}
