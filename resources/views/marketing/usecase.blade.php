@extends('layouts.app')
@php
    $c = trans("marketing.pages.$page");
    $icons = ['jpg' => 'mdi-file-image-outline', 'png' => 'mdi-file-image', 'resize' => 'mdi-resize', 'crop' => 'mdi-crop', 'overlay' => 'mdi-brightness-4'];
@endphp
@section('content')
    <nav class="wi-mk-crumbs" aria-label="breadcrumb"><a href="{{ \App\Support\Seo::url('home') }}">{{ trans('marketing.app_name') }}</a> <i class="mdi mdi-chevron-right"></i> <span>{{ \App\Support\Seo::label($page) }}</span></nav>
    <header class="wi-hero">
        <div class="wi-hero-icon"><i class="mdi {{ $icons[$page] ?? 'mdi-image-edit-outline' }}"></i></div>
        <div>
            <h1 class="wi-title">{{ $c['h1'] }}</h1>
            <p class="wi-subtitle wi-mk-lead">{{ $c['intro'] }}</p>
        </div>
    </header>

    <livewire:converter :hero="false" :initial="\App\Support\Seo::USECASE_PRESETS[$page] ?? null" />

    <div class="wi-mk">
        @include('marketing.partials.steps', ['title' => $c['steps_title'], 'steps' => $c['steps']])

        <section class="wi-mk-section wi-mk-article">
            <h2 class="wi-mk-h2">{{ $c['body_title'] }}</h2>
            @foreach ($c['body'] as $p)<p>{{ $p }}</p>@endforeach
            <p><a href="{{ \App\Support\Seo::url('how') }}">{{ trans('marketing.common.read_more') }} <i class="mdi mdi-arrow-right"></i></a></p>
        </section>

        @include('marketing.partials.faq', ['faq' => \App\Support\Seo::faq($page)])

        @include('marketing.partials.related', ['page' => $page])
    </div>
@endsection
