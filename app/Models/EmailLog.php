<?php

namespace App\Models;

use App\Support\AdminAccess;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * One recipient of one e-mail ARMS sent, and whether the mail server took it.
 *
 * Written only by App\Services\EmailLogger, append-only. "Sent" means the
 * mail server ARMS sends through accepted the message; what the recipient's
 * own server does with it afterwards (spam folder, a later bounce) is not
 * known here.
 */
class EmailLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Rows older than this are deleted every night (model:prune, routes/console.php). */
    public const RETENTION_MONTHS = 12;

    public const SENT   = 'sent';
    public const FAILED = 'failed';

    /** Stored as the recipient's / sender's role when it is an applicant account. */
    public const APPLICANT = 'Applicant';

    /** HCD roles with an Email Logs page: each sees the e-mails sent to or by its role. */
    public const HCD_ROLES = ['Team Lead', 'Evaluator', 'Training Evaluator'];

    protected $fillable = [
        'status',
        'subject',
        'mailable',
        'recipient_email',
        'recipient_name',
        'recipient_division',
        'recipient_role',
        'actor_user_id',
        'actor_name',
        'actor_division',
        'actor_role',
        'application_id',
        'accreditation_type_id',
        'record_label',
        'error',
        'message_id',
        'attempt',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'attempt'    => 'integer',
    ];

    /** The nightly prune: past the retention period (served by email_logs_created_idx). */
    public function prunable()
    {
        return static::where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }

    /**
     * HCD: the e-mails sent to admins holding this HCD role, and those sent
     * while an admin holding it was at work (e.g. an Evaluator's rejection
     * e-mail to the applicant).
     */
    public function scopeForHcdRole($query, string $role)
    {
        return $query->where(function ($q) use ($role) {
            $q->where(fn ($to) => $to->where('recipient_division', AdminAccess::HCD)->where('recipient_role', $role))
              ->orWhere(fn ($by) => $by->where('actor_division', AdminAccess::HCD)->where('actor_role', $role));
        });
    }

    /**
     * Accreditation, every role: every OSH Practitioner / OSH Consultant
     * e-mail, and any other e-mail sent to or by the division's admins (the
     * FATPro payment and certificate-release steps are theirs).
     */
    public function scopeForAccreditation($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('accreditation_type_id', AdminAccess::accreditationDivisionTypes())
              ->orWhere('recipient_division', AdminAccess::ACCREDITATION)
              ->orWhere('actor_division', AdminAccess::ACCREDITATION);
        });
    }
}
