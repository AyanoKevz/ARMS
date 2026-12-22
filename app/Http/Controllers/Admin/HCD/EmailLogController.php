<?php

namespace App\Http\Controllers\Admin\HCD;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Support\AdminAccess;
use App\Support\EmailLogTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * HCD's Email Logs: whether each e-mail was sent or failed.
 *
 * Each role sees the e-mails related to it — those sent to its admins, and
 * those sent while one of its admins was at work — like the Audit Logs, one
 * role per page. The role is the signed-in account's own, never the request's.
 */
class EmailLogController extends Controller
{
    public function index()
    {
        $role = $this->viewerRole();

        return view('admin.email_logs', [
            'heading' => "{$role} Emails",
            'intro'   => "Emails sent to a {$role}, and emails sent while a {$role} was at work "
                       . '(for example, to an applicant). You see your own role\'s emails only.',
            'dataUrl' => route('admin.hcd.email_logs.data'),
        ]);
    }

    /** One page of rows (DataTables server-side protocol). */
    public function data(Request $request): JsonResponse
    {
        $role = $this->viewerRole();

        return EmailLogTable::json(fn () => EmailLog::forHcdRole($role), $request);
    }

    /** The signed-in HCD admin's role, if it is one with an Email Logs page. */
    private function viewerRole(): string
    {
        $user = auth()->user();
        $role = (string) AdminAccess::role($user);

        abort_unless(
            AdminAccess::inDivision($user, AdminAccess::HCD) && in_array($role, EmailLog::HCD_ROLES, true),
            403,
            'Unauthorized action. Your role does not have an email log.'
        );

        return $role;
    }
}
