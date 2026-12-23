@php
    $is = fn (...$p) => request()->routeIs(...$p);
    $items = [
        ['url' => \App\Support\Seo::url('home'), 'match' => ['home', 'seo.home.*', 'seo.jpg.*', 'seo.png.*', 'seo.resize.*', 'seo.crop.*', 'seo.overlay.*'], 'icon' => 'mdi mdi-image-edit-outline', 'label' => __('Convert images')],
        ['route' => 'history', 'match' => ['history', 'batches.show'], 'icon' => 'mdi mdi-history', 'label' => __('My images')],
    ];
    $items[] = ['url' => \App\Support\Seo::url('how'), 'match' => ['seo.how.*'], 'icon' => 'mdi mdi-cogs', 'label' => \App\Support\Seo::label('how')];
    if (auth()->check()) {
        $items[] = ['route' => 'account', 'match' => ['account'], 'icon' => 'mdi mdi-account-circle-outline', 'label' => __('Account')];
    }
    $admin = auth()->user()?->is_admin ? [
        ['route' => 'admin.dashboard', 'match' => ['admin.dashboard'], 'icon' => 'mdi mdi-view-dashboard-outline', 'label' => __('Dashboard')],
        ['route' => 'admin.users', 'match' => ['admin.users*'], 'icon' => 'mdi mdi-account-multiple-outline', 'label' => __('Users')],
        ['route' => 'admin.batches', 'match' => ['admin.batches*'], 'icon' => 'mdi mdi-image-multiple', 'label' => __('All batches')],
        ['route' => 'admin.queue', 'match' => ['admin.queue'], 'icon' => 'mdi mdi-tray-full', 'label' => __('Queue')],
        ['route' => 'admin.promos', 'match' => ['admin.promos'], 'icon' => 'mdi mdi-bullhorn-outline', 'label' => __('Promo boxes')],
    ] : [];
@endphp
<div class="app-navbar-container active-menu wi-navbar">
    <div class="app-navbar-logo-wrapper logo-desktop">
        <a href="{{ \App\Support\Seo::url('home') }}" class="wi-brand">
            <img class="logo-default" src="{{ asset('images/logo.png') }}" alt="Tayon">
            <span class="wi-brand-sub logo-default">WebImage</span>
            <span class="logo-small wi-logo-small" style="display:none;"><i class="mdi mdi-image-edit"></i></span>
        </a>
    </div>

    <nav class="app-navbar-menu" style="display: none">
        @foreach ($items as $item)
            <div class="app-menu-item {{ $is(...$item['match']) ? 'active-menu-item' : '' }}">
                <a href="{{ $item['url'] ?? route($item['route']) }}" class="menu-icon {{ $is(...$item['match']) ? 'active' : '' }}" title="{{ $item['label'] }}">
                    <i class="{{ $item['icon'] }}"></i>
                    <div class="title-box {{ $is(...$item['match']) ? 'active' : '' }}">
                        <h6 class="navbar-title">{{ $item['label'] }}</h6>
                    </div>
                </a>
            </div>
        @endforeach

        @if ($admin)
            <div class="wi-nav-section title-box"><span>{{ __('Admin') }}</span></div>
            @foreach ($admin as $item)
                <div class="app-menu-item {{ $is(...$item['match']) ? 'active-menu-item' : '' }}">
                    <a href="{{ route($item['route']) }}" class="menu-icon {{ $is(...$item['match']) ? 'active' : '' }}" title="{{ $item['label'] }}">
                        <i class="{{ $item['icon'] }}"></i>
                        <div class="title-box {{ $is(...$item['match']) ? 'active' : '' }}">
                            <h6 class="navbar-title">{{ $item['label'] }}</h6>
                        </div>
                    </a>
                </div>
            @endforeach
        @endif
    </nav>

    {{-- phones only: what the top bar shows on wider screens --}}
    <div class="wi-nav-mobile title-box">
        @guest
            <a href="{{ route('register') }}" class="btn btn-primary btn-sm btn-block wi-btn-signup mb-2">{{ __('Create free account') }}</a>
            <a href="{{ route('login') }}" class="btn btn-outline-light btn-sm btn-block wi-btn-signup mb-3">{{ __('Sign in') }}</a>
        @endguest
        <div class="wi-nav-mobile-row">
            <span class="wi-nav-langs">
                @foreach (\App\Http\Middleware\SetLocale::LOCALES as $code => $label)
                    <a href="{{ \App\Support\Seo::page() ? \App\Support\Seo::url(\App\Support\Seo::page(), $code) : route('locale', $code) }}" hreflang="{{ \App\Support\Seo::HREFLANG[$code] }}" class="{{ app()->getLocale() === $code ? 'active' : '' }}" title="{{ $label }}">{{ strtoupper(substr($code, 0, 2)) }}</a>
                @endforeach
            </span>
            <a href="javascript:void(0)" onclick="wlToggleTheme()" class="wi-nav-theme" title="{{ __('Toggle theme') }}"><i class="js-theme-icon mdi mdi-white-balance-sunny"></i></a>
        </div>
    </div>

    <div class="wi-navbar-foot title-box">
        @include('partials.promo', ['promoKey' => 'sidebar'])
        <a href="https://tayon.ai" target="_blank" rel="noopener">{{ __('A free tool by Tayon') }}</a>
    </div>
</div>
