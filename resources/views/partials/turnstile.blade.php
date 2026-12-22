{{-- Cloudflare's "Verify you are human" check (App\Rules\Turnstile). It adds a
     one-time token to the enclosing form as cf-turnstile-response. Nothing is
     shown while the keys are not set. Styled in landing.css. --}}
@if (\App\Rules\Turnstile::enabled())
<div class="turnstile-box">
    <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}"
        data-theme="light" data-size="flexible"></div>
    @error(\App\Rules\Turnstile::FIELD)
    <div class="turnstile-error">{{ $message }}</div>
    @enderror
</div>

@pushOnce('scripts', 'turnstile')
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endPushOnce
@endif
