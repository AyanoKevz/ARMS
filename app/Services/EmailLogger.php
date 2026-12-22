<?php

namespace App\Services;

use App\Models\Accreditation;
use App\Models\Application;
use App\Models\EmailLog;
use App\Models\Instructor;
use App\Models\InstructorCredential;
use App\Models\NtcReport;
use App\Models\PostTrainingReport;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Log\Context\Repository as ContextRepository;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Throwable;

/**
 * The e-mail log (email_logs): one row per recipient of every e-mail ARMS
 * sends, with whether the mail server accepted it.
 *
 *   MessageSending        remember()   what the e-mail is about (from its
 *                                      mailable's data) and who sent it, just
 *                                      before…
 *   LoggedTransport       record()     …the mail server answers: a row per
 *                                      recipient, sent, or failed with the error
 *   JobExceptionOccurred  jobFailed()  a queued e-mail that failed before it
 *                                      reached the mail server (e.g. its
 *                                      application was deleted meanwhile)
 *
 * "Who sent it" is whoever was signed in: in the request itself or, for the
 * queued e-mails the cron worker sends later, carried in the job's hidden
 * context from when it was queued (rememberActor()). None for the scheduler
 * and the public forms.
 *
 * Logging never gets in the way of an e-mail: a failure here is reported and
 * swallowed. Wired up in AppServiceProvider.
 */
final class EmailLogger
{
    /** Hidden context key: the id of the user signed in when the e-mail was queued. */
    public const ACTOR_CONTEXT = 'email_log_actor_id';

    /** @var array{0: int, 1: array}|null The message on its way to the mail server, and what is known of it. */
    private ?array $current = null;

    /** Whether the queued job being run has logged its e-mail. */
    private bool $jobLogged = false;

    /** Which try the queued job being run is, or null outside a job. */
    private ?int $attempt = null;

    /** Context::dehydrating — a job is being queued: carry who is signed in. */
    public static function rememberActor(ContextRepository $context): void
    {
        if ($context->hasHidden(self::ACTOR_CONTEXT)) {
            return;
        }

        try {
            $id = Auth::id();
        } catch (Throwable) {
            $id = null;
        }

        if ($id) {
            $context->addHidden(self::ACTOR_CONTEXT, $id);
        }
    }

    /** MessageSending — the message is about to go to the mail server. */
    public function remember(object $message, array $data): void
    {
        try {
            $this->current = [spl_object_id($message), $this->describe($data)];
        } catch (Throwable $e) {
            $this->current = null;
            report($e);
        }
    }

    /**
     * LoggedTransport — the mail server's answer: the sent message when it
     * accepted it, or the error when it did not.
     */
    public function record(RawMessage $message, ?Throwable $error, ?SentMessage $sent = null): void
    {
        $known = $this->current && $this->current[0] === spl_object_id($message) ? $this->current[1] : null;
        $this->current = null;

        if (! $message instanceof Email) {
            return;
        }

        try {
            $recipients = [];

            foreach ([...$message->getTo(), ...$message->getCc(), ...$message->getBcc()] as $address) {
                $recipients[mb_strtolower($address->getAddress())] ??= [$address->getAddress(), $address->getName()];
            }

            $this->write($recipients, $known ?? $this->describe([]), $message->getSubject(), $error, $sent?->getMessageId());
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** JobProcessing — a queued job starts (or retries). */
    public function jobStarted(int $attempt): void
    {
        $this->jobLogged = false;
        $this->current   = null;
        $this->attempt   = $attempt;
    }

    /** JobProcessed — the job is done: what follows is not part of it. */
    public function jobEnded(): void
    {
        $this->attempt = null;
    }

    /**
     * JobExceptionOccurred — a queued e-mail failed. When the mail server
     * refused it, record() has logged that already; otherwise it never got
     * that far, and this logs it as failed from what the job holds.
     */
    public function jobFailed(Job $job, Throwable $error): void
    {
        if ($this->jobLogged) {
            $this->jobEnded();

            return;
        }

        try {
            $payload = $job->payload();
            $class   = $payload['displayName'] ?? null;

            if (! is_string($class) || ! is_subclass_of($class, Mailable::class)) {
                return;
            }

            // The job itself may be what failed to load (a deleted record).
            try {
                $mailable = unserialize($payload['data']['command'] ?? '')->mailable ?? null;
            } catch (Throwable) {
                $mailable = null;
            }

            $recipients = [];
            $subject    = null;
            $data       = ['__laravel_mailable' => $class];

            if ($mailable instanceof Mailable) {
                foreach ([...$mailable->to, ...$mailable->cc, ...$mailable->bcc] as $to) {
                    $recipients[mb_strtolower((string) $to['address'])] ??= [(string) $to['address'], $to['name'] ?? null];
                }

                try {
                    $subject = method_exists($mailable, 'envelope') ? $mailable->envelope()->subject : null;
                    $data    = $mailable->buildViewData();
                } catch (Throwable) {
                    // What could be read is enough.
                }

                $subject ??= $mailable->subject;
            }

            $this->write($recipients ?: ['(unknown)' => ['(unknown)', null]], $this->describe($data), $subject, $error, null);
        } catch (Throwable $e) {
            report($e);
        } finally {
            $this->jobEnded();
        }
    }

    /**
     * One row per recipient.
     *
     * @param  array<string, array{0: string, 1: ?string}>  $recipients  lower-case address => [address as written, name]
     */
    private function write(array $recipients, array $about, ?string $subject, ?Throwable $error, ?string $messageId): void
    {
        $this->jobLogged = true;

        $users = $this->usersByEmail(array_column($recipients, 0));
        $now   = now();
        $rows  = [];

        foreach ($recipients as $email => [, $name]) {
            $user = $users[$email] ?? null;
            [$division, $role] = $this->roleOf($user);

            $rows[] = $about + [
                'status'             => $error ? EmailLog::FAILED : EmailLog::SENT,
                'subject'            => $subject !== null ? Str::limit($subject, 250, '') : null,
                'recipient_email'    => Str::limit((string) $email, 250, ''),
                'recipient_name'     => Str::limit((string) ($user?->name ?: $name), 250, '') ?: null,
                'recipient_division' => $division,
                'recipient_role'     => $role,
                'error'              => $error ? Str::limit($error->getMessage(), 1000) : null,
                'message_id'         => $messageId !== null ? Str::limit($messageId, 250, '') : null,
                'attempt'            => $this->attempt,
                'created_at'         => $now,
            ];
        }

        EmailLog::insert($rows);
    }

    /** What the e-mail is about and who sent it, from its mailable's data. */
    private function describe(array $data): array
    {
        $actor = $this->actor();
        [$division, $role] = $this->roleOf($actor);
        [$application, $typeId, $label] = $this->recordOf($data);

        $class = $data['__laravel_mailable'] ?? $data['__laravel_notification'] ?? null;

        return [
            'mailable'              => is_string($class) ? Str::limit(class_basename($class), 100, '') : null,
            'actor_user_id'         => $actor?->id,
            'actor_name'            => $actor ? Str::limit((string) $actor->name, 250, '') : null,
            'actor_division'        => $division,
            'actor_role'            => $role,
            'application_id'        => $application?->id,
            'accreditation_type_id' => $typeId,
            'record_label'          => $label !== null ? Str::limit((string) $label, 100, '') : null,
        ];
    }

    private function actor(): ?User
    {
        try {
            $user = Auth::user();
        } catch (Throwable) {
            $user = null;
        }

        // A queued e-mail, sent by the worker: who queued it.
        if (! $user && ($id = Context::getHidden(self::ACTOR_CONTEXT))) {
            $user = User::find($id);
        }

        return $user instanceof User ? $user : null;
    }

    /** [division, role]: an admin's, [null, Applicant] for an applicant account, nulls for no account. */
    private function roleOf(?User $user): array
    {
        if (! $user) {
            return [null, null];
        }

        $division = AdminAccess::division($user);

        return $division ? [$division, AdminAccess::role($user)] : [null, EmailLog::APPLICANT];
    }

    /**
     * [application, accreditation type id, label] of the record the e-mail is
     * about, from the models the mailables carry.
     */
    private function recordOf(array $data): array
    {
        $get = fn (string $key, string $class) => ($data[$key] ?? null) instanceof $class ? $data[$key] : null;

        $direct        = $get('application', Application::class);
        $accreditation = $get('accreditation', Accreditation::class);
        $reference     = null;

        // NTC and post-training reports: their own reference, under the accreditation.
        $report = $get('ntcReport', NtcReport::class) ?? $get('report', PostTrainingReport::class);

        if ($report) {
            $reference       = $report->reference_number;
            $accreditation ??= $report->loadMissing('accreditation')->accreditation;
        }

        $application = $direct ?? $accreditation?->loadMissing('application')->application;

        $instructor = $get('instructor', Instructor::class)
            ?? $get('credential', InstructorCredential::class)?->loadMissing('instructor')->instructor;
        $application ??= $instructor?->loadMissing('application')->application;

        // The applicant's "application submitted" e-mail carries only the tracking number.
        if (! $application && is_string($data['trackingNumber'] ?? null)) {
            $application = Application::where('tracking_number', $data['trackingNumber'])->first();
        }

        return [
            $application,
            $accreditation?->accreditation_type_id ?? $application?->accreditation_type_id,
            $reference ?? $direct?->tracking_number ?? $accreditation?->accreditation_number ?? $application?->tracking_number,
        ];
    }

    /**
     * The accounts behind the addresses, keyed by lower-case e-mail.
     *
     * Matched on users.email as it is (its unique index serves this) — as
     * the address was written and in lower case — rather than on
     * LOWER(email), which no index serves and so reads every account.
     *
     * @return array<string, User>
     */
    private function usersByEmail(array $emails): array
    {
        $emails = array_values(array_unique(array_filter(
            [...$emails, ...array_map('mb_strtolower', $emails)],
            fn ($email) => str_contains((string) $email, '@')
        )));

        if (! $emails) {
            return [];
        }

        return User::with(['adminProfile.adminRole', 'adminProfile.division'])
            ->whereIn('email', $emails)
            ->get()
            ->keyBy(fn (User $user) => mb_strtolower($user->email))
            ->all();
    }
}
