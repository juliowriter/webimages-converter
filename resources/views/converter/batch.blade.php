@extends('layouts.app', ['title' => __('Batch')])
@section('content')
    <nav class="wi-mk-crumbs" aria-label="breadcrumb">
        <a href="{{ route('history') }}">{{ __('My images') }}</a> <i class="mdi mdi-chevron-right"></i>
        <span>{{ __('Batch of :date', ['date' => $batch->created_at->translatedFormat('M j, H:i')]) }}</span>
    </nav>
    <livewire:converter :batch="$batch" :hero="false" />
@endsection
