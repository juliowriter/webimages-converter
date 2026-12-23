{{-- internal links to the other public pages, in the current language --}}
@php $current = $page ?? null; @endphp
<section class="wi-mk-section">
    <h2 class="wi-mk-h2">{{ trans('marketing.common.related') }}</h2>
    <div class="wi-mk-links">
        @foreach (array_keys(\App\Support\Seo::PAGES) as $p)
            @continue($p === $current)
            <a href="{{ \App\Support\Seo::url($p) }}" class="wi-mk-link"><i class="mdi mdi-arrow-right"></i> {{ \App\Support\Seo::label($p) }}</a>
        @endforeach
    </div>
</section>
