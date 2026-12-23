<?php

use App\Http\Controllers\FileController;
use App\Http\Controllers\HumanCheckController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\TayonLaunchController;
use App\Http\Middleware\PrivateNoReferrer;
use App\Http\Controllers\UploadController;
use App\Http\Middleware\SetLocale;
use App\Livewire;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// ---- public, indexable pages: one URL per page and locale (see App\Support\Seo) ----
foreach (Seo::PAGES as $page => $paths) {
    foreach ($paths as $locale => $path) {
        Route::get($path === '' ? '/' : $path, [MarketingController::class, 'page'])
            ->name($page === 'home' && $locale === 'en' ? 'home' : "seo.$page.$locale")
            ->defaults('seo_page', $page)
            ->defaults('seo_locale', $locale);
    }
}
Route::get('/sitemap.xml', [MarketingController::class, 'sitemap'])->name('sitemap');
Route::get('/llms.txt', [MarketingController::class, 'llms'])->name('llms');
Route::get('/llms-full.txt', [MarketingController::class, 'llmsFull'])->name('llms.full');

// ---- the converter (guests and accounts) ----
Route::get('/b/{batch:uuid}', [MarketingController::class, 'batch'])->name('batches.show');
Route::post('/b/{batch:uuid}/upload', [UploadController::class, 'store'])->middleware('throttle:uploads')->name('batches.upload');
Route::post('/human-check', [HumanCheckController::class, 'store'])->middleware('throttle:20,1')->name('human-check');
Route::get('/b/{batch:uuid}/zip', [FileController::class, 'zip'])->name('batches.zip');
Route::get('/img/{image:uuid}/preview', [FileController::class, 'preview'])->name('images.preview');
Route::get('/img/{image:uuid}/out/{output}', [FileController::class, 'output'])->whereNumber('output')->name('outputs.show');
Route::get('/history', Livewire\History\Index::class)->name('history');
Route::get('/fake-tayon/{file}', [FileController::class, 'fakeTayon'])->where('file', '[a-z0-9_-]+\.(jpg|png|webp)')->name('fake-tayon');

Route::get('/locale/{locale}', function (Request $request, string $locale) {
    if (array_key_exists($locale, SetLocale::LOCALES)) {
        session(['locale' => $locale]);
        $request->user()?->update(['locale' => $locale]);
    }

    // coming from a marketing page: go to the same page in the new language
    $from = trim((string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH), '/');
    foreach (Seo::PAGES as $page => $paths) {
        if (in_array($from, $paths, true) && array_key_exists($locale, $paths)) {
            return redirect(Seo::url($page, $locale));
        }
    }

    return redirect()->back(fallback: Seo::url('home', array_key_exists($locale, SetLocale::LOCALES) ? $locale : 'en'));
})->name('locale');

// ---- auth ----
Route::middleware('guest')->group(function () {
    Route::get('/login', Livewire\Auth\Login::class)->name('login');
    Route::get('/register', Livewire\Auth\Register::class)->name('register');
    Route::get('/forgot-password', Livewire\Auth\ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', Livewire\Auth\ResetPassword::class)->name('password.reset');
});

// ---- Tayon launch (Tayon opens WebImage), signed in or not; the one-time code replaces the bot check ----
Route::middleware(PrivateNoReferrer::class)->group(function () {
    Route::get('/tayon/connect', [TayonLaunchController::class, 'connect'])->middleware('throttle:30,1')->name('tayon.connect');
    Route::get('/tayon/link', Livewire\Auth\TayonLink::class)->name('tayon.link');
    Route::get('/tayon/link/confirm/{user}/{nonce}', [TayonLaunchController::class, 'confirmEmail'])
        ->where('nonce', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('tayon.link.confirm');
});

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('home');
})->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/account', Livewire\Account\Profile::class)->name('account');
});

// Promo slot images (hashed names, stored in storage/app/private/promos)
Route::get('/promo/{file}', function (string $file) {
    $path = storage_path('app/private/promos/'.$file);
    abort_unless(is_file($path), 404);

    return response()->file($path, ['Cache-Control' => 'public, max-age=31536000, immutable']);
})->where('file', '[a-f0-9]{40}\.(jpg|png|webp|gif)')->name('promo.image');

// ---- admin ----
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Livewire\Admin\Dashboard::class)->name('dashboard');
    Route::get('/users', Livewire\Admin\Users::class)->name('users');
    Route::get('/users/{user}', Livewire\Admin\UserShow::class)->name('users.show');
    Route::get('/batches', Livewire\Admin\Batches::class)->name('batches');
    Route::get('/batches/{batch}', Livewire\Admin\BatchShow::class)->name('batches.show');
    Route::get('/queue', Livewire\Admin\Queue::class)->name('queue');
    Route::get('/promos', Livewire\Admin\Promos::class)->name('promos');
});
