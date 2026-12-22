<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cloudflare Turnstile: the "Verify you are human" check on the public forms
 * that e-mail whatever address a visitor types in (registration, forgot
 * password, Graduate Lookup), so bots cannot use them to send mail from
 * OSHC's address.
 *
 * The widget (resources/views/partials/turnstile.blade.php) puts a one-time
 * token in the form as `cf-turnstile-response`; this asks Cloudflare whether
 * it is genuine. A token works once, so a form shown again after any error
 * needs a fresh one: a page reload does that, and the registration script
 * resets the widget itself.
 *
 * Off until both keys are set (config/services.php). If Cloudflare cannot be
 * reached the form goes through, logged, rather than shutting registration
 * down: the rate limits and the hidden bot trap still stand.
 */
class Turnstile implements ValidationRule
{
    /** The field the widget adds to its form. */
    public const FIELD = 'cf-turnstile-response';

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Run even when the field is missing: no token is a failed check. */
    public bool $implicit = true;

    /** Whether the check is on: both keys set. */
    public static function enabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    /** The rules for FIELD: this check when it is on, nothing when it is off. */
    public static function rules(): array
    {
        return self::enabled() ? [new self] : [];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! is_string($value) || $value === '') {
            $fail('Please complete the security check ("Verify you are human").');

            return;
        }

        try {
            $response = Http::asForm()->timeout(10)->post(self::VERIFY_URL, [
                'secret'   => config('services.turnstile.secret_key'),
                'response' => $value,
                'remoteip' => request()->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Turnstile: Cloudflare could not be reached; the form was let through.', ['error' => $e->getMessage()]);

            return;
        }

        if (! $response->successful()) {
            Log::warning('Turnstile: Cloudflare answered ' . $response->status() . '; the form was let through.');

            return;
        }

        if ($response->json('success') !== true) {
            $fail('The security check did not pass. Please try it again.');
        }
    }
}
