<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Console\Scheduling\Schedule;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('accreditation:expiry-check')->daily();
        $schedule->command('instructor-credential:expiry-check')->daily();
        // FATPro first-aider certificate: 3/2/1-month reminders and an expired notice.
        $schedule->command('first-aider-certificate:expiry-check')->daily();
        // Tells FATPros their post training report is due the day after a
        // training ends, and again once its deadline has passed.
        $schedule->command('post-training:reminder-check')->daily();
        // Voids declined reports not resubmitted within 10 working days.
        $schedule->command('post-training:void-lapsed')->daily();
        // OSH Practitioner / Consultant: archives applications whose rejected
        // documents were not re-uploaded within 5 working days, and deletes
        // archived ones once the applicant may apply again.
        $schedule->command('practitioner:enforce-deadlines')->daily();
        // Verification links live for one hour, so hourly keeps abandoned
        // registrations (and the password hashes they carry) from lingering.
        $schedule->command('pending-registrations:prune')->hourly();
        // Email Logs keep a year (EmailLog::RETENTION_MONTHS): older rows go
        // nightly, so the log and its pages stay small.
        $schedule->command('model:prune', ['--model' => [\App\Models\EmailLog::class]])->dailyAt('02:00');
    })
    ->withMiddleware(function (Middleware $middleware): void {
        // Inject security response headers on every web request.
        $middleware->web(prepend: [
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        // Append archived-account guard to every authenticated web request.
        // This force-logs out applicants whose accreditations have all been archived.
        //
        // AuthenticateAdminSession enforces a single active session per ADMIN
        // account: logging in on a new device signs the account out everywhere
        // else. It no-ops for guests and applicants, so it is safe on the whole
        // web group and does not need chasing across every admin route group.
        //
        // RecordAdminActivity writes the admin audit trail after each admin
        // action that succeeded. It no-ops for reads, guests and applicants.
        $middleware->web(append: [
            \App\Http\Middleware\CheckArchivedAccount::class,
            \App\Http\Middleware\AuthenticateAdminSession::class,
            \App\Http\Middleware\RecordAdminActivity::class,
        ]);

        $middleware->alias([
            'prevent-back-history' => \App\Http\Middleware\PreventBackHistory::class,
            'check-archived'       => \App\Http\Middleware\CheckArchivedAccount::class,
            // Allow-list for the admin portal. The controllers' own role checks
            // only deny specific ADMIN sub-roles, so without this an applicant
            // passed straight through them. See EnsureUserIsAdmin.
            'admin'                => \App\Http\Middleware\EnsureUserIsAdmin::class,
            // Division gate for portal sections, e.g. admin.division:Accreditation.
            'admin.division'       => \App\Http\Middleware\EnsureAdminDivision::class,
            // FATPro-only applicant pages, closed to the practitioner portal.
            'fatpro.portal'        => \App\Http\Middleware\EnsureFatproPortal::class,
            // OSH Practitioner / Consultant portal pages, closed to FATPro.
            'practitioner.portal'  => \App\Http\Middleware\EnsurePractitionerPortal::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

