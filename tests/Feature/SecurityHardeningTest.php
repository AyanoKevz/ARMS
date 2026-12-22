<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
 * Hardening that sits under every page: how uploaded files are served back,
 * which framework routes are switched off, and the limits on token links.
 */

/** A file on disk holding $contents, named as if it were $name. */
function hardeningFile(string $name, string $contents): string
{
    $dir = storage_path('framework/testing/hardening');
    @mkdir($dir, 0777, true);
    file_put_contents($path = $dir . DIRECTORY_SEPARATOR . $name, $contents);

    return $path;
}

test('an uploaded file that is really HTML is sent as a download, never shown in the page', function () {
    // Named .pdf, but its contents are a web page with a script in it.
    $path = hardeningFile('disguised.pdf', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>');

    Route::middleware('web')->get('/_hardening/disguised', fn () => response()->file($path));

    $response = $this->get('/_hardening/disguised')->assertOk();

    expect(strtolower($response->headers->get('Content-Disposition')))->toStartWith('attachment');
    expect($response->headers->get('Content-Disposition'))->toContain('disguised.pdf');
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

test('a stored upload streamed with an unsafe type is a download too', function () {
    Storage::fake('local');
    Storage::disk('local')->put('ntc/report.pdf', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');

    Route::middleware('web')->get('/_hardening/streamed', fn () => Storage::disk('local')->response(
        'ntc/report.pdf',
        'report.pdf',
        ['Content-Type' => 'image/svg+xml']
    ));

    $response = $this->get('/_hardening/streamed')->assertOk();

    expect(strtolower($response->headers->get('Content-Disposition')))->toStartWith('attachment');
});

test('a real PDF still opens in the viewer, with the security headers on it', function () {
    $path = hardeningFile('real.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

    Route::middleware('web')->get('/_hardening/pdf', fn () => response()->file($path, [
        'Content-Type'        => 'application/pdf',
        'Content-Disposition' => 'inline; filename="real.pdf"',
    ]));

    $response = $this->get('/_hardening/pdf')->assertOk();

    expect($response->headers->get('Content-Disposition'))->toBe('inline; filename="real.pdf"');
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    expect($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN');
});

test('a download that is already an attachment is left as it is', function () {
    Route::middleware('web')->get('/_hardening/export', fn () => response()->streamDownload(
        fn () => print("a,b\n1,2\n"),
        'export.csv',
        ['Content-Type' => 'text/csv']
    ));

    $response = $this->get('/_hardening/export')->assertOk();

    expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename=export.csv');
});

test("Laravel's built-in /storage file route is off, and the unused PTR re-upload route is gone", function () {
    expect(Route::has('storage.local'))->toBeFalse();
    expect(Route::has('storage.local.upload'))->toBeFalse();
    expect(Route::has('applicant.post_training.reupload_batch'))->toBeFalse();

    // The page the FATPro actually uses to correct a declined report stays.
    expect(Route::has('applicant.post_training.corrections'))->toBeTrue();
});

test('the admin set-password form is rate limited like the reset-password one', function () {
    foreach (range(1, 5) as $attempt) {
        expect($this->post(route('admin.setup_password.store', 'not-a-real-token'), [
            'password'              => 'Secret#12345',
            'password_confirmation' => 'Secret#12345',
        ])->status())->not->toBe(429);
    }

    $this->post(route('admin.setup_password.store', 'not-a-real-token'), [
        'password'              => 'Secret#12345',
        'password_confirmation' => 'Secret#12345',
    ])->assertStatus(429);
});
