<div class="text-center">
    <h4 class="mt-3 mb-2 wi-auth-title">{{ __('Open from Tayon') }}</h4>
    <div class="alert alert-warning mt-3 text-left">{{ $message }}</div>
    <a href="{{ $tayonUrl }}" class="btn btn-gradient-primary btn-round btn-block mt-3" rel="noreferrer"><i class="mdi mdi-arrow-left"></i> {{ __('Back to Tayon') }}</a>
    <p class="text-muted font-13 mt-3 mb-0"><a href="{{ route('login') }}">{{ __('Sign in with your password') }}</a></p>
</div>
