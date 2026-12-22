<?php

namespace App\Services;

use App\Models\Accreditation;
use App\Models\AccreditationType;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\DocumentField;
use App\Models\IndividualProfile;
use App\Models\IndividualWorkplaceProfile;
use App\Models\PractitionerAward;
use App\Models\PractitionerEducation;
use App\Models\PractitionerExamination;
use App\Models\PractitionerLecture;
use App\Models\PractitionerMembership;
use App\Models\PractitionerProfessionalLicense;
use App\Models\PractitionerProfile;
use App\Models\PractitionerReference;
use App\Models\PractitionerSkill;
use App\Models\PractitionerTraining;
use App\Models\PractitionerWorkExperience;
use App\Models\User;
use App\Models\UserDocument;
use App\Support\AdminAccess;
use App\Support\ApplicantStoragePath;
use App\Support\PhLocations;
use App\Support\PractitionerForm;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * OSH Practitioner and OSH Consultant submission: validation, staging,
 * persistence and the generated DOLE-BWC AF-PCN-A1 application form. The two
 * types share all of it; only their documentary requirements differ.
 *
 * Registration happens in two requests, like FATPro: POST /register stages
 * everything on the pending registration, and the email verification link
 * turns it into real rows. Field names match
 * 2026_09_13_000001_create_practitioner_tables.php and the landing partials
 * in resources/views/landing/partials/practitioner.
 */
class PractitionerApplicationService
{
    /** individual_profiles columns from Step 3 — Personal Information, shared with every individual type. */
    public const CORE_FIELDS = ['first_name', 'middle_name', 'last_name', 'suffix', 'sex', 'birthday', 'region', 'city', 'address'];

    /** individual_profiles columns collected by the practitioner form. */
    public const PROFILE_FIELDS = [
        'civil_status', 'citizenship', 'religion', 'height_cm', 'weight_kg', 'blood_type',
        'home_provincial_address', 'business_address',
        'tin_no', 'prc_license_no', 'sss_gsis_no',
        'contact_number', 'home_telephone_no', 'company_telephone_no',
        'type_of_industry', 'type_of_industry_other',
    ];

    /** individual_workplace_profiles columns. */
    public const WORKPLACE_FIELDS = [
        'hazard_level', 'employees_male', 'employees_female', 'total_workforce_size',
        'psic_code', 'region_of_employment', 'geo_code', 'zip_code',
    ];

    /** The five yes/no disclosures on page 3. */
    public const DECLARATIONS = [
        'has_pending_admin_case', 'has_pending_criminal_case', 'has_crime_conviction',
        'has_admin_offense_conviction', 'has_forced_separation',
    ];

    /**
     * The "give details" line under each disclosure, and the question(s) it
     * belongs to. Required, and kept, only when one of them is answered Yes;
     * the paper form gives the two pending-case questions one shared line.
     */
    public const DECLARATION_DETAILS = [
        'pending_case_details'      => ['has_pending_admin_case', 'has_pending_criminal_case'],
        'crime_conviction_details'  => ['has_crime_conviction'],
        'admin_offense_details'     => ['has_admin_offense_conviction'],
        'forced_separation_reasons' => ['has_forced_separation'],
    ];

    /**
     * The ten repeatable CV sections.
     *
     * key => [model, every field, fields required on a row, minimum rows].
     * A section with no required fields is optional: rows left completely
     * blank are dropped instead of stored.
     */
    public const SECTIONS = [
        'education'    => [PractitionerEducation::class, ['degree', 'school_name_address', 'date_from', 'date_to', 'awards_honors'], ['degree', 'school_name_address'], 1],
        'licenses'     => [PractitionerProfessionalLicense::class, ['license_type', 'prc_license_no', 'date_issued', 'validity_period'], [], 0],
        'work'         => [PractitionerWorkExperience::class, ['company', 'designation', 'date_from', 'date_to', 'length_of_service', 'appointment_status'], ['company', 'designation'], 1],
        'trainings'    => [PractitionerTraining::class, ['title', 'conducted_by', 'date_from', 'date_to', 'no_of_hours', 'venue'], ['title', 'conducted_by'], 1],
        'lectures'     => [PractitionerLecture::class, ['topic', 'conducted_for', 'date_from', 'date_to', 'no_of_hours', 'venue'], ['topic', 'conducted_for'], 1],
        'skills'       => [PractitionerSkill::class, ['trade_occupation', 'field_of_expertise', 'description', 'years_of_experience'], ['trade_occupation', 'field_of_expertise'], 1],
        // description: the AF-PCR-A2 renewal form's "Brief Description"; the
        // AF-PCN-A1 has no such column, so a new application leaves it empty.
        'awards'       => [PractitionerAward::class, ['title', 'description', 'issued_by', 'date_issued'], [], 0],
        'examinations' => [PractitionerExamination::class, ['title', 'given_by', 'year_taken', 'rating'], [], 0],
        'memberships'  => [PractitionerMembership::class, ['organization', 'designation', 'validity'], [], 0],
        'references'   => [PractitionerReference::class, ['full_name', 'designation', 'company_address', 'contact_number'], ['full_name', 'designation', 'company_address', 'contact_number'], 3],
    ];

    /** Per-field rules shared by every section that uses the name. */
    private const FIELD_RULES = [
        'date_from'           => ['nullable', 'date'],
        'date_to'             => ['nullable', 'date'],
        'date_issued'         => ['nullable', 'date'],
        'no_of_hours'         => ['nullable', 'numeric', 'min:0', 'max:9999'],
        'years_of_experience' => ['nullable', 'integer', 'min:0', 'max:80'],
        'year_taken'          => ['nullable', 'integer', 'min:1950', 'max:2100'],
        'description'         => ['nullable', 'string', 'max:1000'],
        'school_name_address' => ['nullable', 'string', 'max:1000'],
        'company_address'     => ['nullable', 'string', 'max:1000'],
        'awards_honors'       => ['nullable', 'string', 'max:1000'],
        'length_of_service'   => ['nullable', 'string', 'max:100'],
        // A character reference's: a PH mobile number, as the profile's own.
        'contact_number'      => ['nullable', 'string', 'max:13', 'regex:/^(09|\+639)\d{9}$/'],
    ];

    /*
     * OSH Practitioner and OSH Consultant share the AF-PCN-A1 form, its
     * fields and the whole process; only the documentary requirements (and
     * the fee and photo background) differ. Keyed by config
     * accreditation.types key.
     */

    /**
     * Documentary requirements each type must upload. The rest of its
     * checklist is optional: PRAC_03 (previous employer) and CONS_06 (PRC ID,
     * if applicable).
     */
    public const REQUIRED_DOCUMENTS = [
        'practitioner' => ['PRAC_01', 'PRAC_02', 'PRAC_04', 'PRAC_05', 'PRAC_06', 'PRAC_07'],
        'consultant'   => ['CONS_01', 'CONS_02', 'CONS_03', 'CONS_04', 'CONS_05'],
    ];

    /**
     * Documentary requirements of a renewal (AF-PCR-A2), the same for OSH
     * Practitioner and OSH Consultant. Item 1, the most recent 1" x 1"
     * picture, is a form field printed on the form, as on a new application.
     * The code's number is the item's number on the checklist.
     *
     * code => [title, note, when it is required: 'always' | 'employer_changed']
     *
     * Not seeded as document fields yet: renewals cannot be submitted online
     * until their process is built.
     */
    public const RENEWAL_DOCUMENTS = [
        'PCR_02' => ['Summary of Accomplishments on OSH',
            'Original summary of your accomplishments, duly certified by your immediate supervisor and employer on company letterhead.', 'always'],
        'PCR_03' => ['Certificate of Accreditation (last issued)',
            'Photocopy of your last Certificate of Accreditation.', 'always'],
        'PCR_04' => ['Certificates of Attendance / Participation',
            'At least 16 hours a year, or 48 hours in 3 years, of OSH-related trainings/seminars since your last renewal, from DOLE, a DOLE-accredited OSH Training Organization or an authorized government institution. Include the course outline / training program.', 'always'],
        'PCR_05' => ['Proof of Accomplishment or Participation in OSH',
            'Your OSH reports and DOLE reportorial requirements. Merge them into one PDF file, as only one file can be uploaded.', 'always'],
        'PCR_06' => ['Certificate of Employment',
            'Indicating your name, position and date of appointment at your present position, on the official letterhead of the company.', 'employer_changed'],
        'PCR_07' => ['Actual Duties and Responsibilities',
            'At your present position, on the official letterhead of the company, signed by your Immediate Supervisor and the Personnel Manager or an authorized official.', 'employer_changed'],
    ];

    /** Document field the generated AF-PCN-A1 is filed under, so it is evaluated with the uploads. */
    public const APPLICATION_FORM_CODES = [
        'practitioner' => 'PRAC_00',
        'consultant'   => 'CONS_00',
    ];

    /** The same for a renewal's generated AF-PCR-A2. */
    public const RENEWAL_FORM_CODES = [
        'practitioner' => 'PRAC_R00',
        'consultant'   => 'CONS_R00',
    ];

    /**
     * What the AF-PCR-A2 does not ask again — shown locked on the portal's
     * renewal form, never sent, and carried over from the application being
     * renewed: these profile and workplace fields, the date of birth, these
     * sections and every declaration.
     */
    public const RENEWAL_LOCKED_PROFILE   = ['citizenship', 'religion', 'height_cm', 'weight_kg', 'blood_type', 'tin_no', 'prc_license_no', 'sss_gsis_no'];
    public const RENEWAL_LOCKED_WORKPLACE = ['zip_code'];
    public const RENEWAL_LOCKED_SECTIONS  = ['education', 'licenses', 'examinations', 'memberships', 'references'];

    /** "practitioner" / "consultant" for an accreditation type id, null for any other type. */
    public static function typeKey(?int $accreditationTypeId): ?string
    {
        $key = array_search((int) $accreditationTypeId, array_map('intval', config('accreditation.types', [])), true);

        return isset(self::APPLICATION_FORM_CODES[$key]) ? $key : null;
    }

    /** Whether the type applies with the AF-PCN-A1 form (OSH Practitioner, OSH Consultant). */
    public static function handles(?int $accreditationTypeId): bool
    {
        return self::typeKey($accreditationTypeId) !== null;
    }

    /** The code the type's generated AF-PCN-A1 (on a renewal, AF-PCR-A2) is filed under. */
    public static function applicationFormCode(?int $accreditationTypeId, ?string $applicationType = 'new'): string
    {
        $codes = $applicationType === 'renewal' ? self::RENEWAL_FORM_CODES : self::APPLICATION_FORM_CODES;

        return $codes[self::typeKey($accreditationTypeId) ?? 'practitioner'];
    }

    /** Whether a document code is a generated application form (AF-PCN-A1 / AF-PCR-A2), of either type. */
    public static function isApplicationFormCode(?string $code): bool
    {
        return in_array($code, self::APPLICATION_FORM_CODES, true)
            || in_array($code, self::RENEWAL_FORM_CODES, true);
    }

    /**
     * One renewal checklist item's document code for a type: the form's
     * PCR_02 is PRAC_R02 for a Practitioner and CONS_R02 for a Consultant.
     */
    public static function renewalDocumentCode(string $typeKey, string $item): string
    {
        return ['practitioner' => 'PRAC', 'consultant' => 'CONS'][$typeKey] . '_R' . substr($item, -2);
    }

    /** @return list<string> the uploads the type must make */
    public static function requiredDocuments(?int $accreditationTypeId): array
    {
        return self::REQUIRED_DOCUMENTS[self::typeKey($accreditationTypeId)] ?? [];
    }

    /**
     * Validation rules for the practitioner part of POST /register.
     *
     * @return array<string, mixed>
     */
    public function rules(Request $request): array
    {
        $opt = config('accreditation');

        $rules = [
            'practitioner'                                 => ['required', 'array'],
            'practitioner.profile.civil_status'            => ['required', Rule::in($opt['civil_statuses'])],
            'practitioner.profile.citizenship'             => ['required', 'string', 'max:255'],
            'practitioner.profile.religion'                => ['nullable', 'string', 'max:255'],
            'practitioner.profile.height_cm'               => ['nullable', 'numeric', 'min:0', 'max:999'],
            'practitioner.profile.weight_kg'               => ['nullable', 'numeric', 'min:0', 'max:999'],
            'practitioner.profile.blood_type'              => ['nullable', Rule::in($opt['blood_types'])],
            'practitioner.profile.home_provincial_address' => ['nullable', 'string', 'max:1000'],
            'practitioner.profile.business_address'        => ['nullable', 'string', 'max:1000'],
            'practitioner.profile.tin_no'                  => ['nullable', 'string', 'max:255'],
            'practitioner.profile.prc_license_no'          => ['nullable', 'string', 'max:255'],
            'practitioner.profile.sss_gsis_no'             => ['nullable', 'string', 'max:255'],
            // FATPro registration's formats: a PH mobile number, and 10-digit landlines.
            'practitioner.profile.contact_number'          => ['nullable', 'string', 'max:13', 'regex:/^(09|\+639)\d{9}$/'],
            'practitioner.profile.home_telephone_no'       => ['nullable', 'string', 'regex:/^\d{10}$/'],
            'practitioner.profile.company_telephone_no'    => ['nullable', 'string', 'regex:/^\d{10}$/'],
            'practitioner.profile.type_of_industry'        => ['required', Rule::in($opt['industries'])],
            'practitioner.profile.type_of_industry_other'  => ['nullable', 'required_if:practitioner.profile.type_of_industry,Other', 'string', 'max:255'],
            'practitioner.profile.photo'                   => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:15360'],

            'practitioner.workplace.hazard_level'          => ['nullable', Rule::in($opt['hazard_levels'])],
            'practitioner.workplace.employees_male'        => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'practitioner.workplace.employees_female'      => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'practitioner.workplace.psic_code'             => ['nullable', 'string', 'max:255'],
            'practitioner.workplace.region_of_employment'  => ['required', Rule::in($opt['regions'])],
            'practitioner.workplace.geo_code'              => ['nullable', 'string', 'max:255'],
            'practitioner.workplace.zip_code'              => ['nullable', 'string', 'max:20'],

            'practitioner.experience.total_osh_experience_years' => ['required', 'integer', 'min:0', 'max:80'],
        ];

        foreach (self::DECLARATIONS as $field) {
            $rules["practitioner.declarations.{$field}"] = ['required', 'boolean'];
        }

        foreach (self::DECLARATION_DETAILS as $field => $questions) {
            $rules["practitioner.declarations.{$field}"] = [
                'nullable',
                Rule::requiredIf(fn () => $this->answeredYes((array) $request->input('practitioner.declarations', []), $questions)),
                'string',
                'max:1000',
            ];
        }

        foreach (self::SECTIONS as $key => [, $fields, $required, $min]) {
            $rules["practitioner.{$key}"] = $min > 0
                ? ['required', 'array', "min:{$min}"]
                : ['nullable', 'array'];

            foreach ($fields as $field) {
                $base = self::FIELD_RULES[$field] ?? ['nullable', 'string', 'max:255'];

                if (in_array($field, $required, true)) {
                    $base = array_merge(['required'], array_diff($base, ['nullable']));
                }

                $rules["practitioner.{$key}.*.{$field}"] = $base;
            }
        }

        $rules['practitioner.work.*.appointment_status'] = ['nullable', Rule::in($opt['appointment_statuses'])];

        foreach (self::requiredDocuments($request->integer('accreditation_type_id')) as $code) {
            $rules["documents.{$code}"] = ['required', 'file', 'mimes:pdf', 'max:15360'];
        }

        return $rules;
    }

    /**
     * Rules for a corrected application form sent from the tracking page:
     * Steps 3–13 as on registration, the person fields under person[...],
     * and no document uploads. The ID photo is already on file, so a new one
     * is optional.
     *
     * @return array<string, mixed>
     */
    public function correctionRules(Request $request, ?Application $application = null): array
    {
        // A renewal's form is corrected as it was filled in: the AF-PCR-A2's fields only.
        if ($application?->isRenewal()) {
            return $this->renewalRules($request, correcting: true);
        }

        $rules = array_filter(
            $this->rules($request),
            fn ($key) => ! str_starts_with($key, 'documents.'),
            ARRAY_FILTER_USE_KEY
        );

        $rules['practitioner.profile.photo'] = ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:15360'];

        return $rules + [
            'person'             => ['required', 'array'],
            'person.first_name'  => ['required', 'string', 'max:255'],
            'person.middle_name' => ['nullable', 'string', 'max:255'],
            'person.last_name'   => ['required', 'string', 'max:255'],
            'person.suffix'      => ['nullable', 'string', 'max:20'],
            'person.sex'         => ['required', Rule::in(['Male', 'Female'])],
            'person.birthday'    => ['required', 'date'],
            // The PSGC dropdowns (public/data/ph-locations.json), as on registration.
            'person.region'      => ['required', 'string', Rule::in(PhLocations::regionCodes())],
            'person.city'        => ['required', 'string', 'max:255', PhLocations::cityRule($request->input('person.region'))],
            'person.address'     => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * Rules for the portal's renewal form (DOLE-BWC AF-PCR-A2): the new
     * application's, less what the renewal form keeps locked
     * (RENEWAL_LOCKED_*, the declarations, the date of birth), with the
     * person fields under person[...], the photo (checklist item 1) and
     * the renewal checklist under documents[PCR_xx] — items 6 – 7 only when
     * renewal[employer_changed] is Yes, item 3 only when the last certificate
     * is not on file.
     *
     * $correcting: the renewal form sent back from the portal after the
     * Accreditation division rejected it — the photo is on file, the
     * checklist and the employer answer are not asked again.
     *
     * @return array<string, mixed>
     */
    public function renewalRules(Request $request, bool $certificateOnFile = false, bool $correcting = false): array
    {
        $locked = array_merge(
            array_map(fn ($f) => "practitioner.profile.{$f}", self::RENEWAL_LOCKED_PROFILE),
            array_map(fn ($f) => "practitioner.workplace.{$f}", self::RENEWAL_LOCKED_WORKPLACE),
        );

        $rules = array_filter($this->rules($request), function ($key) use ($locked) {
            if (str_starts_with($key, 'documents.') || str_starts_with($key, 'practitioner.declarations.') || in_array($key, $locked, true)) {
                return false;
            }

            foreach (self::RENEWAL_LOCKED_SECTIONS as $section) {
                if ($key === "practitioner.{$section}" || str_starts_with($key, "practitioner.{$section}.")) {
                    return false;
                }
            }

            return true;
        }, ARRAY_FILTER_USE_KEY);

        $rules['practitioner.profile.photo'] = [$correcting ? 'nullable' : 'required', 'file', 'mimes:jpg,jpeg,png', 'max:15360'];
        $rules['practitioner.awards.*.description'] = ['nullable', 'string', 'max:1000'];

        $rules += [
            'person'             => ['required', 'array'],
            'person.first_name'  => ['required', 'string', 'max:255'],
            'person.middle_name' => ['nullable', 'string', 'max:255'],
            'person.last_name'   => ['required', 'string', 'max:255'],
            'person.suffix'      => ['nullable', 'string', 'max:20'],
            'person.sex'         => ['required', Rule::in(['Male', 'Female'])],
            'person.region'      => ['required', 'string', Rule::in(PhLocations::regionCodes())],
            'person.city'        => ['required', 'string', 'max:255', PhLocations::cityRule($request->input('person.region'))],
            'person.address'     => ['required', 'string', 'max:500'],
        ];

        if ($correcting) {
            return $rules;
        }

        $rules['renewal']                  = ['required', 'array'];
        $rules['renewal.employer_changed'] = ['required', 'boolean'];

        $changed = in_array($request->input('renewal.employer_changed'), [true, 1, '1'], true);
        foreach (self::RENEWAL_DOCUMENTS as $code => [, , $when]) {
            $needed = match (true) {
                $when === 'employer_changed' => $changed,
                $code === 'PCR_03'           => ! $certificateOnFile,
                default                      => true,
            };

            $rules["documents.{$code}"] = $needed
                ? ['required', 'file', 'mimes:pdf', 'max:15360']
                : ['prohibited'];
        }

        return $rules;
    }

    /** The renewal form's own field names, for its validation messages. */
    public function renewalAttributes(): array
    {
        $attributes = $this->attributes() + ['renewal.employer_changed' => 'change of employer or position'];
        foreach (self::RENEWAL_DOCUMENTS as $code => [$title]) {
            $attributes["documents.{$code}"] = $title;
        }
        $attributes['practitioner.profile.photo'] = '1"x1" picture';

        return $attributes;
    }

    /**
     * The normalized answers of a renewal with what its form does not ask
     * again (RENEWAL_LOCKED_*, the declarations, the date of birth) taken
     * from $from — the application being renewed, or, when a rejected
     * renewal form is corrected, the renewal itself.
     *
     * @param array $person the person[...] input
     * @return array{core: array, data: array}
     */
    public function carryOver(array $person, array $input, Application $from): array
    {
        ['core' => $storedCore, 'data' => $stored] = PractitionerForm::storedValues($from);

        $data = $this->normalize($input);

        foreach (self::RENEWAL_LOCKED_PROFILE as $field) {
            $data['profile'][$field] = $stored['profile'][$field] ?? null;
        }
        foreach (self::RENEWAL_LOCKED_WORKPLACE as $field) {
            $data['workplace'][$field] = $stored['workplace'][$field] ?? null;
        }
        foreach (self::RENEWAL_LOCKED_SECTIONS as $section) {
            $data['sections'][$section] = array_values($stored['sections'][$section] ?? []);
        }
        $data['declarations'] = array_intersect_key($stored['declarations'] ?? [], array_flip(self::declarationColumns()))
            + array_fill_keys(self::declarationColumns(), null);

        $core = [];
        foreach (self::CORE_FIELDS as $field) {
            $core[$field] = $this->clean($person[$field] ?? null);
        }
        $core['birthday'] = $storedCore['birthday'] ?? null;

        return ['core' => $core, 'data' => $data];
    }

    /**
     * File a renewal from the portal's AF-PCR-A2 form: a 'renewal'
     * application of the accreditation's type with its own copy of every
     * answer (what the form does not ask again carried over from the
     * application that earned the accreditation), the photo, the renewal
     * checklist — item 3 copied from the last certificate when it is on file
     * — and the generated AF-PCR-A2. Input must already have passed
     * renewalRules().
     *
     * All or nothing: a failure rolls the rows back and removes the files
     * stored so far. Like a new application's, the form is generated after
     * the commit; the admin page generates a missing one on demand.
     */
    public function submitRenewal(Request $request, User $user, Accreditation $accreditation): Application
    {
        $typeId   = (int) $accreditation->accreditation_type_id;
        $typeKey  = self::typeKey($typeId) ?? 'practitioner';
        $typeName = AccreditationType::find($typeId)?->name;
        $folder   = ApplicantStoragePath::documents($typeName, $user->id);
        $disk     = Storage::disk('local');
        $stamp    = time();
        $changed  = in_array($request->input('renewal.employer_changed'), [true, 1, '1'], true);

        ['core' => $core, 'data' => $data] = $this->carryOver(
            (array) $request->input('person', []),
            (array) $request->input('practitioner', []),
            $accreditation->application
        );

        $stored = [];
        $store  = function (UploadedFile $file, string $name) use ($folder, &$stored): string {
            $path = $file->storeAs($folder, $name, 'local');
            if (! $path) {
                throw new \RuntimeException("Could not store {$name}.");
            }

            return $stored[] = $path;
        };

        try {
            $application = DB::transaction(function () use ($request, $user, $typeId, $typeKey, $folder, $disk, $stamp, $changed, $core, $data, $accreditation, $store, &$stored) {
                $application = Application::create([
                    'user_id'               => $user->id,
                    'accreditation_type_id' => $typeId,
                    'application_type'      => 'renewal',
                    'tracking_number'       => Application::newTrackingNumber(),
                    'submitted_at'          => now(),
                ]);

                $profile = $user->individualProfile ?? IndividualProfile::create(['user_id' => $user->id]);
                $profile->update($core + array_intersect_key($data['profile'], array_flip(self::PROFILE_FIELDS)));

                IndividualWorkplaceProfile::updateOrCreate(
                    ['individual_profile_id' => $profile->id],
                    array_intersect_key($data['workplace'], array_flip(self::WORKPLACE_FIELDS))
                );

                $photo = $request->file('practitioner.profile.photo');

                PractitionerProfile::create(array_merge(
                    [
                        'user_id'                    => $user->id,
                        'application_id'             => $application->id,
                        'total_osh_experience_years' => (int) ($data['experience']['total_osh_experience_years'] ?? 0),
                        'photo_path'                 => $store($photo, "id_photo_{$stamp}." . strtolower($photo->getClientOriginalExtension() ?: 'jpg')),
                        'employer_changed'           => $changed,
                    ],
                    array_intersect_key($data['declarations'], array_flip(self::declarationColumns()))
                ));

                $this->writeSections($application, $data['sections']);

                // The checklist. Each renewal keeps its own copies, so a later
                // renewal never overwrites the files an earlier one was judged on.
                $fields = DocumentField::forAccreditationType($typeId, 'renewal');
                foreach (self::RENEWAL_DOCUMENTS as $item => [, , $when]) {
                    if ($when === 'employer_changed' && ! $changed) {
                        continue;
                    }

                    $code  = self::renewalDocumentCode($typeKey, $item);
                    $field = $fields->get($code) ?? throw new \RuntimeException("Document field {$code} is not seeded.");
                    $name  = "{$code}_{$stamp}.pdf";

                    $upload = $request->file("documents.{$item}");
                    if ($upload) {
                        $path = $store($upload, $name);
                    } elseif ($item === 'PCR_03' && $accreditation->scanned_certificate && $disk->exists($accreditation->scanned_certificate)) {
                        $path = "{$folder}/{$name}";
                        $disk->copy($accreditation->scanned_certificate, $path);
                        $stored[] = $path;
                    } else {
                        throw new \RuntimeException("Renewal document {$item} is missing.");
                    }

                    $userDoc = UserDocument::create([
                        'user_id'           => $user->id,
                        'document_field_id' => $field->id,
                        'file_path'         => $path,
                    ]);

                    ApplicationDocument::create([
                        'application_id'    => $application->id,
                        'document_field_id' => $field->id,
                        'user_document_id'  => $userDoc->id,
                        'status'            => 'pending',
                    ]);
                }

                $submitted = ApplicationStatus::findByName('Submitted');
                if ($submitted) {
                    ApplicationStatusLog::create([
                        'application_id' => $application->id,
                        'status_id'      => $submitted->id,
                        'updated_by'     => null,
                        'remarks'        => 'Renewal application submitted by applicant.',
                    ]);
                }

                return $application;
            });
        } catch (\Throwable $e) {
            $disk->delete($stored);

            throw $e;
        }

        try {
            $this->generateApplicationForm($application);
        } catch (\Throwable $e) {
            Log::error('AF-PCR-A2 generation failed for ' . $application->tracking_number . ': ' . $e->getMessage(), ['exception' => $e]);
        }

        return $application;
    }

    /** Write an application's CV sections, in the order given. */
    private function writeSections(Application $application, array $sections): void
    {
        foreach (self::SECTIONS as $key => [$model, $fields]) {
            foreach (array_values($sections[$key] ?? []) as $i => $row) {
                $model::create(array_merge(
                    array_intersect_key($row, array_flip($fields)),
                    [
                        'user_id'        => $application->user_id,
                        'application_id' => $application->id,
                        'sort_order'     => $i,
                    ]
                ));
            }
        }
    }

    /**
     * What the tracking page fills the correction form with: the answers
     * just sent back after a failed validation, otherwise the ones on file.
     *
     * @return array{person: array, profile: array, workplace: array, experience: array, declarations: array, sections: array}
     */
    public function correctionValues(Application $application, array $oldInput = []): array
    {
        if (isset($oldInput['practitioner']) && is_array($oldInput['practitioner'])) {
            $person = [];
            foreach (self::CORE_FIELDS as $field) {
                $person[$field] = $this->clean($oldInput['person'][$field] ?? null);
            }

            return ['person' => $person] + $this->normalize($oldInput['practitioner']);
        }

        // A fresh copy: the tracking page's application comes from the cache.
        ['core' => $core, 'data' => $data] = PractitionerForm::storedValues(
            Application::findOrFail($application->id)
        );

        return ['person' => $core] + $data;
    }

    /**
     * Replace the applicant's answers with a corrected set and generate the
     * AF-PCN-A1 again from them. The tracking page's answer to a rejected
     * application form: it is corrected, not re-uploaded. Input must already
     * have passed correctionRules().
     *
     * A failure leaves everything as it was: the rows roll back and a newly
     * stored photo is removed.
     */
    public function correct(Application $application, array $person, array $input, ?UploadedFile $photo, string $baseDocPath): void
    {
        // A renewal's form does not ask everything again: what it keeps
        // locked stays as the renewal has it.
        $carried = $application->isRenewal() ? $this->carryOver($person, $input, $application) : null;

        $data    = $carried['data'] ?? $this->normalize($input);
        $person  = $carried['core'] ?? $person;
        $prac    = $application->practitionerProfile
            ?? PractitionerProfile::create(['user_id' => $application->user_id, 'application_id' => $application->id]);
        $profile = $application->user->individualProfile;

        $oldPhoto = $prac->photo_path;
        $newPhoto = null;
        if ($photo) {
            $folder   = $oldPhoto ? dirname($oldPhoto) : $baseDocPath;
            $newPhoto = $photo->storeAs(
                $folder,
                'id_photo_' . time() . '.' . strtolower($photo->getClientOriginalExtension() ?: 'jpg'),
                'local'
            );
        }

        try {
            DB::transaction(function () use ($application, $person, $data, $prac, $profile, $newPhoto) {
                $core = [];
                foreach (self::CORE_FIELDS as $field) {
                    $core[$field] = $this->clean($person[$field] ?? null);
                }

                $profile->update($core + array_intersect_key($data['profile'], array_flip(self::PROFILE_FIELDS)));

                IndividualWorkplaceProfile::updateOrCreate(
                    ['individual_profile_id' => $profile->id],
                    array_intersect_key($data['workplace'], array_flip(self::WORKPLACE_FIELDS))
                );

                $prac->update(array_merge(
                    ['total_osh_experience_years' => (int) ($data['experience']['total_osh_experience_years'] ?? 0)],
                    array_intersect_key($data['declarations'], array_flip(self::declarationColumns())),
                    $newPhoto ? ['photo_path' => $newPhoto] : []
                ));

                foreach (self::SECTIONS as $key => [$model, $fields]) {
                    $model::where('application_id', $application->id)->delete();

                    foreach (array_values($data['sections'][$key] ?? []) as $i => $row) {
                        $model::create(array_merge(
                            array_intersect_key($row, array_flip($fields)),
                            [
                                'user_id'        => $application->user_id,
                                'application_id' => $application->id,
                                'sort_order'     => $i,
                            ]
                        ));
                    }
                }

                // The form is built from relations this request may already
                // hold; drop them so it reads the rows just written.
                $application->unsetRelation('user')->unsetRelation('practitionerProfile');
                foreach (array_keys(self::SECTIONS) as $key) {
                    $application->unsetRelation(PractitionerForm::SECTION_RELATIONS[$key]);
                }

                $this->generateApplicationForm($application);
            });
        } catch (\Throwable $e) {
            if ($newPhoto) {
                Storage::disk('local')->delete($newPhoto);
            }

            throw $e;
        }

        if ($newPhoto && $oldPhoto && $oldPhoto !== $newPhoto && Storage::disk('local')->exists($oldPhoto)) {
            Storage::disk('local')->delete($oldPhoto);
        }
    }

    /** The phone numbers' messages, worded as FATPro registration's. */
    public function messages(): array
    {
        return [
            'practitioner.profile.contact_number.regex'       => 'The contact number must be a valid PH mobile number (e.g. 09171234567 or +639171234567).',
            'practitioner.profile.home_telephone_no.regex'    => 'The home telephone number must be a valid 10-digit number (e.g. 0281234567).',
            'practitioner.profile.company_telephone_no.regex' => 'The company telephone number must be a valid 10-digit number (e.g. 0281234567).',
            'practitioner.references.*.contact_number.regex'  => 'Each character reference\'s contact number must be a valid PH mobile number (e.g. 09171234567 or +639171234567).',
        ];
    }

    /** Friendlier names for the validation messages. */
    public function attributes(): array
    {
        return [
            'person.first_name'                                  => 'first name',
            'person.last_name'                                   => 'last name',
            'person.sex'                                         => 'sex',
            'person.birthday'                                    => 'date of birth',
            'person.region'                                      => 'region',
            'person.city'                                        => 'city / municipality',
            'person.address'                                     => 'full address',
            'practitioner.profile.photo'                         => '1"x1" ID photo',
            'practitioner.profile.civil_status'                  => 'civil status',
            'practitioner.profile.type_of_industry'              => 'type of industry',
            'practitioner.workplace.region_of_employment'        => 'region of employment',
            'practitioner.experience.total_osh_experience_years' => 'total years of OSH experience',
            'practitioner.references'                            => 'character references',
            'practitioner.declarations.pending_case_details'      => 'details of the pending case',
            'practitioner.declarations.crime_conviction_details'  => 'details of the conviction',
            'practitioner.declarations.admin_offense_details'     => 'details of the administrative offense',
            'practitioner.declarations.forced_separation_reasons' => 'reasons for leaving employment',
        ];
    }

    /** practitioner_profiles columns holding the page 3 declarations. */
    public static function declarationColumns(): array
    {
        return array_merge(self::DECLARATIONS, array_keys(self::DECLARATION_DETAILS));
    }

    /** Whether any of $questions is answered Yes ("1" from the radios, or true once normalized). */
    private function answeredYes(array $declarations, array $questions): bool
    {
        foreach ($questions as $question) {
            if (in_array($declarations[$question] ?? null, [true, 1, '1'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clean the practitioner input into the stored shape.
     *
     * Blank strings become null and fully blank rows of an optional section are
     * dropped. Used for both the stored pending registration and the "Review
     * Details" preview, so the preview shows exactly what would be saved.
     *
     * @return array{profile: array, workplace: array, experience: array, declarations: array, sections: array}
     */
    public function normalize(array $input): array
    {
        $profile = [];
        foreach (self::PROFILE_FIELDS as $field) {
            $profile[$field] = $this->clean($input['profile'][$field] ?? null);
        }
        if ($profile['type_of_industry'] !== 'Other') {
            $profile['type_of_industry_other'] = null;
        }

        $workplace = [];
        foreach (self::WORKPLACE_FIELDS as $field) {
            $workplace[$field] = $this->clean($input['workplace'][$field] ?? null);
        }

        // Derived on the client but recomputed here: the field is read-only
        // there, which a hand-crafted request can ignore.
        $male   = $workplace['employees_male'];
        $female = $workplace['employees_female'];
        $workplace['total_workforce_size'] = ($male === null && $female === null)
            ? null
            : (int) $male + (int) $female;

        $declarations = [];
        foreach (self::DECLARATIONS as $field) {
            $value = $input['declarations'][$field] ?? null;
            $declarations[$field] = ($value === null || $value === '') ? null : (bool) (int) $value;
        }

        // Details typed before an answer was switched back to No are dropped.
        foreach (self::DECLARATION_DETAILS as $field => $questions) {
            $declarations[$field] = $this->answeredYes($declarations, $questions)
                ? $this->clean($input['declarations'][$field] ?? null)
                : null;
        }

        $sections = [];
        foreach (self::SECTIONS as $key => [, $fields]) {
            $rows = [];
            foreach ((array) ($input[$key] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $clean = [];
                foreach ($fields as $field) {
                    $clean[$field] = $this->clean($row[$field] ?? null);
                }

                if (array_filter($clean, fn ($v) => $v !== null) === []) {
                    continue;
                }

                $rows[] = $clean;
            }
            $sections[$key] = $rows;
        }

        return [
            'profile'      => $profile,
            'workplace'    => $workplace,
            'experience'   => [
                'total_osh_experience_years' => (int) ($input['experience']['total_osh_experience_years'] ?? 0),
            ],
            'declarations' => $declarations,
            'sections'     => $sections,
        ];
    }

    /**
     * Normalize the request and park the ID photo next to the other pending
     * uploads. Stored on pending_registrations.practitioner_data.
     */
    public function stage(Request $request, string $token): array
    {
        $data = $this->normalize((array) $request->input('practitioner', []));

        /** @var UploadedFile|null $photo */
        $photo = $request->file('practitioner.profile.photo');
        $data['photo_path'] = $photo
            ? $photo->storeAs("pending/{$token}", 'photo.' . strtolower($photo->getClientOriginalExtension() ?: 'jpg'), 'local')
            : null;

        return $data;
    }

    /**
     * Write the staged practitioner data for a freshly verified applicant.
     * Runs inside RegistrationController::verify()'s transaction.
     */
    public function persist(array $data, User $user, Application $application, IndividualProfile $profile, string $baseDocPath): void
    {
        $profile->update(array_intersect_key($data['profile'] ?? [], array_flip(self::PROFILE_FIELDS)));

        IndividualWorkplaceProfile::updateOrCreate(
            ['individual_profile_id' => $profile->id],
            array_intersect_key($data['workplace'] ?? [], array_flip(self::WORKPLACE_FIELDS))
        );

        $photoPath = null;
        $staged    = $data['photo_path'] ?? null;
        if ($staged && Storage::disk('local')->exists($staged)) {
            $extension = pathinfo($staged, PATHINFO_EXTENSION) ?: 'jpg';
            $photoPath = "{$baseDocPath}/id_photo_" . time() . ".{$extension}";
            Storage::disk('local')->move($staged, $photoPath);
        }

        PractitionerProfile::create(array_merge(
            [
                'user_id'                    => $user->id,
                'application_id'             => $application->id,
                'total_osh_experience_years' => (int) ($data['experience']['total_osh_experience_years'] ?? 0),
                'photo_path'                 => $photoPath,
            ],
            array_intersect_key($data['declarations'] ?? [], array_flip(self::declarationColumns()))
        ));

        foreach (self::SECTIONS as $key => [$model, $fields]) {
            foreach (array_values($data['sections'][$key] ?? []) as $i => $row) {
                $model::create(array_merge(
                    array_intersect_key($row, array_flip($fields)),
                    [
                        'user_id'        => $user->id,
                        'application_id' => $application->id,
                        'sort_order'     => $i,
                    ]
                ));
            }
        }
    }

    /**
     * Render the application form to PDF and attach it to the application:
     * the AF-PCN-A1, or the AF-PCR-A2 for a renewal.
     *
     * @return string the stored path on the local disk
     */
    public function generateApplicationForm(Application $application): string
    {
        $renewal = $application->isRenewal();
        $form    = $renewal ? PractitionerForm::renewalFromApplication($application) : PractitionerForm::fromApplication($application);

        $pdf = Pdf::loadView($renewal ? 'practitioner.renewal-form.pdf' : 'practitioner.form.pdf', ['form' => $form])
            ->setPaper('a4', 'portrait');

        $profile = $application->practitionerProfile;
        $folder  = $profile?->photo_path ? dirname($profile->photo_path) : "applications/{$application->id}";
        $path    = "{$folder}/" . self::formFileName($application);

        Storage::disk('local')->put($path, $pdf->output());

        if ($profile) {
            $old = $profile->application_form_path;
            $profile->update(['application_form_path' => $path]);

            if ($old && $old !== $path && Storage::disk('local')->exists($old)) {
                Storage::disk('local')->delete($old);
            }
        }

        $this->attachApplicationForm($application, $path);

        return $path;
    }

    /**
     * The AF-PCN-A1 as one of the application's documents (PRAC_00 for a
     * practitioner, CONS_00 for a consultant).
     *
     * Applications submitted before the form was filed as a document get it
     * attached here; a missing form is generated first. Returns null only
     * when the type's form field has not been seeded.
     */
    public function ensureApplicationFormDocument(Application $application): ?ApplicationDocument
    {
        $existing = $this->applicationFormDocument($application);
        $file     = $existing?->userDocument?->file_path;
        if ($file && Storage::disk('local')->exists($file)) {
            return $existing;
        }

        $path = $application->practitionerProfile?->application_form_path;
        if ($path && Storage::disk('local')->exists($path)) {
            return $this->attachApplicationForm($application, $path);
        }

        if (! $application->practitionerProfile) {
            return $existing;
        }

        $this->generateApplicationForm($application);

        return $this->applicationFormDocument($application);
    }

    public function applicationFormDocument(Application $application): ?ApplicationDocument
    {
        return $application->documents()
            ->with('userDocument')
            ->whereHas('documentField', fn ($q) => $q->where('code', self::applicationFormCode($application->accreditation_type_id, $application->application_type)))
            ->first();
    }

    /**
     * The file of an application's generated form (AF-PCN-A1 / AF-PCR-A2):
     * its form document's, else the profile's copy, else generated now. Null
     * for an application with no practitioner record.
     */
    public function applicationFormPath(Application $application): ?string
    {
        $stored = [
            $this->applicationFormDocument($application)?->userDocument?->file_path,
            $application->practitionerProfile?->application_form_path,
        ];

        foreach ($stored as $path) {
            if ($path && Storage::disk('local')->exists($path)) {
                return $path;
            }
        }

        return $application->practitionerProfile ? $this->generateApplicationForm($application) : null;
    }

    /**
     * The user's latest OSH Practitioner / Consultant application, new or
     * renewal, in progress or accredited (not archived): the one whose form
     * their profile shows.
     */
    public function latestApplicationOf(User $user): ?Application
    {
        return Application::where('user_id', $user->id)
            ->whereIn('accreditation_type_id', AdminAccess::accreditationDivisionTypes())
            ->whereNull('archived_at')
            ->whereHas('practitionerProfile')
            ->latest('id')
            ->first();
    }

    /** "AF-PCN-A1_ARMS2026-AB1234.pdf", or "AF-PCR-A2_…" for a renewal. */
    public static function formFileName(Application $application): string
    {
        return ($application->isRenewal() ? 'AF-PCR-A2' : 'AF-PCN-A1') . "_{$application->tracking_number}.pdf";
    }

    /**
     * Point the form document (PRAC_00 / CONS_00, PRAC_R00 / CONS_R00 on a
     * renewal) at $path. An existing document keeps its evaluation status; a
     * new one starts pending like every upload.
     */
    private function attachApplicationForm(Application $application, string $path): ?ApplicationDocument
    {
        $field = DocumentField::where('code', self::applicationFormCode($application->accreditation_type_id, $application->application_type))->first();
        if (! $field) {
            return null;
        }

        // A renewal's form is its own: every renewal keeps a copy, where a new
        // application has the one form per applicant.
        $existing = $application->isRenewal()
            ? ApplicationDocument::with('userDocument')->where('application_id', $application->id)->where('document_field_id', $field->id)->first()?->userDocument
            : null;

        $userDoc = match (true) {
            $existing !== null          => tap($existing)->update(['file_path' => $path, 'value' => null]),
            $application->isRenewal()   => UserDocument::create(['user_id' => $application->user_id, 'document_field_id' => $field->id, 'file_path' => $path]),
            default                     => UserDocument::updateOrCreate(
                ['user_id' => $application->user_id, 'document_field_id' => $field->id],
                ['file_path' => $path, 'value' => null]
            ),
        };

        $document = ApplicationDocument::firstOrCreate(
            ['application_id' => $application->id, 'document_field_id' => $field->id],
            ['user_document_id' => $userDoc->id, 'status' => 'pending']
        );

        if ($document->user_document_id !== $userDoc->id) {
            $document->update(['user_document_id' => $userDoc->id]);
        }

        return $document->setRelation('userDocument', $userDoc);
    }

    private function clean(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        return ($value === '' || $value === null) ? null : $value;
    }
}
