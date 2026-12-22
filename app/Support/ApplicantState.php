<?php

namespace App\Support;

use App\Models\Accreditation;
use App\Models\Application;

/**
 * FATPro portal checks that a page asks more than once — the controller
 * gates the page on them and the sidebar on every page asks them again —
 * answered once per request.
 *
 * Remembered on the request, so a new request (or a test's next request)
 * always reads afresh. For request code only: a queued job shares one
 * request object across jobs.
 */
final class ApplicantState
{
    /** The applicant's newest accreditation (revoked or not), or null. */
    public static function latestAccreditation(int $userId): ?Accreditation
    {
        return self::remember("latest_accreditation.{$userId}", fn () => Accreditation::where('user_id', $userId)->latest()->first());
    }

    /** Whether a renewal / reinstatement of theirs is still being processed. */
    public static function hasOngoingRenewal(int $userId): bool
    {
        return self::remember("ongoing_renewal.{$userId}", fn () => Application::where('user_id', $userId)->ongoingRenewal()->exists());
    }

    private static function remember(string $key, \Closure $resolve): mixed
    {
        $attributes = request()->attributes;
        $key        = 'applicant_state.' . $key;

        if (! $attributes->has($key)) {
            $attributes->set($key, $resolve());
        }

        return $attributes->get($key);
    }
}
