@php
    use App\Support\Seo;
    $t = fn ($k) => trans("marketing.$k", [], 'en');
@endphp
# {!! $t('app_name') !!}

> {!! $t('llms.summary') !!}

- Website: {!! Seo::url('home', 'en') !!}
- Price: free (no account needed; a free account allows bigger batches, keeps files for 24 hours and saves presets)
- Made by: Tayon (https://tayon.ai)
- Languages: English ({!! Seo::url('home', 'en') !!}), Português do Brasil ({!! Seo::url('home', 'pt_BR') !!}), Español ({!! Seo::url('home', 'es') !!})

## Features

@foreach ($t('features_list') as $f)
- {!! $f !!}
@endforeach

## Pages

@foreach (array_keys(Seo::PAGES) as $p)
- [{!! trans("marketing.nav.$p", [], 'en') !!}]({!! Seo::url($p, 'en') !!}): {!! trans("marketing.meta.$p.description", [], 'en') !!}
@endforeach

## Other languages

@foreach (['pt_BR' => 'Português (Brasil)', 'es' => 'Español'] as $loc => $name)
### {!! $name !!}

@foreach (array_keys(Seo::PAGES) as $p)
- [{!! trans("marketing.nav.$p", [], $loc) !!}]({!! Seo::url($p, $loc) !!})
@endforeach

@endforeach
@if ($full)
## How the conversion works

{!! $t('how.intro') !!}

@foreach ($t('how.sections') as $sec)
### {!! $sec['h'] !!}

@foreach ($sec['p'] as $p)
{!! $p !!}

@endforeach
@endforeach
## Frequently asked questions

@foreach (array_merge($t('home.faq'), $t('how.faq')) as $f)
### {!! $f['q'] !!}

{!! $f['a'] !!}

@endforeach
@foreach (Seo::USECASES as $u)
## {!! trans("marketing.pages.$u.h1", [], 'en') !!}

{!! trans("marketing.pages.$u.intro", [], 'en') !!}

@foreach (trans("marketing.pages.$u.steps", [], 'en') as $i => $s)
{!! $i + 1 !!}. **{!! $s['t'] !!}**: {!! $s['d'] !!}
@endforeach

@foreach (trans("marketing.pages.$u.faq", [], 'en') as $f)
**{!! $f['q'] !!}** {!! $f['a'] !!}

@endforeach
@endforeach
@else
## More

- [Full text for AI assistants]({!! url('llms-full.txt') !!}): how the conversion works, FAQ and use cases in one file.
@endif

## Legal

- [Terms of Use]({!! Seo::tayonUrl('terms-of-use', 'en') !!})
- [Privacy Policy]({!! Seo::tayonUrl('privacy-policy', 'en') !!})

