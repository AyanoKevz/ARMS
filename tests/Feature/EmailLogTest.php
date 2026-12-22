<?php

use App\Mail\AdminApplicationSubmittedEmail;
use App\Mail\LoggedTransport;
use App\Models\Application;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\EmailLogger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    // Seeded by AdminUserSeeder.
    $this->hcdTeamLead  = User::where('email', 'hcdarms2026@gmail.com')->firstOrFail();
    $this->hcdEvaluator = User::where('email', 'data@oshc.dole.gov.ph')->firstOrFail();
    $this->hcdTraining  = User::where('email', 'oshcdevs@gmail.com')->firstOrFail();
    $this->accTeamLead  = User::where('email', 'oshc1987accreditation@gmail.com')->firstOrFail();
    $this->accVerifier  = User::where('email', 'kevin.goto@oshc.dole.gov.ph')->firstOrFail();

    // Seeded by TestApplicationSeeder.
    $this->fatproApp = Application::where('accreditation_type_id', config('accreditation.types.fatpro'))->firstOrFail();
});

/** Act as an admin on a fresh session (AuthenticateAdminSession). */
function emailLogAs($test, User $user)
{
    $test->flushSession();

    return $test->actingAs($user);
}

/** A log row with only what a test is about. */
function emailLogRow(string $subject, array $attributes = []): EmailLog
{
    return EmailLog::create($attributes + [
        'status'          => EmailLog::SENT,
        'subject'         => $subject,
        'recipient_email' => 'someone@example.com',
    ]);
}

/** The subjects an admin's Email Logs table lists. */
function emailLogSubjects($test, string $route): array
{
    $rows = $test->getJson(route($route, ['length' => 100]))->assertOk()->json('data');

    return array_map(fn ($row) => html_entity_decode(strip_tags($row[2])), $rows);
}

/** A mail server that refuses everything, like an SMTP server answering 550. */
function emailLogFailingMailer(): void
{
    Mail::extend('refusing', fn () => new class implements TransportInterface {
        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            throw new TransportException('Expected response code "250" but got code "550", with message "550 5.1.1 Mailbox unavailable".');
        }

        public function __toString(): string
        {
            return 'refusing://';
        }
    });

    config(['mail.mailers.refusing' => ['transport' => 'refusing'], 'mail.default' => 'refusing']);
}

/** A queued e-mail that breaks before it reaches the mail server. */
class EmailLogBrokenMail extends Mailable implements ShouldQueue
{
    public function build()
    {
        throw new RuntimeException('The email could not be built.');
    }
}

test('every mailer sends through the logging transport', function () {
    expect(Mail::mailer()->getSymfonyTransport())->toBeInstanceOf(LoggedTransport::class);
});

test('a sent email is logged once per recipient, with each recipient\'s role, who sent it and its application', function () {
    $this->actingAs($this->hcdEvaluator);

    Mail::to([$this->hcdTeamLead->email, 'outsider@example.com'])->send(new AdminApplicationSubmittedEmail($this->fatproApp));

    $rows = EmailLog::orderBy('id')->get();
    expect($rows)->toHaveCount(2);

    $toLead = $rows->firstWhere('recipient_email', $this->hcdTeamLead->email);
    expect($toLead->status)->toBe(EmailLog::SENT)
        ->and($toLead->error)->toBeNull()
        ->and($toLead->recipient_division)->toBe('HCD')
        ->and($toLead->recipient_role)->toBe('Team Lead')
        ->and($toLead->recipient_name)->toBe($this->hcdTeamLead->name)
        ->and($toLead->mailable)->toBe('AdminApplicationSubmittedEmail')
        ->and($toLead->subject)->not->toBeEmpty()
        // Who was signed in: the Evaluator.
        ->and($toLead->actor_user_id)->toBe($this->hcdEvaluator->id)
        ->and($toLead->actor_division)->toBe('HCD')
        ->and($toLead->actor_role)->toBe('Evaluator')
        // What it is about.
        ->and($toLead->application_id)->toBe($this->fatproApp->id)
        ->and((int) $toLead->accreditation_type_id)->toBe((int) config('accreditation.types.fatpro'))
        ->and($toLead->record_label)->toBe($this->fatproApp->tracking_number);

    // Not an ARMS account.
    $toOutsider = $rows->firstWhere('recipient_email', 'outsider@example.com');
    expect($toOutsider->recipient_role)->toBeNull()
        ->and($toOutsider->recipient_division)->toBeNull()
        ->and($toOutsider->status)->toBe(EmailLog::SENT);
});

test('a sent email keeps the mail server\'s Message-ID and, when queued, which attempt it was', function () {
    // AdminApplicationSubmittedEmail is queued: the (sync) worker sends it.
    Mail::to($this->hcdTeamLead->email)->send(new AdminApplicationSubmittedEmail($this->fatproApp));

    $log = EmailLog::sole();
    expect($log->message_id)->not->toBeEmpty()
        ->and($log->attempt)->toBe(1);

    // Sent straight from the request: no attempt.
    Mail::raw('Hello', fn ($m) => $m->to('applicant@example.com')->subject('Direct'));
    expect(EmailLog::where('subject', 'Direct')->sole()->attempt)->toBeNull();
});

test('an address written in another case still finds its account', function () {
    Mail::raw('Hello', fn ($m) => $m->to(strtoupper($this->hcdTeamLead->email))->subject('Upper case'));

    $log = EmailLog::sole();
    expect($log->recipient_email)->toBe(strtolower($this->hcdTeamLead->email))
        ->and($log->recipient_role)->toBe('Team Lead')
        ->and($log->recipient_division)->toBe('HCD');
});

test('rows older than a year are pruned nightly; newer ones stay', function () {
    emailLogRow('Last year', ['created_at' => now()->subMonths(EmailLog::RETENTION_MONTHS)->subDay()]);
    emailLogRow('This year', ['created_at' => now()->subMonths(EmailLog::RETENTION_MONTHS - 1)]);

    $this->artisan('model:prune', ['--model' => [EmailLog::class]])->assertSuccessful();

    expect(EmailLog::pluck('subject')->all())->toBe(['This year']);

    // Scheduled.
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($event) => str_contains($event->command ?? '', 'model:prune') && str_contains($event->command, 'EmailLog'));
    expect($events)->toHaveCount(1);
});

test('an email the mail server refuses is logged as failed with its error, and still fails as before', function () {
    emailLogFailingMailer();

    expect(fn () => Mail::to($this->hcdTeamLead->email)->send(new AdminApplicationSubmittedEmail($this->fatproApp)))
        ->toThrow(TransportException::class);

    $log = EmailLog::sole();
    expect($log->status)->toBe(EmailLog::FAILED)
        ->and($log->recipient_email)->toBe($this->hcdTeamLead->email)
        ->and($log->recipient_role)->toBe('Team Lead')
        ->and($log->error)->toContain('550 5.1.1 Mailbox unavailable');
});

test('a queued email that breaks before reaching the mail server is logged as failed', function () {
    expect(fn () => Mail::to('applicant@example.com')->send(new EmailLogBrokenMail()))
        ->toThrow(RuntimeException::class, 'The email could not be built.');

    $log = EmailLog::sole();
    expect($log->status)->toBe(EmailLog::FAILED)
        ->and($log->recipient_email)->toBe('applicant@example.com')
        ->and($log->mailable)->toBe('EmailLogBrokenMail')
        ->and($log->error)->toBe('The email could not be built.');
});

test('a queued email sent later by the worker is credited to the admin who queued it', function () {
    // Queued while the Team Lead is signed in: they ride along in the job.
    $this->actingAs($this->hcdTeamLead);
    $payload = Context::dehydrate();
    expect(unserialize($payload['hidden'][EmailLogger::ACTOR_CONTEXT]))->toBe($this->hcdTeamLead->id);

    // The worker: nobody signed in, the job's context restored.
    Auth::forgetGuards();
    Context::flush();
    Context::hydrate($payload);

    Mail::raw('Hello', fn ($m) => $m->to('applicant@example.com')->subject('From the worker'));

    $log = EmailLog::sole();
    expect($log->actor_user_id)->toBe($this->hcdTeamLead->id)
        ->and($log->actor_role)->toBe('Team Lead')
        ->and($log->actor_division)->toBe('HCD');
});

test('nobody signed in (the scheduler, the public forms) leaves the sender empty, shown as System', function () {
    Mail::raw('Hello', fn ($m) => $m->to('applicant@example.com')->subject('Reminder'));

    expect(EmailLog::sole()->actor_user_id)->toBeNull();

    emailLogAs($this, $this->accTeamLead);
    emailLogRow('Practitioner reminder', ['accreditation_type_id' => 1]);

    $row = collect($this->getJson(route('admin.accreditation.email_logs.data'))->json('data'))
        ->first(fn ($row) => str_contains($row[2], 'Practitioner reminder'));
    expect($row[4])->toContain('System');
});

test('HCD: each role sees the emails sent to or by its own role only', function () {
    emailLogRow('To HCD Team Lead', ['recipient_division' => 'HCD', 'recipient_role' => 'Team Lead']);
    emailLogRow('By HCD Team Lead', ['actor_division' => 'HCD', 'actor_role' => 'Team Lead', 'recipient_role' => 'Applicant']);
    emailLogRow('To HCD Evaluator', ['recipient_division' => 'HCD', 'recipient_role' => 'Evaluator']);
    emailLogRow('By HCD Evaluator', ['actor_division' => 'HCD', 'actor_role' => 'Evaluator']);
    emailLogRow('To HCD Training Evaluator', ['recipient_division' => 'HCD', 'recipient_role' => 'Training Evaluator']);
    // Same role name, other division.
    emailLogRow('To Accreditation Team Lead', ['recipient_division' => 'Accreditation', 'recipient_role' => 'Team Lead']);
    emailLogRow('By Accreditation Verifier', ['actor_division' => 'Accreditation', 'actor_role' => 'Verifier', 'accreditation_type_id' => 7]);
    emailLogRow('Applicant only', ['recipient_role' => 'Applicant']);

    emailLogAs($this, $this->hcdTeamLead);
    expect(emailLogSubjects($this, 'admin.hcd.email_logs.data'))->toEqualCanonicalizing(['To HCD Team Lead', 'By HCD Team Lead']);

    emailLogAs($this, $this->hcdEvaluator);
    expect(emailLogSubjects($this, 'admin.hcd.email_logs.data'))->toEqualCanonicalizing(['To HCD Evaluator', 'By HCD Evaluator']);

    emailLogAs($this, $this->hcdTraining);
    expect(emailLogSubjects($this, 'admin.hcd.email_logs.data'))->toEqualCanonicalizing(['To HCD Training Evaluator']);
});

test('Accreditation: every role sees the Practitioner / Consultant emails and those sent to or by the division', function () {
    emailLogRow('Practitioner to applicant', ['accreditation_type_id' => 1, 'recipient_role' => 'Applicant']);
    emailLogRow('Consultant to applicant', ['accreditation_type_id' => 2, 'recipient_role' => 'Applicant']);
    emailLogRow('FATPro payment by Verifier', ['accreditation_type_id' => 7, 'actor_division' => 'Accreditation', 'actor_role' => 'Verifier']);
    emailLogRow('FATPro alert to Accreditation', ['accreditation_type_id' => 7, 'recipient_division' => 'Accreditation', 'recipient_role' => 'Verifier']);
    emailLogRow('FATPro to HCD Team Lead', ['accreditation_type_id' => 7, 'recipient_division' => 'HCD', 'recipient_role' => 'Team Lead']);
    emailLogRow('FATPro by HCD Evaluator', ['accreditation_type_id' => 7, 'actor_division' => 'HCD', 'actor_role' => 'Evaluator']);

    $expected = ['Practitioner to applicant', 'Consultant to applicant', 'FATPro payment by Verifier', 'FATPro alert to Accreditation'];

    foreach ([$this->accTeamLead, $this->accVerifier] as $admin) {
        emailLogAs($this, $admin);
        expect(emailLogSubjects($this, 'admin.accreditation.email_logs.data'))->toEqualCanonicalizing($expected);
    }
});

test('the table filters by status, search and date, and shows a failure\'s error', function () {
    emailLogRow('Delivered one', ['accreditation_type_id' => 1]);
    emailLogRow('Refused one', ['accreditation_type_id' => 1, 'status' => EmailLog::FAILED, 'error' => '550 Mailbox unavailable', 'record_label' => 'ARMS-2026-000042']);
    emailLogRow('Old one', ['accreditation_type_id' => 1, 'created_at' => now()->subDays(10)]);

    emailLogAs($this, $this->accTeamLead);
    $route = 'admin.accreditation.email_logs.data';

    $failed = $this->getJson(route($route, ['status_filter' => 'failed']))->assertOk()->json();
    expect($failed['recordsTotal'])->toBe(3)
        ->and($failed['recordsFiltered'])->toBe(1)
        ->and($failed['data'][0][3])->toContain('ARMS-2026-000042')
        ->and($failed['data'][0][5])->toContain('Failed')->toContain('550 Mailbox unavailable');

    $search = $this->getJson(route($route, ['search' => ['value' => 'arms-2026-000042']]))->json();
    expect($search['recordsFiltered'])->toBe(1);

    $today = $this->getJson(route($route, ['date_from' => now()->toDateString()]))->json();
    expect($today['recordsFiltered'])->toBe(2);

    $sent = $this->getJson(route($route, ['status_filter' => 'sent']))->json('data');
    expect(collect($sent)->every(fn ($row) => str_contains($row[5], 'Sent')))->toBeTrue();
});

test('each portal has its Email Logs page in the sidebar, and only its own admins may open it', function () {
    emailLogAs($this, $this->hcdTeamLead);
    $this->get(route('admin.hcd.email_logs.index'))->assertOk()
        ->assertSee('Team Lead Emails')
        ->assertSee(route('admin.hcd.email_logs.index'), false)
        ->assertSee('js/email-logs.js', false);
    $this->get(route('admin.accreditation.email_logs.index'))->assertForbidden();

    emailLogAs($this, $this->hcdTraining);
    $this->get(route('admin.hcd.email_logs.index'))->assertOk()->assertSee('Training Evaluator Emails');

    foreach ([$this->accTeamLead, $this->accVerifier] as $admin) {
        emailLogAs($this, $admin);
        $this->get(route('admin.accreditation.email_logs.index'))->assertOk()
            ->assertSee('Accreditation Division Emails')
            ->assertSee(route('admin.accreditation.email_logs.index'), false);
        // HCD's page is per HCD role: not theirs.
        $this->get(route('admin.hcd.email_logs.index'))->assertForbidden();
        $this->getJson(route('admin.hcd.email_logs.data'))->assertForbidden();
    }
});
