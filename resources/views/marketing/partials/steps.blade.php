{{-- $title, $steps: [[t, d], …] --}}
<section class="wi-mk-section">
    <h2 class="wi-mk-h2">{{ $title }}</h2>
    <ol class="wi-mk-steps">
        @foreach ($steps as $i => $s)
            <li>
                <span class="wi-mk-num">{{ $i + 1 }}</span>
                <div>
                    <h3 class="wi-mk-h3">{{ $s['t'] }}</h3>
                    <p>{{ $s['d'] }}</p>
                </div>
            </li>
        @endforeach
    </ol>
</section>
