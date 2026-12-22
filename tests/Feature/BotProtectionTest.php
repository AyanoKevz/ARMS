<?php

use App\Mail\GraduateLookupAccessEmail;
use App\Models\GraduateVisitor;
use App\Models\PendingRegistration;
use App\Models\User;
use App\Notifications\CustomResetPassword;
use App\Rules\Turnstile;
use App\Support\Honeypot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/*
 * The public forms that e-mail an address a visitor types in — Registration,
 * Forgot Password and the Graduate Lookup request — are guarded by a hidden
 * bot trap (App\Support\Honeypot) and Cloudflare Turnstile (App\Rules\Turnstile).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    Mail::fake();
    Notification::fake();
    // More tries than the forms' own rate limits.
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
});

/** Turn Turnstile on, with Cloudflare answering $success (null: unreachable). */
function turnstileOn(?bool $success = true): void
{
    config(['services.turnstile.site_key' => 'test-site-key', 'services.turnstile.secret_key' => 'test-secret-key']);

    Http::fake([
        'challenges.cloudflare.com/*' => $success === null
            ? fn () => throw new ConnectionException('Connection timed out')
            : Http::response(['success' => $success]),
    ]);
}

function botGraduateRequest(array $extra = []): array
{
    return $extra + [
        'name'         => 'Ana Visitor',
        'organization' => 'Acme Hiring Co',
        'email'        => 'visitor@example.com',
        'purpose'      => 'Verifying an applicant',
    ];
}

test('without the keys there is no check, and the forms work as before', function () {
    Http::fake();

    foreach (['graduates.request', 'password.request', 'register'] as $page) {
        $this->get(route($page))->assertOk()
            ->assertDontSee('cf-turnstile', false)
            ->assertDontSee('challenges.cloudflare.com', false);
    }

    $this->post(route('graduates.request.store'), botGraduateRequest())->assertSessionHasNoErrors();

    Mail::assertSent(GraduateLookupAccessEmail::class);
    Http::assertNothingSent();
});

test('with the keys set, Registration, Forgot Password and Graduate Lookup each show the check and the bot trap', function () {
    turnstileOn();

    foreach (['graduates.request', 'password.request', 'register'] as $page) {
        $html = $this->get(route($page))->assertOk()
            ->assertSee('class="cf-turnstile" data-sitekey="test-site-key"', false)
            ->assertSee('class="hp-field"', false)
            ->assertSee('name="' . Honeypot::FIELD . '"', false)
            ->getContent();

        expect(substr_count($html, 'challenges.cloudflare.com/turnstile/v0/api.js'))->toBe(1, "{$page}: the script once");
    }
});

test('no token, or one Cloudflare rejects, stops a Graduate Lookup request: nothing saved or e-mailed', function () {
    turnstileOn(false);

    $this->post(route('graduates.request.store'), botGraduateRequest())
        ->assertSessionHasErrors([Turnstile::FIELD => 'Please complete the security check ("Verify you are human").']);

    $this->post(route('graduates.request.store'), botGraduateRequest([Turnstile::FIELD => 'rejected-token']))
        ->assertSessionHasErrors([Turnstile::FIELD => 'The security check did not pass. Please try it again.']);

    expect(GraduateVisitor::count())->toBe(0);
    Mail::assertNothingSent();
});

test('a token Cloudflare accepts lets the request through, checked with the secret key and the visitor\'s IP', function () {
    turnstileOn(true);

    $this->post(route('graduates.request.store'), botGraduateRequest([Turnstile::FIELD => 'good-token']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('graduates.request'));

    expect(GraduateVisitor::count())->toBe(1);
    Mail::assertSent(GraduateLookupAccessEmail::class);

    Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request['secret'] === 'test-secret-key'
        && $request['response'] === 'good-token'
        && $request['remoteip'] === '127.0.0.1');
});

test('if Cloudflare cannot be reached, the request still goes through, and that is logged', function () {
    turnstileOn(null);
    Log::spy();

    $this->post(route('graduates.request.store'), botGraduateRequest([Turnstile::FIELD => 'any-token']))
        ->assertSessionHasNoErrors();

    Mail::assertSent(GraduateLookupAccessEmail::class);
    Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'Turnstile'))->once();
});

test('Forgot Password: the bot trap answers "sent" and sends nothing; the check stops a missing token; a good one sends the link', function () {
    $user = User::where('email', 'data@oshc.dole.gov.ph')->firstOrFail();
    $from = fn () => $this->from(route('password.request'));

    $from()->post(route('password.email'), ['email' => $user->email, Honeypot::FIELD => 'https://spam.example'])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('status');
    Notification::assertNothingSent();

    turnstileOn(true);

    $from()->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHasErrors(Turnstile::FIELD);
    Notification::assertNothingSent();

    $from()->post(route('password.email'), ['email' => $user->email, Turnstile::FIELD => 'good-token'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');
    Notification::assertSentTo($user, CustomResetPassword::class);
});

test('Registration: the bot trap answers like a real submission and saves nothing', function () {
    $this->post(route('register.store'), ['email' => 'bot@example.com', Honeypot::FIELD => 'https://spam.example'])
        ->assertOk()
        ->assertJson(['status' => 'pending', 'email' => 'bot@example.com']);

    expect(PendingRegistration::count())->toBe(0);
    Mail::assertNothingSent();
});

test('Registration: with the check on, a missing token is refused before anything else is checked', function () {
    turnstileOn(true);

    $response = $this->postJson(route('register.store'), ['email' => 'someone@example.com'])
        ->assertStatus(422);

    // Only the check: nothing heavier ran.
    expect(array_keys($response->json('errors')))->toBe([Turnstile::FIELD]);
    expect(PendingRegistration::count())->toBe(0);
    Http::assertNothingSent();
});
