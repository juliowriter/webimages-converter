<div class="wi-mk">
    @include('marketing.partials.steps', ['title' => trans('marketing.home.how_title'), 'steps' => trans('marketing.home.steps')])

    <section class="wi-mk-section">
        <h2 class="wi-mk-h2">{{ trans('marketing.home.features_title') }}</h2>
        <div class="wi-mk-grid">
            @foreach (trans('marketing.home.features') as $f)
                <div class="wi-mk-feature">
                    <i class="mdi {{ $f['i'] }}"></i>
                    <h3 class="wi-mk-h3">{{ $f['t'] }}</h3>
                    <p>{{ $f['d'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="wi-mk-section wi-mk-fair">
        <div class="wi-mk-fair-icon"><i class="mdi mdi-speedometer"></i></div>
        <div>
            <h2 class="wi-mk-h2">{{ trans('marketing.home.fair_title') }}</h2>
            <p>{{ trans('marketing.home.fair_text') }}</p>
            <a href="{{ \App\Support\Seo::url('how') }}">{{ trans('marketing.common.read_more') }} <i class="mdi mdi-arrow-right"></i></a>
        </div>
    </section>

    @include('marketing.partials.faq', ['faq' => \App\Support\Seo::faq('home')])

    @include('marketing.partials.related', ['page' => 'home'])

    <section class="wi-mk-section wi-mk-cta">
        <h2 class="wi-mk-h2">{{ trans('marketing.home.cta_title') }}</h2>
        <p>{{ trans('marketing.home.cta_text') }}</p>
        <a href="#top" class="btn btn-primary px-4" onclick="window.scrollTo({ top: 0, behavior: 'smooth' }); return false;"><i class="mdi mdi-image-edit-outline"></i> {{ trans('marketing.common.try') }}</a>
    </section>
</div>
