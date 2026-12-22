<?php

namespace App\Http\Controllers;

use App\Mail\VerifyRegistrationEmail;
use App\Mail\ApplicationSubmittedEmail;
use App\Mail\AdminApplicationSubmittedEmail;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\AuthorizedRepresentative;
use App\Models\DocumentField;
use App\Models\Instructor;
use App\Models\InstructorPerson;
use App\Models\InstructorCredential;
use App\Models\OrganizationProfile;
use App\Models\PendingRegistration;
use App\Models\User;
use App\Models\UserDocument;
use App\Rules\Turnstile;
use App\Services\CacheService;
use App\Services\PractitionerApplicationService;
use App\Services\PractitionerArchiveService;
use App\Support\AdminAccess;
use App\Support\ApplicantStoragePath;
use App\Support\Honeypot;
use App\Support\PhLocations;
use App\Support\PractitionerForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    // Credential types with their required fields.
    // Public so the FATPRO portal's "Add Instructor" form validates against the
    // same list registration does instead of keeping a second copy of it.
    public const CREDENTIAL_TYPES = ['EMS', 'TM1', 'NTTC'];

    public function __construct(
        private readonly PractitionerApplicationService $practitioners,
        private readonly PractitionerArchiveService $archives,
    ) {
    }

    // ─────────────────────────────────────────────────────────────
    //  POST /register/practitioner/preview — "Review Details"
    // ─────────────────────────────────────────────────────────────
    /**
     * Render the AF-PCN-A1 form from what the applicant has typed so far.
     *
     * Nothing is stored. The form is rendered by the same partials as the PDF
     * attached on submission, so the preview is exactly what the Accreditation
     * admins will receive. The ID photo is not uploaded here; the browser
     * drops the chosen file into the photo box itself.
     */
    public function previewPractitioner(Request $request)
    {
        $request->validate([
            'email'                 => ['nullable', 'string', 'max:255'],
            'practitioner'          => ['nullable', 'array'],
            'accreditation_type_id' => ['nullable', 'integer'],
        ]);

        $core = collect(['first_name', 'middle_name', 'last_name', 'suffix', 'sex', 'birthday', 'region', 'city', 'address'])
            ->mapWithKeys(fn ($field) => [$field => is_string($request->input($field)) ? $request->input($field) : null])
            ->all();

        $form = PractitionerForm::fromInput(
            $core,
            (array) $request->input('practitioner', []),
            $request->input('email'),
            $request->integer('accreditation_type_id') ?: null,
        );

        return response()->json([
            'html' => view('practitioner.form.viewer', ['form' => $form])->render(),
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    //  POST /register  — Save pending data, send verification email
    // ─────────────────────────────────────────────────────────────
    public function store(Request $request)
    {
        // ── Bots: the hidden trap, answered as if the link was sent ──
        if (Honeypot::caught($request, 'Registration')) {
            return response()->json([
                'status'  => 'pending',
                'message' => 'A verification link has been sent to your email. Please check your inbox to complete your registration.',
                'email'   => (string) $request->input('email'),
            ]);
        }

        // ── Bots: Cloudflare's check, before anything heavier runs ──
        $request->validate([Turnstile::FIELD => Turnstile::rules()]);

        // ── Guard: PHP silently drops files beyond max_file_uploads ──
        if (isset($_SERVER['CONTENT_TYPE']) && str_contains($_SERVER['CONTENT_TYPE'], 'multipart/form-data')) {
            $maxUploads = (int) ini_get('max_file_uploads');
            $uploadedCount = $this->countUploadedFiles($_FILES);
            if ($maxUploads > 0 && $uploadedCount >= $maxUploads) {
                return response()->json([
                    'status'  => 'error',
                    'message' => "Your registration contains {$uploadedCount} files, which reaches or exceeds your server's max_file_uploads limit ({$maxUploads}). Please increase max_file_uploads in your server's php.ini or .user.ini file.",
                ], 422);
            }
        }

        // ── Build document field validation rules ──────────────────
        // Only the checklist for the submitted type. Since document_types are
        // scoped per accreditation type, an unscoped list would validate a
        // FATPro submission against the practitioner uploads as well.
        // Falls back to the full list if the type is missing or unknown —
        // validation below rejects that request anyway.
        $submittedType  = (int) $request->input('accreditation_type_id');
        $documentFields = $submittedType > 0
            ? DocumentField::forAccreditationType($submittedType)
            : DocumentField::allCached();

        $documentRules = [];
        foreach ($documentFields as $code => $field) {
            $key = "documents.{$code}";
            if ($field->input_type === 'file') {
                $documentRules[$key] = ['nullable', 'file', 'mimes:pdf', 'max:15360'];
            } elseif ($field->input_type === 'date') {
                $documentRules[$key] = ['nullable', 'date'];
            } elseif ($field->input_type === 'text') {
                $documentRules[$key] = ['nullable', 'string', 'max:500'];
            }
        }

        // Business registration authority drives the Articles of Incorporation
        // requirement: only SEC-registered entities have one to submit, and the
        // form hides that upload entirely for DTI and CDA.
        //
        // Guarded on the checklist actually in play — this pair belongs to the
        // FATPro group, and requiring it of an individual applicant who never
        // saw the field would reject a valid submission.
        if ($documentFields->has('LEGAL_02')) {
            $documentRules['documents.LEGAL_02_TYPE'] = ['required', 'in:DTI,SEC,CDA'];
            $documentRules['documents.LEGAL_03']      = ['required_if:documents.LEGAL_02_TYPE,SEC', 'nullable', 'file', 'mimes:pdf', 'max:15360'];
        }

        // ── Build instructor validation rules ──────────────────────
        $instructorRules = [];
        $instructors = $request->input('instructors', []);

        if (is_array($instructors) && count($instructors) > 0) {
            foreach ($instructors as $i => $inst) {
                $instructorRules["instructors.{$i}.first_name"]  = ['required', 'string', 'max:255'];
                $instructorRules["instructors.{$i}.middle_name"] = ['nullable', 'string', 'max:255'];
                $instructorRules["instructors.{$i}.last_name"]   = ['required', 'string', 'max:255'];
                $instructorRules["instructors.{$i}.sex"]         = ['required', 'in:Male,Female'];

                // Service agreement and CV PDFs (nullable)
                $instructorRules["instructors.{$i}.service_agreement"] = ['nullable', 'file', 'mimes:pdf', 'max:15360'];
                $instructorRules["instructors.{$i}.cv"]                = ['nullable', 'file', 'mimes:pdf', 'max:15360'];

                foreach (self::CREDENTIAL_TYPES as $type) {
                    $base = "instructors.{$i}.credentials.{$type}";
                    $instructorRules["{$base}.number"]         = ['nullable', 'string', 'max:255'];
                    $instructorRules["{$base}.issued_date"]    = ['nullable', 'date'];
                    $instructorRules["{$base}.validity_date"]  = ['nullable', 'date'];
                    $instructorRules["{$base}.pdf"]            = ['nullable', 'file', 'mimes:pdf', 'max:15360'];
                }
            }
        }

        // ── Waiting period after an archived practitioner application ──
        // Checked before validation: the archived applicant's account still
        // holds the email until the record is deleted, and "already taken"
        // would not tell them when they may apply again.
        $blocking = $this->archives->blockingApplication(
            $request->input('email'),
            $request->input('first_name'),
            $request->input('last_name'),
            $request->input('birthday'),
        );
        if ($blocking) {
            $why = $blocking->archive_reason === PractitionerArchiveService::INTERVIEW_FAILED
                ? 'did not pass the panel interview'
                : 'was archived because its rejected documents were not re-uploaded in time';

            throw ValidationException::withMessages([
                'email' => "Your previous application ({$blocking->tracking_number}) {$why}. You may apply again on or after "
                    . $blocking->reapply_after->format('F j, Y') . '.',
            ]);
        }

        // ── Practitioner CV, declarations and required uploads ─────
        // OSH Consultant applies with the same form; only its uploads differ.
        $isPractitioner    = PractitionerApplicationService::handles($submittedType);
        $practitionerRules = $isPractitioner ? $this->practitioners->rules($request) : [];

        // ── Full validation ────────────────────────────────────────
        $request->validate(array_merge([
            // in: not just exists: — the form disables the other options, but
            // that is a client-side hint. Only the types this controller can
            // actually process may open an application.
            'accreditation_type_id' => [
                'required', 'integer', 'exists:accreditation_types,id',
                Rule::in(config('accreditation.open_for_registration', [])),
            ],
            'profile_type'          => ['required', 'in:Individual,Organization'],
            // No unique:pending_registrations rule here on purpose. An unverified
            // pending row must not lock an applicant out of their own address —
            // they may never have received the link. Re-registering simply replaces
            // the previous attempt: the cleanup further down deletes any existing
            // pending row (and its temp files) for this email before the insert,
            // which is also what satisfies the unique index on the column.
            'email'                 => ['required', 'email', 'unique:users,email'],
            'password'              => ['required', 'confirmed', Password::min(8)->letters()->numbers()],

            // Organization fields
            'org_name'     => ['required_if:profile_type,Organization', 'nullable', 'string', 'max:255'],
            'org_address'  => ['required_if:profile_type,Organization', 'nullable', 'string', 'max:500'],
            'head_name'    => ['required_if:profile_type,Organization', 'nullable', 'string', 'max:255'],
            'head_sex'     => ['required_if:profile_type,Organization', 'nullable', 'in:Male,Female'],
            'designation'  => ['required_if:profile_type,Organization', 'nullable', 'string', 'max:255'],
            'telephone'    => ['nullable', 'regex:/^\d{10}$/'],
            'fax'          => ['nullable', 'regex:/^\d{10}$/'],
            'org_email'    => ['required_if:profile_type,Organization', 'nullable', 'email', 'max:255'],

            // Representative fields
            'rep_full_name'      => ['required_if:profile_type,Organization', 'nullable', 'string', 'max:255'],
            'rep_sex'            => ['required_if:profile_type,Organization', 'nullable', 'in:Male,Female'],
            'rep_position'       => ['required_if:profile_type,Organization', 'nullable', 'string', 'max:255'],
            'rep_contact_number' => ['required_if:profile_type,Organization', 'nullable', 'string', 'max:13', 'regex:/^(09|\+639)\d{9}$/'],
            'rep_email'          => ['required_if:profile_type,Organization', 'nullable', 'email', 'max:255'],

            // Individual fields
            'first_name'         => ['required_if:profile_type,Individual', 'nullable', 'string', 'max:255'],
            'middle_name'        => ['nullable', 'string', 'max:255'],
            'last_name'          => ['required_if:profile_type,Individual', 'nullable', 'string', 'max:255'],
            'suffix'             => ['nullable', 'string', 'max:20'],
            'sex'                => ['required_if:profile_type,Individual', 'nullable', 'string', 'max:255'],
            'birthday'           => ['required_if:profile_type,Individual', 'nullable', 'date'],
            // Region and city come from the PSGC dropdowns (public/data/ph-locations.json).
            'region'             => ['required_if:profile_type,Individual', 'nullable', 'string', Rule::in(PhLocations::regionCodes())],
            'city'               => ['required_if:profile_type,Individual', 'nullable', 'string', 'max:255', PhLocations::cityRule($request->input('region'))],
            'address'            => ['required_if:profile_type,Individual', 'nullable', 'string', 'max:500'],

            'documents'   => ['nullable', 'array'],
            'instructors' => ['nullable', 'array'],
        ], $documentRules, $instructorRules, $practitionerRules), [
            'telephone.regex'          => 'The telephone number must be a valid 10-digit number (e.g. 0281234567).',
            'fax.regex'                => 'The facsimile number must be a valid 10-digit number (e.g. 0281234567).',
            'rep_contact_number.regex' => 'The representative contact number must be a valid PH mobile number (e.g. 09171234567 or +639171234567).',
            'region.in'                => 'Choose a region from the list.',
        ] + ($isPractitioner ? $this->practitioners->messages() : []), $isPractitioner ? $this->practitioners->attributes() : []);

        // ── Generate token ─────────────────────────────────────────
        $token = Str::random(64);

        // ── Store regular document fields ──────────────────────────
        // Only the submitted type's checklist (validated above): an upload
        // under another type's code — a Practitioner's PRAC_ on a Consultant
        // application — is not this application's document.
        $documentsData = [];

        foreach ($documentFields as $code => $field) {
            if ($field->input_type === 'file') {
                if ($request->hasFile("documents.{$code}")) {
                    $file     = $request->file("documents.{$code}");
                    $tempPath = $file->storeAs("pending/{$token}", "{$code}.pdf", 'local');
                    $documentsData[$code] = ['input_type' => 'file', 'value' => $tempPath];
                }
            } else {
                $val = $request->input("documents.{$code}");
                if (! is_null($val) && $val !== '') {
                    $documentsData[$code] = ['input_type' => $field->input_type, 'value' => $val];
                }
            }
        }

        // ── Store instructor data ──────────────────────────────────
        $instructorsData = [];

        foreach ($instructors as $i => $inst) {
            $entry = [
                'first_name'  => $inst['first_name']  ?? '',
                'middle_name' => $inst['middle_name'] ?? null,
                'last_name'   => $inst['last_name']   ?? '',
                'sex'         => $inst['sex']         ?? null,
                'service_agreement_path' => null,
                'cv_path'     => null,
                'credentials' => [],
            ];

            // Service agreement PDF
            if ($request->hasFile("instructors.{$i}.service_agreement")) {
                $file = $request->file("instructors.{$i}.service_agreement");
                $entry['service_agreement_path'] = $file->storeAs(
                    "pending/{$token}/instructors/{$i}",
                    'service_agreement.pdf',
                    'local'
                );
            }

            // CV / resume PDF
            if ($request->hasFile("instructors.{$i}.cv")) {
                $file = $request->file("instructors.{$i}.cv");
                $entry['cv_path'] = $file->storeAs(
                    "pending/{$token}/instructors/{$i}",
                    'cv.pdf',
                    'local'
                );
            }

            // Credentials
            foreach (self::CREDENTIAL_TYPES as $type) {
                $cred = $inst['credentials'][$type] ?? [];
                $credEntry = [
                    'number'         => $cred['number']         ?? null,
                    'issued_date'    => $cred['issued_date']    ?? null,
                    'validity_date'  => $cred['validity_date']  ?? null,
                    'pdf_path'       => null,
                ];

                // Credential PDF
                if ($request->hasFile("instructors.{$i}.credentials.{$type}.pdf")) {
                    $file = $request->file("instructors.{$i}.credentials.{$type}.pdf");
                    $credEntry['pdf_path'] = $file->storeAs(
                        "pending/{$token}/instructors/{$i}",
                        "{$type}.pdf",
                        'local'
                    );
                }

                // Only store if at least one field is populated
                $hasData = ($credEntry['number'] || $credEntry['issued_date']
                    || $credEntry['validity_date'] || $credEntry['pdf_path']);

                if ($hasData) {
                    $entry['credentials'][$type] = $credEntry;
                }
            }

            $instructorsData[] = $entry;
        }

        // ── Store practitioner data (CV sections + ID photo) ───────
        $practitionerData = $isPractitioner ? $this->practitioners->stage($request, $token) : null;

        // ── Gather form data ───────────────────────────────────────
        $formData = $request->only([
            'org_name', 'org_address', 'head_name', 'head_sex', 'designation',
            'telephone', 'fax', 'org_email',
            'rep_full_name', 'rep_sex', 'rep_position', 'rep_contact_number', 'rep_email',
            'first_name', 'middle_name', 'last_name', 'suffix',
            'sex', 'birthday', 'region', 'city', 'address',
        ]);

        // ── Create pending registration ────────────────────────────
        // Clean up any old pending registrations and directories for this email
        $oldPending = PendingRegistration::where('email', $request->email)->get();
        foreach ($oldPending as $old) {
            Storage::disk('local')->deleteDirectory("pending/{$old->token}");
            $old->delete();
        }

        $pending = PendingRegistration::create([
            'token'                 => $token,
            'email'                 => $request->email,
            'password'              => Hash::make($request->password),
            'profile_type'          => $request->profile_type,
            'accreditation_type_id' => $request->accreditation_type_id,
            'form_data'             => $formData,
            'documents_data'        => $documentsData,
            'instructors_data'      => $instructorsData,
            'practitioner_data'     => $practitionerData,
            'expires_at'            => now()->addHours(1),
        ]);

        // ── Send verification email ────────────────────────────────
        $verificationUrl = route('register.verify', ['token' => $token]);

        try {
            Mail::to($request->email)->send(new VerifyRegistrationEmail($verificationUrl, $request->email));
        } catch (\Exception $e) {
            $pending->delete();
            Storage::disk('local')->deleteDirectory("pending/{$token}");
            Log::error('SMTP Error during registration logic: ' . $e->getMessage());

            return response()->json([
                'status'  => 'error',
                'message' => 'Unable to send verification email due to a mail server error. Please try again later.'
            ], 500);
        }

        return response()->json([
            'status'  => 'pending',
            'message' => 'A verification link has been sent to ' . $request->email . '. Please check your inbox to complete your registration.',
            'email'   => $request->email,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    //  GET /verify-email/{token}  — Finalize registration
    // ─────────────────────────────────────────────────────────────
    public function verify(string $token)
    {
        $pending = PendingRegistration::where('token', $token)->first();

        // ── Invalid or expired token ───────────────────────────────
        if (! $pending) {
            return view('landing.verify-result', [
                'status'  => 'error',
                'message' => 'This verification link is invalid or has already been used.',
            ]);
        }

        // ── Check if already verified (Idempotency check for email scanners) ──
        $existingUser = User::where('email', $pending->email)->first();
        if ($existingUser) {
            // Already processed by an email scanner's prefetch or a previous click.
            $app = \App\Models\Application::where('user_id', $existingUser->id)->first();
            
            // Clean up the pending record and directory
            Storage::disk('local')->deleteDirectory("pending/{$pending->token}");
            $pending->delete();
            
            return view('landing.verify-result', [
                'status'         => 'success',
                'trackingNumber' => $app ? $app->tracking_number : null,
            ]);
        }

        if ($pending->isExpired()) {
            Storage::disk('local')->deleteDirectory("pending/{$pending->token}");
            $pending->delete();
            return view('landing.verify-result', [
                'status'  => 'error',
                'message' => 'This verification link has expired. Please register again.',
            ]);
        }

        try {
            $trackingNumber = null;
            $applicantEmail = $pending->email;
            $application = null;

            DB::transaction(function () use ($pending, &$trackingNumber, &$application) {
                $form = $pending->form_data;

                // 1. Create User
                $user = User::create([
                    'email'             => $pending->email,
                    'password'          => $pending->password,
                    'profile_type'      => $pending->profile_type,
                    'role_id'           => 1,
                    'email_verified_at' => now(),
                ]);

                // 2. Create Profile based on type
                $orgProfileId = null;
                if ($pending->profile_type === 'Organization') {
                    $orgProfile = OrganizationProfile::create([
                        'user_id'     => $user->id,
                        'name'        => $form['org_name']     ?? '',
                        'address'     => $form['org_address']  ?? '',
                        'head_name'   => $form['head_name']    ?? '',
                        'head_sex'    => $form['head_sex']     ?? null,
                        'designation' => $form['designation']  ?? '',
                        'telephone'   => $form['telephone']    ?? null,
                        'fax'         => $form['fax']          ?? null,
                        'email'       => $form['org_email']    ?? '',
                    ]);
                    $orgProfileId = $orgProfile->id;

                    // 3. Authorized Representative
                    AuthorizedRepresentative::create([
                        'organization_profile_id' => $orgProfileId,
                        'full_name'               => $form['rep_full_name']      ?? '',
                        'rep_sex'                 => $form['rep_sex']            ?? null,
                        'position'                => $form['rep_position']       ?? '',
                        'contact_number'          => $form['rep_contact_number'] ?? '',
                        'email'                   => $form['rep_email']          ?? '',
                    ]);
                } else {
                    $individualProfile = \App\Models\IndividualProfile::create([
                        'user_id'     => $user->id,
                        'first_name'  => $form['first_name']  ?? '',
                        'middle_name' => $form['middle_name'] ?? null,
                        'last_name'   => $form['last_name']   ?? '',
                        'suffix'      => $form['suffix']      ?? null,
                        'sex'         => $form['sex']         ?? null,
                        'birthday'    => $form['birthday']    ?? null,
                        'region'      => $form['region']      ?? null,
                        'city'        => $form['city']        ?? null,
                        'address'     => $form['address']     ?? null,
                    ]);
                }

                // 4. Generate tracking number (e.g. ARMS2026-AA0123)
                $year = now()->format('Y');
                do {
                    $letters = chr(random_int(65, 90)) . chr(random_int(65, 90));
                    $digits = str_pad(random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                    $trackingNumber = "ARMS{$year}-{$letters}{$digits}";
                } while (Application::where('tracking_number', $trackingNumber)->exists());

                $timestamp = time();
                
                // Get Accreditation Name for Folder Structure
                $accreditationType = \App\Models\AccreditationType::find($pending->accreditation_type_id);
                $accreditationName = $accreditationType ? $accreditationType->name : null;

                $baseDocPath = ApplicantStoragePath::documents($accreditationName, $user->id);
                $baseCredPath = ApplicantStoragePath::credentials($accreditationName, $user->id);

                // 5. Create Application
                $application = Application::create([
                    'user_id'               => $user->id,
                    'accreditation_type_id' => $pending->accreditation_type_id,
                    'application_type'      => 'new',
                    'tracking_number'       => $trackingNumber,
                    'submitted_at'          => now(),
                ]);

                // 6. Persist document fields → user_documents → application_documents
                $fieldMap = DocumentField::all()->keyBy('code');
                $docsData = $pending->documents_data ?? [];

                foreach ($docsData as $code => $entry) {
                    $field = $fieldMap->get($code);
                    if (! $field) continue;

                    $filePath  = null;
                    $textValue = null;

                    if ($entry['input_type'] === 'file') {
                        $filePath = "{$baseDocPath}/{$code}_{$timestamp}.pdf";
                        Storage::disk('local')->move($entry['value'], $filePath);
                    } else {
                        $textValue = $entry['value'];
                    }

                    $userDoc = UserDocument::updateOrCreate(
                        ['user_id' => $user->id, 'document_field_id' => $field->id],
                        ['file_path' => $filePath, 'value' => $textValue]
                    );

                    ApplicationDocument::create([
                        'application_id'    => $application->id,
                        'document_field_id' => $field->id,
                        'user_document_id'  => $userDoc->id,
                        'status'            => 'pending',
                    ]);
                }

                // 7. Persist instructors + credentials
                $instructorsData = $pending->instructors_data ?? [];

                foreach ($instructorsData as $i => $instData) {
                    $instFirst = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $instData['first_name'] ?? ''));
                    $instLast = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $instData['last_name'] ?? ''));

                    // Move service agreement PDF
                    $saPermanent = null;
                    if ($instData['service_agreement_path'] ?? null) {
                        $saPermanent = "{$baseCredPath}/sa_{$instFirst}_{$instLast}_{$timestamp}.pdf";
                        Storage::disk('local')->move($instData['service_agreement_path'], $saPermanent);
                    }

                    // Move CV / resume PDF
                    $cvPermanent = null;
                    if ($instData['cv_path'] ?? null) {
                        $cvPermanent = "{$baseCredPath}/cv_{$instFirst}_{$instLast}_{$timestamp}.pdf";
                        Storage::disk('local')->move($instData['cv_path'], $cvPermanent);
                    }

                    // First submission, so every instructor is a new person.
                    $person = InstructorPerson::create([
                        'user_id'     => $user->id,
                        'first_name'  => $instData['first_name']  ?? '',
                        'middle_name' => $instData['middle_name'] ?? null,
                        'last_name'   => $instData['last_name']   ?? '',
                        'ins_sex'     => $instData['sex']         ?? null,
                    ]);

                    $instructor = Instructor::create([
                        'user_id'                => $user->id,
                        'application_id'         => $application->id,
                        'instructor_person_id'   => $person->id,
                        'first_name'             => $instData['first_name']  ?? '',
                        'middle_name'            => $instData['middle_name'] ?? null,
                        'last_name'              => $instData['last_name']   ?? '',
                        'ins_sex'                => $instData['sex']         ?? null,
                        'service_agreement_path' => $saPermanent,
                        'cv_path'                => $cvPermanent,
                    ]);

                    foreach ($instData['credentials'] ?? [] as $type => $credData) {
                        $credPermanent = null;
                        if ($credData['pdf_path'] ?? null) {
                            $typeClean = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $type));
                            $credPermanent = "{$baseCredPath}/{$typeClean}_{$instFirst}_{$instLast}_{$timestamp}.pdf";
                            Storage::disk('local')->move($credData['pdf_path'], $credPermanent);
                        }

                        InstructorCredential::create([
                            'instructor_id'  => $instructor->id,
                            'type'           => $type,
                            'number'         => $credData['number']         ?? null,
                            'issued_date'    => $credData['issued_date']    ?? null,
                            'validity_date'  => $credData['validity_date']  ?? null,
                            'pdf_path'       => $credPermanent,
                        ]);
                    }
                }

                // 7b. Persist the practitioner profile, CV sections and ID photo.
                if (! empty($pending->practitioner_data) && isset($individualProfile)) {
                    $this->practitioners->persist($pending->practitioner_data, $user, $application, $individualProfile, $baseDocPath);
                }

                // 8. Clean up temp folder AND the pending record itself.
                // The row has done its job once the User/Application exist; leaving it
                // behind kept a bcrypt password hash and the applicant's full form data
                // in the table indefinitely, and (with the unique index on email) would
                // block that address from ever registering again. Deleting inside the
                // transaction keeps it atomic: if anything below fails and rolls back,
                // the pending row survives and the link can be retried.
                Storage::disk('local')->deleteDirectory("pending/{$pending->token}");
                $pending->delete();

                // 9. Create initial status log
                $submittedStatus = ApplicationStatus::findByName('Submitted');
                if ($submittedStatus) {
                    ApplicationStatusLog::create([
                        'application_id' => $application->id,
                        'status_id'      => $submittedStatus->id,
                        'updated_by'     => null,
                        'remarks'        => 'Application submitted by applicant after email verification.',
                    ]);
                }
            });

            // 11. Bust application listing caches so admin sees the new submission immediately
            CacheService::bustApplicationCaches();

            // Practitioner: generate and attach the AF-PCN-A1 form. It may not
            // undo a submission that already succeeded — the admin page
            // regenerates a missing form on demand. (PCT starts with the
            // evaluation, as FATPro's does.)
            if ($application && $application->isPractitioner()) {
                try {
                    $this->practitioners->generateApplicationForm($application);
                } catch (\Throwable $e) {
                    Log::error('AF-PCN-A1 generation failed for ' . $trackingNumber . ': ' . $e->getMessage(), ['exception' => $e]);
                }
            }

            // 10 & 12. Send confirmation email & notify admin evaluators after HTTP response (instant user feedback)
            dispatch(function () use ($applicantEmail, $trackingNumber, $application) {
                try {
                    Mail::to($applicantEmail)->send(new ApplicationSubmittedEmail($trackingNumber, 'Submitted', $applicantEmail));
                } catch (\Exception $mailEx) {
                    Log::warning('Verification success email failed to send: ' . $mailEx->getMessage());
                }

                try {
                    // Whoever receives the application for its division: HCD's
                    // Team Leads deck FATPro; every Accreditation admin sees a
                    // new Practitioner application.
                    $teamLeads = $application && $application->isHandledByAccreditationDivision()
                        ? AdminAccess::membersOf(AdminAccess::ACCREDITATION)->get()
                        : AdminAccess::teamLeadsOf(AdminAccess::HCD)->get();

                    if ($teamLeads->isNotEmpty() && $application) {
                        $application->load(['user', 'accreditationType']);

                        // Send email to EVERY recipient individually
                        foreach ($teamLeads as $teamLeadAdmin) {
                            if ($teamLeadAdmin->email) {
                                try {
                                    Mail::to($teamLeadAdmin->email)->send(new AdminApplicationSubmittedEmail($application));
                                } catch (\Exception $ex) {
                                    Log::warning("Failed to send admin notification email to {$teamLeadAdmin->email}: " . $ex->getMessage());
                                }
                            }
                        }

                        // Send database/in-app portal notifications to all Team Leads
                        \Illuminate\Support\Facades\Notification::send($teamLeads, new \App\Notifications\NewApplicationSubmittedNotification($application));
                    }
                } catch (\Exception $mailEx) {
                    Log::warning('Admin application submission notification failed: ' . $mailEx->getMessage());
                }
            })->afterResponse();

            return view('landing.verify-result', [
                'status'         => 'success',
                'trackingNumber' => $trackingNumber,
            ]);

        } catch (\Throwable $e) {
            Log::error('Registration verification failed: ' . $e->getMessage(), ['exception' => $e]);

            return view('landing.verify-result', [
                'status'  => 'error',
                'message' => 'Something went wrong while finalizing your registration. Please try again or contact support.',
            ]);
        }
    }

    /**
     * Recursively count actual files present in $_FILES array.
     */
    private function countUploadedFiles(array $files): int
    {
        $count = 0;
        foreach ($files as $fieldKey => $fileData) {
            if (is_array($fileData) && isset($fileData['name'])) {
                if (is_array($fileData['name'])) {
                    $names = \Illuminate\Support\Arr::flatten($fileData['name']);
                    $count += count(array_filter($names, fn($n) => !empty($n)));
                } elseif (!empty($fileData['name'])) {
                    $count++;
                }
            }
        }
        return $count;
    }
}
