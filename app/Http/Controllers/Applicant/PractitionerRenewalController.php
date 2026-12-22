<?php

namespace App\Http\Controllers\Applicant;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TrackingController;
use App\Mail\AdminApplicationSubmittedEmail;
use App\Mail\ApplicationSubmittedEmail;
use App\Models\Accreditation;
use App\Models\Application;
use App\Models\InterviewSlot;
use App\Models\User;
use App\Notifications\NewApplicationSubmittedNotification;
use App\Services\CacheService;
use App\Services\PractitionerApplicationService;
use App\Support\AdminAccess;
use App\Support\PractitionerForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Renewal of an OSH Practitioner / OSH Consultant accreditation, in the
 * practitioner portal: the DOLE-BWC AF-PCR-A2.
 *
 * The form comes filled in with the answers of the application that earned
 * the accreditation; what the AF-PCR-A2 does not ask again (date of birth,
 * education, references…) is shown locked and carried over. Submitting it
 * files a 'renewal' application that goes through the new application's
 * process (Admin\Accreditation\PractitionerController): evaluation, then —
 * only after a change of employer or position — the panel interview, then
 * the recommendation, payment, accreditation and certificate.
 *
 * The renewal is followed here, not on the public tracking page: this page
 * shows it until its certificate is released, and the interview booking,
 * corrections and proof of payment post here, to the tracking page's own
 * handlers (TrackingController::*For()). An accreditation may be renewed
 * any time it is active or expired, one renewal at a time.
 */
class PractitionerRenewalController extends Controller
{
    /** Accreditation statuses that may be renewed (not revoked, archived or voided). */
    public const RENEWABLE = ['active', 'expired'];

    public function __construct(
        private readonly PractitionerApplicationService $practitioners,
        private readonly TrackingController $tracking,
    ) {
    }

    public function index(Request $request): View
    {
        $user    = $request->user();
        $renewal = $this->currentRenewal($user);

        if ($renewal) {
            return $this->statusView($request, $renewal);
        }

        $accreditation = $this->accreditation($request);
        $renewable     = $accreditation && $accreditation->application && in_array($accreditation->status, self::RENEWABLE, true);

        $values = null;
        if ($renewable) {
            ['core' => $core, 'data' => $data] = PractitionerForm::storedValues($accreditation->application);
            $values = ['person' => $core] + $data;
        }

        return view('applicant.practitioner.renewal', [
            'accreditation'     => $accreditation,
            'renewable'         => $renewable,
            'dates'             => $accreditation ? PractitionerForm::accreditationDates($accreditation) : null,
            'pracValues'        => $values,
            'email'             => $user->email,
            'certificateOnFile' => $this->certificatePath($accreditation) !== null,
        ]);
    }

    /**
     * Submit the renewal (XHR, so the uploads show a progress bar, as on
     * registration): validated, filed, the AF-PCR-A2 generated, and — after
     * the response, as for a new application — the applicant emailed the
     * confirmation and every Accreditation admin told of it.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $user          = $request->user();
        $accreditation = $this->accreditation($request);

        if (! $accreditation?->application || ! in_array($accreditation->status, self::RENEWABLE, true)) {
            return $this->refuse($request, 'This accreditation cannot be renewed online. Please contact the Accreditation Division.');
        }

        if ($this->currentRenewal($user)) {
            return $this->refuse($request, 'You already have a renewal application in progress.');
        }

        $request->validate(
            $this->practitioners->renewalRules($request, $this->certificatePath($accreditation) !== null),
            $this->practitioners->messages(),
            $this->practitioners->renewalAttributes()
        );

        try {
            $application = $this->practitioners->submitRenewal($request, $user, $accreditation);
        } catch (\Throwable $e) {
            Log::error('Renewal submission failed for user ' . $user->id . ': ' . $e->getMessage(), ['exception' => $e]);

            return $this->refuse($request, 'Your renewal could not be submitted right now. Please try again.', 500);
        }

        CacheService::bustApplicationCaches();

        $this->notifySubmitted($application);

        $message = 'Your renewal application has been submitted. Tracking number: ' . $application->tracking_number . '.';
        session()->flash('success', $message);

        return $request->expectsJson()
            ? response()->json(['status' => 'ok', 'message' => $message, 'redirect' => route('applicant.practitioner.renewal')])
            : redirect()->route('applicant.practitioner.renewal');
    }

    /** Book an interview slot for the renewal — the tracking page's booking. */
    public function bookInterview(Request $request): RedirectResponse
    {
        return $this->withRenewal($request, fn (Application $renewal) => $this->tracking->bookInterviewFor($request, $renewal));
    }

    /** Re-upload rejected documents / correct the AF-PCR-A2 — the tracking page's resubmission. */
    public function resubmit(Request $request): RedirectResponse
    {
        return $this->withRenewal($request, fn (Application $renewal) => $this->tracking->resubmitFor($request, $renewal));
    }

    /** Upload the proof of payment — the tracking page's. */
    public function payment(Request $request): RedirectResponse
    {
        return $this->withRenewal($request, fn (Application $renewal) => $this->tracking->submitPaymentFor($request, $renewal));
    }

    /**
     * Render the AF-PCR-A2 from what is in the form. Nothing is stored; the
     * photo is dropped into the photo box by the browser, as on registration.
     */
    public function preview(Request $request): JsonResponse
    {
        $accreditation = $this->accreditation($request);
        abort_unless($accreditation && in_array($accreditation->status, self::RENEWABLE, true), 404);

        $request->validate([
            'person'       => ['nullable', 'array'],
            'practitioner' => ['nullable', 'array'],
        ]);

        $core = collect(PractitionerApplicationService::CORE_FIELDS)
            ->mapWithKeys(fn ($field) => [$field => is_string($value = $request->input("person.{$field}")) ? $value : null])
            ->all();

        $form = PractitionerForm::renewalFromInput(
            $core,
            (array) $request->input('practitioner', []),
            $request->user()->email,
            $accreditation,
        );

        return response()->json([
            'html' => view('practitioner.renewal-form.viewer', ['form' => $form])->render(),
        ]);
    }

    /** The applicant's last issued Certificate of Accreditation (checklist item 3), as uploaded by the admins. */
    public function certificate(Request $request): BinaryFileResponse
    {
        $path = $this->certificatePath($this->accreditation($request));
        abort_unless($path, 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Disposition' => 'inline; filename="' . basename($path) . '"',
            'Cache-Control'       => 'no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * The renewal's status page: the tracking page's notices, interview
     * booking, payment and corrections, for the renewal in progress.
     */
    private function statusView(Request $request, Application $renewal): View
    {
        // currentRenewal() already loaded its status and accreditation.
        $renewal->loadMissing([
            'latestStatus.status',
            'documents.documentField',
            'documents.userDocument',
            'interview',
            'payment',
            'accreditation',
            'practitionerProfile',
        ]);

        $formToCorrect = $this->tracking->applicationFormToCorrect($renewal);

        return view('applicant.practitioner.renewal_status', [
            'application'   => $renewal,
            'renewed'       => $renewal->renewedAccreditation(),
            'interviewSlots' => $this->tracking->choosesInterviewSlot($renewal)
                ? InterviewSlot::upcoming()->chronological()->get()->groupBy(fn ($slot) => $slot->slot_date->format('Y-m-d'))
                : collect(),
            'formToCorrect' => $formToCorrect,
            'pracValues'    => $formToCorrect
                ? $this->practitioners->correctionValues($renewal, $request->session()->getOldInput())
                : null,
            'email'         => $request->user()->email,
        ]);
    }

    /**
     * The user's renewal this page follows: the latest one, until its
     * certificate is released — or, archived, until they may renew again.
     */
    private function currentRenewal(User $user): ?Application
    {
        $renewal = Application::where('user_id', $user->id)
            ->where('application_type', 'renewal')
            ->whereIn('accreditation_type_id', AdminAccess::accreditationDivisionTypes())
            ->with(['latestStatus.status', 'accreditation'])
            ->latest('id')
            ->first();

        if (! $renewal) {
            return null;
        }

        if ($renewal->archived_at) {
            return $renewal->reapply_after?->isFuture() ? $renewal : null;
        }

        $released = $renewal->latestStatus?->status?->name === 'Approved' && $renewal->accreditation?->released_at;

        return $released ? null : $renewal;
    }

    /** Run $action on the renewal in progress, or go back to the page. */
    private function withRenewal(Request $request, \Closure $action): RedirectResponse
    {
        $renewal = $this->currentRenewal($request->user());

        if (! $renewal || $renewal->archived_at) {
            return redirect()->route('applicant.practitioner.renewal')->with('error', 'There is no renewal application in progress.');
        }

        return $action($renewal);
    }

    /**
     * The confirmation to the applicant and the notice to every Accreditation
     * admin, sent after the response as a new application's are
     * (RegistrationController::verify()).
     */
    private function notifySubmitted(Application $application): void
    {
        dispatch(function () use ($application) {
            $application->load(['user', 'accreditationType']);

            try {
                Mail::to($application->user->email)->send(new ApplicationSubmittedEmail(
                    $application->tracking_number,
                    'Submitted',
                    $application->user->email,
                    $application->applicantTrackingUrl(),
                ));
            } catch (\Throwable $e) {
                Log::warning('Renewal confirmation email failed for ' . $application->tracking_number . ': ' . $e->getMessage());
            }

            $admins = AdminAccess::membersOf(AdminAccess::ACCREDITATION)->get();
            foreach ($admins as $admin) {
                if (! $admin->email) {
                    continue;
                }

                try {
                    Mail::to($admin->email)->send(new AdminApplicationSubmittedEmail($application));
                } catch (\Throwable $e) {
                    Log::warning("Renewal notification to {$admin->email} failed: " . $e->getMessage());
                }
            }

            try {
                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new NewApplicationSubmittedNotification($application));
                }
            } catch (\Throwable $e) {
                Log::warning('Renewal in-app notification failed: ' . $e->getMessage());
            }
        })->afterResponse();
    }

    private function refuse(Request $request, string $message, int $status = 422): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['status' => 'error', 'message' => $message], $status)
            : redirect()->route('applicant.practitioner.renewal')->with('error', $message);
    }

    /** The user's latest OSH Practitioner / Consultant accreditation. */
    private function accreditation(Request $request): ?Accreditation
    {
        $types = array_map('intval', [config('accreditation.types.practitioner'), config('accreditation.types.consultant')]);

        return Accreditation::where('user_id', $request->user()->id)
            ->whereIn('accreditation_type_id', $types)
            ->with('application')
            ->latest('id')
            ->first();
    }

    private function certificatePath(?Accreditation $accreditation): ?string
    {
        $path = $accreditation?->scanned_certificate;

        return $path && Storage::disk('local')->exists($path) ? $path : null;
    }
}
