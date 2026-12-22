<?php

namespace App\Http\Controllers\Admin\Accreditation;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Support\EmailLogTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Accreditation division's Email Logs, the same for every role: whether
 * each OSH Practitioner / OSH Consultant e-mail was sent or failed, with any
 * other e-mail sent to or by the division's admins (EmailLog::forAccreditation).
 * Open to the division only (admin.division:Accreditation on the routes).
 */
class EmailLogController extends Controller
{
    public function index()
    {
        return view('admin.email_logs', [
            'heading' => 'Accreditation Division Emails',
            'intro'   => 'Every OSH Practitioner and OSH Consultant email, to applicants and admins, '
                       . 'and every other email sent to or by the Accreditation Division.',
            'dataUrl' => route('admin.accreditation.email_logs.data'),
        ]);
    }

    /** One page of rows (DataTables server-side protocol). */
    public function data(Request $request): JsonResponse
    {
        return EmailLogTable::json(fn () => EmailLog::forAccreditation(), $request);
    }
}
