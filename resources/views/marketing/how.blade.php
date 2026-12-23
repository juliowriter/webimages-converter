@extends('layouts.app')
@section('content')
    <div class="wi-mk wi-mk--page">
        <nav class="wi-mk-crumbs" aria-label="breadcrumb"><a href="{{ \App\Support\Seo::url('home') }}">{{ trans('marketing.app_name') }}</a> <i class="mdi mdi-chevron-right"></i> <span>{{ \App\Support\Seo::label('how') }}</span></nav>
        <header class="wi-hero">
            <div class="wi-hero-icon"><i class="mdi mdi-cogs"></i></div>
            <div>
                <h1 class="wi-title">{{ trans('marketing.how.h1') }}</h1>
                <p class="wi-subtitle wi-mk-lead">{{ trans('marketing.how.intro') }}</p>
            </div>
        </header>

        <div class="wi-mk-article">
            @foreach (trans('marketing.how.sections') as $sec)
                <section class="wi-mk-section">
                    <h2 class="wi-mk-h2">{{ $sec['h'] }}</h2>
                    @foreach ($sec['p'] as $p)<p>{{ $p }}</p>@endforeach
                </section>
            @endforeach
        </div>

        @include('marketing.partials.faq', ['faq' => \App\Support\Seo::faq('how')])

        <section class="wi-mk-section wi-mk-cta">
            <h2 class="wi-mk-h2">{{ trans('marketing.home.cta_title') }}</h2>
            <a href="{{ \App\Support\Seo::url('home') }}" class="btn btn-primary px-4"><i class="mdi mdi-image-edit-outline"></i> {{ trans('marketing.common.try') }}</a>
        </section>

        @include('marketing.partials.related', ['page' => 'how'])
    </div>
@endsection
