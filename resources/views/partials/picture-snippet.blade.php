{{-- HTML to paste in a website: $main (the main output), $extra (smaller widths). Files are referenced by name. --}}
@php
    $alt = \Illuminate\Support\Str::headline(pathinfo($image->original_name, PATHINFO_FILENAME));
    $set = $extra->sortBy('width')->map(fn ($o) => $o->filename.' '.$o->width.'w')->push($main->filename.' '.$main->width.'w')->implode(', ');
@endphp
@if ($extra->isNotEmpty())
<img src="{{ $main->filename }}"
     srcset="{{ $set }}"
     sizes="(max-width: {{ $main->width }}px) 100vw, {{ $main->width }}px"
     width="{{ $main->width }}" height="{{ $main->height }}" alt="{{ $alt }}" loading="lazy" decoding="async">
@else
<img src="{{ $main->filename }}" width="{{ $main->width }}" height="{{ $main->height }}" alt="{{ $alt }}" loading="lazy" decoding="async">
@endif
