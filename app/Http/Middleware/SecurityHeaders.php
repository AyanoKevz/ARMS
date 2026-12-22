<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SecurityHeaders Middleware
 *
 * Injects security-hardening HTTP response headers on every request.
 * These headers protect against clickjacking, MIME sniffing, XSS,
 * and enforce HTTPS via HSTS.
 *
 * Registered as a global web middleware in bootstrap/app.php.
 */
class SecurityHeaders
{
    /**
     * File types a browser may show in the page (the PDF viewer, an image).
     * Any other uploaded file is sent as a download, so a file that is really
     * HTML or SVG can never run script on the portal's own address.
     */
    private const INLINE_SAFE = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Set through the header bag so file responses (PDFs, uploads), which
        // have no ->header() helper, get the same protection as pages.
        $headers = $response->headers;

        // Prevent clickjacking — only allow page to be embedded by pages on the same origin.
        $headers->set('X-Frame-Options', 'SAMEORIGIN');

        // Prevent browsers from MIME-type sniffing the response content-type.
        $headers->set('X-Content-Type-Options', 'nosniff');

        // Legacy XSS protection for older browsers (modern browsers rely on CSP instead).
        $headers->set('X-XSS-Protection', '1; mode=block');

        // Control how much referrer information is sent with requests.
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Restrict access to browser features/APIs not needed by ARMS.
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // HSTS: Force HTTPS for 1 year, including all subdomains.
        // Only effective when the site is actually served over HTTPS.
        if (app()->environment('production')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        // Don't advertise the PHP version.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            $this->downloadUnlessSafe($response);
        }

        return $response;
    }

    /** Turn a file that is not a PDF or an image into a download. */
    private function downloadUnlessSafe(Response $response): void
    {
        $headers = $response->headers;
        $type = strtolower(trim(explode(';', (string) $headers->get('Content-Type'))[0]));

        if (in_array($type, self::INLINE_SAFE, true)) {
            return;
        }

        $disposition = (string) $headers->get('Content-Disposition');

        if (str_starts_with(strtolower(ltrim($disposition)), 'attachment')) {
            return;
        }

        $name = preg_match('/filename="?([^";]+)"?/i', $disposition, $m) ? $m[1] : null;

        if ($name === null && $response instanceof BinaryFileResponse) {
            $name = $response->getFile()->getFilename();
        }

        $name = str_replace(['/', '\\'], '_', $name ?: 'download');
        $fallback = preg_replace('/[^\x20-\x7e]|[%\/\\\\"]/', '_', $name);

        $headers->set('Content-Disposition', HeaderUtils::makeDisposition('attachment', $name, $fallback));
    }
}
