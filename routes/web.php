<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\AdminInvitationController;
use App\Http\Controllers\Admin\HCD\ApplicationController as HCDApplicationController;
use App\Http\Controllers\Admin\Accreditation\ApplicationController as AccreditationApplicationController;
use App\Http\Controllers\Admin\Accreditation\PractitionerController as AccreditationPractitionerController;
use App\Http\Controllers\Admin\Accreditation\DivisionController as AccreditationDivisionController;
use App\Http\Controllers\Admin\Accreditation\InterviewSlotController as AccreditationInterviewSlotController;
use App\Http\Controllers\Applicant\InstructorController as ApplicantInstructorController;
use App\Http\Controllers\Applicant\RenewalController;
use App\Http\Controllers\Applicant\PractitionerRenewalController;
use App\Http\Controllers\Applicant\NtcController;
use App\Http\Controllers\Applicant\PostTrainingReportController;
use App\Http\Controllers\Admin\HCD\NtcController as AdminNtcController;
use App\Http\Controllers\Admin\HCD\PostTrainingReportController as AdminPostTrainingReportController;
use App\Http\Controllers\Admin\HCD\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\HCD\EmailLogController as HCDEmailLogController;
use App\Http\Controllers\Admin\Accreditation\EmailLogController as AccreditationEmailLogController;
use App\Http\Controllers\Admin\HCD\GraduateVisitorController as AdminGraduateVisitorController;
use App\Http\Controllers\GraduateLookupController;
use App\Http\Controllers\Admin\HCD\FirstAiderCertificateController as AdminFirstAiderCertificateController;
use App\Http\Controllers\Applicant\FirstAiderCertificateController as ApplicantFirstAiderCertificateController;

// LANDING PAGE 
Route::get('/', function () {
    if (Auth::check()) {
        return AuthController::redirectAuthenticatedUser(Auth::user());
    }

    // Cached: this is the public entry point, so every visitor was making a
    // cross-region round trip to Supabase for counts that only change when an
    // accreditation is approved or revoked.
    $typeCounts = \App\Services\CacheService::remember(
        \App\Services\CacheService::landingStatsKey(),
        \App\Services\CacheService::TTL_DASHBOARD,
        fn () => \App\Models\Accreditation::where('status', 'active')
            ->selectRaw('accreditation_type_id, count(*) as total')
            ->groupBy('accreditation_type_id')
            ->pluck('total', 'accreditation_type_id')
    );

    $stats = [
        ['num' => $typeCounts->get(1, 0), 'label' => 'Practitioners'],
        ['num' => $typeCounts->get(2, 0), 'label' => 'Consultants'],
        ['num' => $typeCounts->get(5, 0), 'label' => 'STO'],
        ['num' => $typeCounts->get(6, 0), 'label' => 'SCO'],
        ['num' => $typeCounts->get(7, 0), 'label' => 'FATPro'],
        ['num' => $typeCounts->get(3, 0), 'label' => 'WEM Providers'],
        ['num' => $typeCounts->get(4, 0), 'label' => 'CHETO'],
    ];

    return view('landing.index', compact('stats'));
})->middleware('prevent-back-history');

// Registration — show form
Route::get('/register', function () {
    if (Auth::check()) {
        return AuthController::redirectAuthenticatedUser(Auth::user());
    }
    return view('landing.register');
})->name('register')->middleware('prevent-back-history');

// Registration — process form & send verification email
Route::post('/register', [RegistrationController::class, 'store'])->name('register.store')->middleware('throttle:5,1');
// "Review Details" for OSH Practitioner: renders the AF-PCN-A1 form, stores nothing.
Route::post('/register/practitioner/preview', [RegistrationController::class, 'previewPractitioner'])->name('register.practitioner.preview')->middleware('throttle:30,1');

// Email verification link
Route::get('/verify-email/{token}', [RegistrationController::class, 'verify'])->name('register.verify')->middleware('throttle:20,1');

Route::get('/login', function () {
    if (Auth::check()) {
        return AuthController::redirectAuthenticatedUser(Auth::user());
    }
    return view('landing.login');
})->name('login')->middleware('prevent-back-history');

Route::post('/login', [AuthController::class, 'login'])->name('login.post')->middleware('throttle:5,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
// Touched by the idle-timeout warning to extend the session. Kept out of the
// 'prevent-back-history' group below — it never renders a page to go back to.
Route::post('/session/keep-alive', [AuthController::class, 'keepAlive'])
    ->middleware('auth')
    ->name('session.keep_alive');

// Dashboard placeholders
Route::middleware(['auth', 'prevent-back-history'])->group(function () {
    // ── Profile routes (available to any authenticated user) ──────────
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/change-password', [ProfileController::class, 'changePassword'])->name('profile.change_password');
    // Before /profile/{user}, which would take "application-form" for a user id.
    Route::get('/profile/application-form', [ProfileController::class, 'applicationForm'])->name('profile.application_form');
    Route::get('/profile/{user}', [ProfileController::class, 'show'])->name('profile.show');

    Route::prefix('applicant')->name('applicant.')->group(function () {
        // OSH Practitioners have their own dashboard (no reports, instructors
        // or first-aider certificates — see EnsureFatproPortal).
        Route::get('/dashboard', function () {
            return auth()->user()->usesPractitionerPortal()
                ? view('applicant.practitioner.dashboard')
                : view('applicant.dashboard');
        })->name('dashboard');

        // Notifications. The admin portal has its own copies of these under the
        // 'admin' allow-list, which an applicant cannot pass — so applicants
        // need their own pair for the bell dropdown to work at all.
        Route::get('/notifications/{id}/read', function ($id) {
            $notification = auth()->user()->notifications()->findOrFail($id);
            $notification->markAsRead();
            return redirect($notification->data['link'] ?? route('applicant.dashboard'));
        })->name('notifications.read');

        Route::post('/notifications/mark-all-read', function () {
            auth()->user()->unreadNotifications->markAsRead();
            return back();
        })->name('notifications.mark_all_read');

        // ── OSH Practitioner / Consultant renewal: the AF-PCR-A2 ───────────
        // Filed and followed here (not on the public tracking page): the
        // form, then the renewal's interview booking, corrections and payment.
        Route::middleware('practitioner.portal')->prefix('practitioner/renewal')->group(function () {
            Route::get('/', [PractitionerRenewalController::class, 'index'])->name('practitioner.renewal');
            Route::post('/', [PractitionerRenewalController::class, 'store'])->name('practitioner.renewal.store')->middleware('throttle:5,1');
            Route::post('/preview', [PractitionerRenewalController::class, 'preview'])->name('practitioner.renewal.preview')->middleware('throttle:30,1');
            Route::get('/certificate', [PractitionerRenewalController::class, 'certificate'])->name('practitioner.renewal.certificate');
            Route::post('/interview', [PractitionerRenewalController::class, 'bookInterview'])->name('practitioner.renewal.interview')->middleware('throttle:10,1');
            Route::post('/resubmit', [PractitionerRenewalController::class, 'resubmit'])->name('practitioner.renewal.resubmit')->middleware('throttle:5,1');
            Route::post('/payment', [PractitionerRenewalController::class, 'payment'])->name('practitioner.renewal.payment')->middleware('throttle:5,1');
        });

        // ── FATPro-only pages: closed to the practitioner portal ──────────
        Route::middleware('fatpro.portal')->group(function () {

        // FATPro Instructor Management
        Route::get('/instructors',[ApplicantInstructorController::class, 'index'])->name('instructors.index');
        Route::post('/instructors', [ApplicantInstructorController::class, 'store'])->name('instructors.store')->middleware('throttle:5,1');
        Route::get('/instructors/{instructor}', [ApplicantInstructorController::class, 'show'])->name('instructors.show');
        Route::delete('/instructors/{instructor}', [ApplicantInstructorController::class, 'destroy'])->name('instructors.destroy')->middleware('throttle:5,1');
        Route::post('/instructors/{instructor}/update-name', [ApplicantInstructorController::class, 'updateName'])->name('instructors.update_name');
        Route::post('/instructors/{instructor}/batch-update', [ApplicantInstructorController::class, 'batchUpdate'])->name('instructors.batch_update')->middleware('throttle:5,1');

        // First-aider certificate renewal during an active accreditation.
        Route::post('/first-aider-certificate', [ApplicantFirstAiderCertificateController::class, 'store'])->name('first_aider_certificate.store')->middleware('throttle:5,1');
        // Note: instructor update requests are now admin-initiated only

        // Renewal / Reinstatement
        Route::get('/renewal', [RenewalController::class, 'index'])->name('renewal.index');
        Route::post('/renewal', [RenewalController::class, 'store'])->name('renewal.store')->middleware('throttle:5,1');
        Route::get('/renewal/reupload', [RenewalController::class, 'reupload'])->name('renewal.reupload');
        Route::post('/renewal/reupload', [RenewalController::class, 'submitReupload'])->name('renewal.reupload.store')->middleware('throttle:5,1');
        Route::post('/renewal/submit-payment', [RenewalController::class, 'submitPaymentPortal'])->name('renewal.submit_payment')->middleware('throttle:5,1');

        // Notice to Conduct (NTC)
        Route::get('/ntc', [NtcController::class, 'index'])->name('ntc.index');
        Route::post('/ntc', [NtcController::class, 'store'])->name('ntc.store')->middleware('throttle:10,1');
        Route::get('/ntc/documents/{document}/view', [NtcController::class, 'serveDocument'])->name('ntc.document.view');
        Route::post('/ntc/documents/{document}/reupload', [NtcController::class, 'reuploadDocument'])->name('ntc.document.reupload')->middleware('throttle:10,1');
        Route::post('/ntc/{ntcReport}/reupload', [NtcController::class, 'reuploadBatch'])->name('ntc.reupload_batch')->middleware('throttle:10,1');
        Route::post('/ntc/{ntcReport}/report-of-changes', [NtcController::class, 'submitReportChanges'])->name('ntc.report_changes')->middleware('throttle:10,1');
        Route::post('/ntc/{ntcReport}/cancel', [NtcController::class, 'cancel'])->name('ntc.cancel')->middleware('throttle:10,1');

        // Post Training Report. Filed from the NTC page — the obligation belongs
        // to a Notice to Conduct, so it is shown against it rather than on a page
        // of its own. The index route is kept as a redirect because reminder
        // emails already in inboxes point at it.
        Route::get('/post-training', fn () => redirect()->route('applicant.ntc.index'))->name('post_training.index');
        // ID pictures upload one at a time while the Directory is being encoded.
        // Posted together they would have to fit one request's post_max_size, and
        // a host at PHP's default max_file_uploads would silently drop the rest.
        // Static paths first: /post-training/{ntcReport} would otherwise
        // match these and fail to resolve the model.
        Route::post('/post-training/stage-document', [PostTrainingReportController::class, 'stageDocument'])->name('post_training.stage_document')->middleware('throttle:60,1');
        Route::post('/post-training/participant-photo', [PostTrainingReportController::class, 'stageParticipantPhoto'])->name('post_training.participant_photo')->middleware('throttle:120,1');
        Route::post('/post-training/{ntcReport}', [PostTrainingReportController::class, 'store'])->name('post_training.store')->middleware('throttle:10,1');
        Route::post('/post-training/{postTrainingReport}/participants', [PostTrainingReportController::class, 'updateParticipants'])->name('post_training.participants.update')->middleware('throttle:10,1');
        Route::post('/post-training/{postTrainingReport}/instructors', [PostTrainingReportController::class, 'updateInstructors'])->name('post_training.instructors.update')->middleware('throttle:10,1');
        Route::post('/post-training/{postTrainingReport}/corrections', [PostTrainingReportController::class, 'submitCorrections'])->name('post_training.corrections')->middleware('throttle:10,1');

        // Drafts: an unfinished report is kept between sittings. Saving is
        // frequent and cheap, so the throttle is far looser than a submit.
        Route::post('/post-training/{ntcReport}/draft', [PostTrainingReportController::class, 'saveDraft'])->name('post_training.draft.save')->middleware('throttle:120,1');
        Route::delete('/post-training/{ntcReport}/draft', [PostTrainingReportController::class, 'discardDraft'])->name('post_training.draft.discard')->middleware('throttle:30,1');

        }); // fatpro.portal
    });

    // 'admin' is the allow-list that the controllers' per-role deny-lists do not
    // provide: an applicant has no admin_profile, so those checks pass for them.
    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {

        // Notification Routes
        Route::get('/notifications/{id}/read', function ($id) {
            $notification = auth()->user()->notifications()->findOrFail($id);
            $notification->markAsRead();
            return redirect($notification->data['link'] ?? '/admin/hcd/dashboard');
        })->name('notifications.read');

        Route::post('/notifications/mark-all-read', function () {
            auth()->user()->unreadNotifications->markAsRead();
            return back();
        })->name('notifications.mark_all_read');

        Route::prefix('hcd')->name('hcd.')->group(function () {
            Route::get('/dashboard', [HCDApplicationController::class, 'dashboard'])->name('dashboard');
            Route::get('/applications/pending', [HCDApplicationController::class, 'pending'])->name('applications.pending');
            Route::get('/applications/under-review', [HCDApplicationController::class, 'underReview'])->name('applications.under_review');
            Route::get('/applications/archived', [HCDApplicationController::class, 'archived'])->name('applications.archived');
            Route::delete('/applications/{application}', [HCDApplicationController::class, 'destroy'])->name('applications.destroy');
            Route::post('/applications/{application}/update-evaluation', [HCDApplicationController::class, 'updateToEvaluation'])->name('applications.update_evaluation');
            Route::post('/applications/{application}/schedule-interview', [HCDApplicationController::class, 'scheduleInterview'])->name('applications.schedule_interview');
            Route::post('/applications/{application}/start-interview', [HCDApplicationController::class, 'startInterview'])->name('applications.start_interview');
            Route::post('/applications/{application}/stop-interview', [HCDApplicationController::class, 'stopInterview'])->name('applications.stop_interview');
            Route::get('/interviews/check-slot', [HCDApplicationController::class, 'checkInterviewSlot'])->name('interviews.check_slot');
            Route::post('/applications/{application}/finalize-evaluation', [HCDApplicationController::class, 'finalizeEvaluation'])->name('applications.finalize_evaluation');
            Route::post('/applications/{application}/evaluate-item', [HCDApplicationController::class, 'evaluateItem'])->name('applications.evaluate_item');
            Route::post('/documents/{document}/evaluate', [HCDApplicationController::class, 'evaluateDocument'])->name('documents.evaluate');
            Route::get('/interviews/pending', [HCDApplicationController::class, 'pendingInterview'])->name('interviews.pending');
            Route::get('/interviews/scheduled', [HCDApplicationController::class, 'scheduledInterviews'])->name('interviews.scheduled');
            Route::post('/applications/{application}/interview-result', [HCDApplicationController::class, 'recordInterviewResult'])->name('applications.interview_result');
            Route::post('/instructors/{instructor}/request-update', [HCDApplicationController::class, 'requestInstructorUpdate'])->name('instructors.request_update');
            Route::post('/instructors/{instructor}/complete-update', [HCDApplicationController::class, 'completeInstructorUpdate'])->name('instructors.complete_update');
            Route::post('/instructors/{instructor}/reject-update', [HCDApplicationController::class, 'rejectInstructorUpdate'])->name('instructors.reject_update');

            // First-aider certificate renewals, reviewed from the application page.
            Route::get('/first-aider-certificates/{submission}/view', [AdminFirstAiderCertificateController::class, 'view'])->name('first_aider_certificates.view');
            Route::post('/first-aider-certificates/{submission}/approve', [AdminFirstAiderCertificateController::class, 'approve'])->name('first_aider_certificates.approve');
            Route::post('/first-aider-certificates/{submission}/reject', [AdminFirstAiderCertificateController::class, 'reject'])->name('first_aider_certificates.reject');

            // Payment and Recommendation
            Route::get('/applications/awaiting-payment', [HCDApplicationController::class, 'awaitingPaymentList'])->name('applications.awaiting_payment');
            Route::get('/applications/releasing', [HCDApplicationController::class, 'releasingList'])->name('applications.releasing');

            Route::get('/applications/{application}', [HCDApplicationController::class, 'show'])->name('applications.show');
            Route::match(['get', 'post'], '/applications/{application}/generate-recommendation', [HCDApplicationController::class, 'generateRecommendationPDF'])->name('applications.generate_recommendation');
            Route::post('/applications/{application}/request-payment', [HCDApplicationController::class, 'requestPayment'])->name('applications.request_payment');
            Route::post('/applications/{application}/evaluate-payment', [HCDApplicationController::class, 'evaluatePayment'])->name('applications.evaluate_payment');
            Route::post('/applications/{application}/archive-payment', [HCDApplicationController::class, 'archiveFromPayment'])->name('applications.archive_payment');

            // Directories (using main ApplicationController)
            Route::get('/directory/admins', [HCDApplicationController::class, 'adminsList'])->name('directory.admins');
            Route::post('/directory/admins/invite', [HCDApplicationController::class, 'inviteAdmin'])->name('directory.admins.invite');
            Route::get('/directory/fatpros', [HCDApplicationController::class, 'activeFatprosList'])->name('directory.fatpros');
            Route::get('/directory/fatpros/inactive', [HCDApplicationController::class, 'inactiveFatprosList'])->name('directory.fatpros.inactive');

            // Accreditation Certificate & Archiving
            Route::get('/accreditations/{accreditation}/certificate', [HCDApplicationController::class, 'downloadCertificate'])->name('accreditations.certificate');
            Route::post('/accreditations/{accreditation}/revoke', [HCDApplicationController::class, 'revokeAccreditation'])->name('accreditations.revoke');
            Route::post('/accreditations/{accreditation}/archive', [HCDApplicationController::class, 'archiveAccreditation'])->name('accreditations.archive');
            Route::post('/accreditations/{accreditation}/unarchive', [HCDApplicationController::class, 'unarchiveAccreditation'])->name('accreditations.unarchive');
            Route::post('/applications/{application}/unarchive', [HCDApplicationController::class, 'unarchiveApplication'])->name('applications.unarchive');
            Route::post('/accreditations/{accreditation}/upload-scanned', [HCDApplicationController::class, 'uploadScannedCertificate'])->name('accreditations.upload_scanned');
            Route::get('/accreditations/{accreditation}/view-scanned', [HCDApplicationController::class, 'viewScannedCertificate'])->name('accreditations.view_scanned');

            // Renewal / Reinstatement
            Route::get('/renewal/pending', [HCDApplicationController::class, 'renewalPending'])->name('renewal.pending');
            Route::get('/renewal/under-review', [HCDApplicationController::class, 'renewalUnderReview'])->name('renewal.under_review');

            // Reports
            Route::get('/reports/ntc', [AdminNtcController::class, 'index'])->name('reports.ntc.index');
            Route::get('/reports/cancelled', [AdminNtcController::class, 'cancelledIndex'])->name('reports.cancelled.index');
            Route::get('/reports/report-changes', [AdminNtcController::class, 'reportChangesIndex'])->name('reports.report_changes.index');
            Route::get('/reports/ntc/{ntcReport}', [AdminNtcController::class, 'show'])->name('reports.ntc.show');
            Route::post('/reports/ntc/documents/{document}/evaluate', [AdminNtcController::class, 'evaluateDocument'])->name('reports.ntc.documents.evaluate');
            Route::post('/reports/ntc/{ntcReport}/finalize-evaluation', [AdminNtcController::class, 'finalizeEvaluation'])->name('reports.ntc.finalize_evaluation');
            Route::post('/reports/ntc/{ntcReport}/details', [AdminNtcController::class, 'updateDetails'])->name('reports.ntc.details.update')->middleware('throttle:10,1');

            // Post Training Reports
            Route::get('/reports/post-training', [AdminPostTrainingReportController::class, 'index'])->name('reports.post_training.index');
            Route::get('/reports/post-training/{postTrainingReport}', [AdminPostTrainingReportController::class, 'show'])->name('reports.post_training.show');
            Route::post('/reports/post-training/documents/{document}/evaluate', [AdminPostTrainingReportController::class, 'evaluateDocument'])->name('reports.post_training.documents.evaluate');
            Route::post('/reports/post-training/{postTrainingReport}/finalize-evaluation', [AdminPostTrainingReportController::class, 'finalizeEvaluation'])->name('reports.post_training.finalize_evaluation');

            // Audit Logs — each role sees its own role's entries only.
            Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])->name('audit_logs.index');
            Route::get('/audit-logs/data', [AdminAuditLogController::class, 'data'])->name('audit_logs.data')->middleware('throttle:120,1');

            // Email Logs — sent or failed; each role sees the e-mails sent to or by its role.
            Route::get('/email-logs', [HCDEmailLogController::class, 'index'])->name('email_logs.index');
            Route::get('/email-logs/data', [HCDEmailLogController::class, 'data'])->name('email_logs.data')->middleware('throttle:120,1');

            // Who used the public Graduate Lookup, and what they searched.
            Route::get('/graduate-visitors', [AdminGraduateVisitorController::class, 'index'])->name('graduate_visitors.index');
            Route::get('/graduate-visitors/data', [AdminGraduateVisitorController::class, 'data'])->name('graduate_visitors.data')->middleware('throttle:120,1');
        });

        // ── Accreditation Division (Verifier Portal) ──────────────────────
        Route::prefix('accreditation')->name('accreditation.')->group(function () {
            Route::get('/dashboard', [AccreditationApplicationController::class, 'dashboard'])->name('dashboard');

            // Recommendation & Payment
            Route::get('/applications/awaiting-payment', [AccreditationApplicationController::class, 'awaitingPaymentList'])->name('applications.awaiting_payment');
            Route::get('/applications/releasing', [AccreditationApplicationController::class, 'releasingList'])->name('applications.releasing');
            Route::get('/applications/{application}', [AccreditationApplicationController::class, 'show'])->name('applications.show');
            Route::match(['get', 'post'], '/applications/{application}/generate-recommendation', [AccreditationApplicationController::class, 'generateRecommendationPDF'])->name('applications.generate_recommendation');
            Route::post('/applications/{application}/request-payment', [AccreditationApplicationController::class, 'requestPayment'])->name('applications.request_payment');
            Route::post('/applications/{application}/evaluate-payment', [AccreditationApplicationController::class, 'evaluatePayment'])->name('applications.evaluate_payment');
            Route::post('/applications/{application}/archive-payment', [AccreditationApplicationController::class, 'archiveFromPayment'])->name('applications.archive_payment');

            // Certificate Issuance
            Route::get('/accreditations/{accreditation}/certificate', [AccreditationApplicationController::class, 'downloadCertificate'])->name('accreditations.certificate');
            Route::post('/accreditations/{accreditation}/upload-scanned', [AccreditationApplicationController::class, 'uploadScannedCertificate'])->name('accreditations.upload_scanned');
            Route::get('/accreditations/{accreditation}/view-scanned', [AccreditationApplicationController::class, 'viewScannedCertificate'])->name('accreditations.view_scanned');

            // Admin directory (own portal admins list)
            Route::get('/directory/admins', [AccreditationApplicationController::class, 'adminsList'])->name('directory.admins');
            Route::post('/directory/admins/invite', [AccreditationApplicationController::class, 'inviteAdmin'])->name('directory.admins.invite');

            // OSH Consultant — new applications. Same form and process as
            // OSH Practitioner, so only its own two lists live here; an
            // application opens on the practitioner pages below.
            Route::prefix('consultant')->name('consultant.')->middleware('admin.division:Accreditation')->group(function () {
                Route::get('/new/pending', [AccreditationPractitionerController::class, 'consultantPending'])->name('new.pending');
                Route::get('/new/under-review', [AccreditationPractitionerController::class, 'consultantUnderReview'])->name('new.under_review');
                Route::get('/renewal/pending', [AccreditationPractitionerController::class, 'consultantRenewalPending'])->name('renewal.pending');
                Route::get('/renewal/under-review', [AccreditationPractitionerController::class, 'consultantRenewalUnderReview'])->name('renewal.under_review');
            });

            // OSH Practitioner (and OSH Consultant) — new applications and
            // renewals, one process. Accreditation division only.
            // Reinstatement is not open yet.
            Route::prefix('practitioner')->name('practitioner.')->middleware('admin.division:Accreditation')->group(function () {
                Route::get('/new/pending', [AccreditationPractitionerController::class, 'pending'])->name('new.pending');
                Route::get('/new/under-review', [AccreditationPractitionerController::class, 'underReview'])->name('new.under_review');
                Route::get('/renewal/pending', [AccreditationPractitionerController::class, 'renewalPending'])->name('renewal.pending');
                Route::get('/renewal/under-review', [AccreditationPractitionerController::class, 'renewalUnderReview'])->name('renewal.under_review');
                Route::get('/applications/{application}', [AccreditationPractitionerController::class, 'show'])->name('show');
                Route::get('/applications/{application}/application-form', [AccreditationPractitionerController::class, 'applicationForm'])->name('application_form');
                Route::get('/applications/{application}/photo', [AccreditationPractitionerController::class, 'photo'])->name('photo');
                Route::post('/applications/{application}/start', [AccreditationPractitionerController::class, 'start'])->name('start');
                Route::post('/applications/{application}/evaluate-item', [AccreditationPractitionerController::class, 'evaluateItem'])->name('evaluate_item');
                Route::post('/applications/{application}/finalize-evaluation', [AccreditationPractitionerController::class, 'finalizeEvaluation'])->name('finalize_evaluation');
                Route::post('/applications/{application}/start-interview', [AccreditationPractitionerController::class, 'startInterview'])->name('start_interview');
                Route::post('/applications/{application}/stop-interview', [AccreditationPractitionerController::class, 'stopInterview'])->name('stop_interview');
                Route::post('/applications/{application}/interview-result', [AccreditationPractitionerController::class, 'recordInterviewResult'])->name('interview_result');
                Route::match(['get', 'post'], '/applications/{application}/generate-recommendation', [AccreditationPractitionerController::class, 'generateRecommendation'])->name('generate_recommendation');
                Route::post('/applications/{application}/upload-recommendation', [AccreditationPractitionerController::class, 'uploadRecommendation'])->name('upload_recommendation');
                Route::post('/applications/{application}/evaluate-payment', [AccreditationPractitionerController::class, 'evaluatePayment'])->name('evaluate_payment');
                Route::get('/applications/{application}/certificate', [AccreditationPractitionerController::class, 'certificate'])->name('certificate');
                Route::post('/applications/{application}/certificate-files', [AccreditationPractitionerController::class, 'uploadCertificateFiles'])->name('certificate_files.upload');
                Route::get('/applications/{application}/certificate-files/{file}', [AccreditationPractitionerController::class, 'certificateFile'])->whereIn('file', ['certificate', 'id-card'])->name('certificate_files.view');
                Route::post('/applications/{application}/release', [AccreditationPractitionerController::class, 'releaseCertificate'])->name('release');
                Route::post('/applications/{application}/archive', [AccreditationPractitionerController::class, 'archiveApplication'])->name('archive');
                Route::post('/applications/{application}/accreditation/archive', [AccreditationPractitionerController::class, 'archiveAccreditation'])->name('accreditation.archive');
                Route::post('/applications/{application}/accreditation/unarchive', [AccreditationPractitionerController::class, 'unarchiveAccreditation'])->name('accreditation.unarchive');
                Route::post('/applications/{application}/reschedule-interview', [AccreditationPractitionerController::class, 'rescheduleInterview'])->name('reschedule_interview');
            });

            // Lists across OSH Practitioner and OSH Consultant.
            Route::prefix('division')->name('division.')->middleware('admin.division:Accreditation')->group(function () {
                Route::get('/interviews/slots', [AccreditationInterviewSlotController::class, 'index'])->name('interviews.slots');
                Route::post('/interviews/slots', [AccreditationInterviewSlotController::class, 'store'])->name('interviews.slots.store');
                Route::delete('/interviews/slots/{slot}', [AccreditationInterviewSlotController::class, 'destroy'])->name('interviews.slots.destroy');
                Route::get('/interviews/scheduled', [AccreditationDivisionController::class, 'scheduledInterviews'])->name('interviews.scheduled');
                Route::get('/accreditations/active', [AccreditationDivisionController::class, 'activeAccreditations'])->name('accreditations.active');
                Route::get('/accreditations/inactive', [AccreditationDivisionController::class, 'inactiveAccreditations'])->name('accreditations.inactive');
                Route::get('/applications/archived', [AccreditationDivisionController::class, 'archived'])->name('applications.archived');
            });

            // Email Logs — sent or failed; the same page for every role in the division.
            Route::middleware('admin.division:Accreditation')->group(function () {
                Route::get('/email-logs', [AccreditationEmailLogController::class, 'index'])->name('email_logs.index');
                Route::get('/email-logs/data', [AccreditationEmailLogController::class, 'data'])->name('email_logs.data')->middleware('throttle:120,1');
            });
        });
    });
});

// Track Registration
// Throttled like its POST siblings: this is an unauthenticated lookup that
// returns an applicant's full dossier, and every distinct query string became a
// cache entry keyed on raw user input (see TrackingController::index).
Route::get('/track-application', [TrackingController::class, 'index'])->name('track')->middleware('throttle:20,1');
Route::post('/track-application/resubmit-all', [TrackingController::class, 'resubmitAll'])->name('track.resubmit.all')->middleware('throttle:5,1');
Route::post('/track-application/submit-payment', [TrackingController::class, 'submitPaymentPublic'])->name('track.submit_payment')->middleware('throttle:5,1');
Route::post('/track-application/interview', [TrackingController::class, 'bookInterview'])->name('track.interview.book')->middleware('throttle:10,1');

// Graduate Lookup — public, but each visitor verifies an e-mail first and every
// search is logged for HCD (see GraduateLookupController).
Route::get('/graduates', [GraduateLookupController::class, 'create'])->name('graduates.request');
Route::post('/graduates', [GraduateLookupController::class, 'store'])->name('graduates.request.store')->middleware('throttle:5,1');
Route::get('/graduates/access/{visitor}', [GraduateLookupController::class, 'access'])->name('graduates.access')->middleware('throttle:20,1');
Route::get('/graduates/search', [GraduateLookupController::class, 'search'])->name('graduates.search')->middleware('throttle:30,1');

// Document and Instructor file viewers.
//
// These sit outside the main groups because prevent-back-history sends
// no-store headers that break PDF streaming in some browsers. They still need
// authorization: the admin viewers serve ANY applicant's file by id and have no
// ownership check of their own (by design — evaluators read everybody's
// dossier), so the 'admin' allow-list is what keeps them off limits to
// applicants. The applicant viewers below check ownership in the controller.
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/hcd/documents/{document}/view', [HCDApplicationController::class, 'serveDocument'])->name('admin.hcd.documents.view');
    Route::get('/admin/hcd/instructors/credentials/{credential}/view', [HCDApplicationController::class, 'serveInstructorCredential'])->name('admin.hcd.instructors.credentials.view');
    Route::get('/admin/hcd/instructors/service-agreement/{instructor}/view', [HCDApplicationController::class, 'serveInstructorServiceAgreement'])->name('admin.hcd.instructors.service_agreement.view');
    Route::get('/admin/hcd/instructors/cv/{instructor}/view', [HCDApplicationController::class, 'serveInstructorCv'])->name('admin.hcd.instructors.cv.view');
    Route::get('/admin/hcd/payments/{payment}/view/{fileType}', [HCDApplicationController::class, 'servePaymentFile'])->name('admin.hcd.payments.view');
    Route::get('/admin/hcd/reports/ntc/documents/{document}/view', [AdminNtcController::class, 'serveDocument'])->name('admin.hcd.reports.ntc.document.view');
    Route::get('/admin/hcd/reports/ntc/documents/{document}/previous', [AdminNtcController::class, 'servePreviousDocument'])->name('admin.hcd.reports.ntc.document.previous');
    Route::get('/admin/hcd/reports/post-training/documents/{document}/view', [AdminPostTrainingReportController::class, 'serveDocument'])->name('admin.hcd.reports.post_training.document.view');
    Route::get('/admin/hcd/reports/post-training/participants/{participant}/photo', [AdminPostTrainingReportController::class, 'serveParticipantPhoto'])->name('admin.hcd.reports.post_training.participant.photo');

    // Accreditation Division file viewers (Verifier Portal)
    Route::get('/admin/accreditation/documents/{document}/view', [AccreditationApplicationController::class, 'serveDocument'])->name('admin.accreditation.documents.view');
    Route::get('/admin/accreditation/payments/{payment}/view/{fileType}', [AccreditationApplicationController::class, 'servePaymentFile'])->name('admin.accreditation.payments.view');
    Route::get('/admin/accreditation/instructors/credentials/{credential}/view', [AccreditationApplicationController::class, 'serveInstructorCredential'])->name('admin.accreditation.instructors.credentials.view');
    Route::get('/admin/accreditation/instructors/service-agreement/{instructor}/view', [AccreditationApplicationController::class, 'serveInstructorServiceAgreement'])->name('admin.accreditation.instructors.service_agreement.view');
    Route::get('/admin/accreditation/instructors/cv/{instructor}/view', [AccreditationApplicationController::class, 'serveInstructorCv'])->name('admin.accreditation.instructors.cv.view');
});

// Applicant-side file viewers. Each of these verifies in the controller that the
// record belongs to the signed-in user, so they take 'auth' only.
Route::middleware(['auth'])->group(function () {
    Route::get('/applicant/instructors/credentials/{credential}/view', [ApplicantInstructorController::class, 'serveCredential'])->name('applicant.instructors.credentials.view');
    Route::get('/applicant/instructors/{instructor}/service-agreement/view', [ApplicantInstructorController::class, 'serveServiceAgreement'])->name('applicant.instructors.service_agreement.view');
    Route::get('/applicant/instructors/{instructor}/cv/view', [ApplicantInstructorController::class, 'serveCv'])->name('applicant.instructors.cv.view');
    Route::get('/applicant/documents/{document}/view', [RenewalController::class, 'serveDocument'])->name('applicant.documents.view');
    Route::get('/applicant/user-documents/{userDocument}/view', [RenewalController::class, 'serveUserDocument'])->name('applicant.user_documents.view');
    Route::get('/applicant/post-training/documents/{document}/view', [PostTrainingReportController::class, 'serveDocument'])->name('applicant.post_training.document.view');
    Route::get('/applicant/post-training/participants/{participant}/photo', [PostTrainingReportController::class, 'serveParticipantPhoto'])->name('applicant.post_training.participant.photo');
});

// Password Reset Routes
Route::get('/forgot-password', [PasswordResetController::class, 'showLinkRequestForm'])->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLinkEmail'])->name('password.email')->middleware('throttle:3,1');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update')->middleware('throttle:5,1');

// Admin Invitation Routes
Route::get('/admin/setup-password/{token}', [AdminInvitationController::class, 'setupPassword'])->name('admin.setup_password')->middleware('throttle:20,1');
Route::post('/admin/setup-password/{token}', [AdminInvitationController::class, 'storePassword'])->name('admin.setup_password.store')->middleware('throttle:5,1');
