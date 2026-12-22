<?php

namespace Database\Seeders;

use App\Http\Controllers\Admin\Accreditation\PractitionerController;
use App\Models\Accreditation;
use App\Models\AccreditationType;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationPayment;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\DocumentField;
use App\Models\IndividualProfile;
use App\Models\Interview;
use App\Models\PctEntry;
use App\Models\Role;
use App\Models\User;
use App\Models\UserDocument;
use App\Services\PctService;
use App\Services\PractitionerApplicationService;
use App\Support\ApplicantStoragePath;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Sample applications for the Accreditation division:
 *
 *   - one OSH Practitioner and one OSH Consultant new application, each
 *     waiting in its own "New Application → Pending" list; and
 *   - one OSH Practitioner already accredited, three years ago, whose
 *     accreditation is due for renewal — for testing the practitioner
 *     portal's Renewal page, which opens filled in from that application.
 *
 * Unlike the FATPro samples (TestApplicationSeeder), these go through the same
 * save path as a real verified registration — PractitionerApplicationService —
 * so every document opens, the ID photo shows, and the attached AF-PCN-A1 form
 * is generated. Like FATPro, no PCT clock runs on the pending ones until an
 * admin presses Start Evaluation.
 *
 * Applicant logins (password Password123!), all real inboxes so emails from
 * the Accreditation team's actions are actually delivered:
 *   - OSH Practitioner, pending:             queeniefrancisco2002@gmail.com
 *   - OSH Consultant, pending:               queenief102702@gmail.com
 *   - OSH Practitioner, accredited, renewal: cooperflg2026@gmail.com
 *
 * Writes real files to the local disk, so DatabaseSeeder runs it on developer
 * machines and opted-in beta servers only — not in the test suite.
 */
class PractitionerTestApplicationSeeder extends Seeder
{
    /** Days the accredited sample's accreditation still has left: due for renewal. */
    private const RENEWAL_DAYS_LEFT = 45;

    /** The Accreditation division's seeded Team Lead, who "processed" the accredited sample. */
    private const PROCESSED_BY = 'oshc1987accreditation@gmail.com';

    public function run(PractitionerApplicationService $practitioners): void
    {
        $role   = Role::firstOrCreate(['name' => 'Applicant']);
        $status = ApplicationStatus::findByName('Submitted');

        // Retired samples — removed if an earlier run created them.
        User::whereIn('email', [
            'testpractitioner1@example.com', 'testpractitioner2@example.com', 'testpractitioner3@example.com',
        ])->delete();

        foreach ($this->applicants() as $sample) {
            $email = $sample['email'];
            User::where('email', $email)->delete();

            $typeId     = (int) config("accreditation.types.{$sample['type']}");
            $typeName   = AccreditationType::find($typeId)?->name;
            $fields     = DocumentField::forAccreditationType($typeId)->where('input_type', 'file');
            $accredited = $sample['accredited'] ?? false;

            $submittedAt = match (true) {
                // Three weeks of evaluation, interview and payment before it was accredited.
                $accredited                         => $this->accreditedOn()->subWeekdays(15)->setTime(9, 30),
                $sample['submitted_days_ago'] === 0 => Carbon::now()->subMinutes(30),
                default                             => Carbon::now()->subWeekdays($sample['submitted_days_ago'])->setTime(9, 30),
            };

            $user = User::create([
                'email'             => $email,
                'email_verified_at' => $submittedAt,
                'password'          => Hash::make('Password123!'),
                'role_id'           => $role->id,
                'profile_type'      => 'Individual',
            ]);

            $profile = IndividualProfile::create(['user_id' => $user->id] + $sample['core']);

            $application = Application::create([
                'user_id'               => $user->id,
                'accreditation_type_id' => $typeId,
                'application_type'      => 'new',
                'tracking_number'       => $this->trackingNumber(),
                'submitted_at'          => $submittedAt,
            ]);
            $application->forceFill(['created_at' => $submittedAt, 'updated_at' => $submittedAt])->save();

            $docPath = ApplicantStoragePath::documents($typeName, $user->id);
            $applicant = trim($sample['core']['first_name'] . ' ' . $sample['core']['last_name']);

            // Documentary requirements — a small readable PDF for each upload.
            // The AF-PCN-A1 (PRAC_00 / CONS_00) is generated below, not uploaded.
            foreach ($fields as $code => $field) {
                if (in_array($code, $sample['skip_documents'], true)
                    || PractitionerApplicationService::isApplicationFormCode($code)) {
                    continue;
                }

                $path = "{$docPath}/{$code}_{$submittedAt->timestamp}.pdf";
                Storage::disk('local')->put($path, $this->samplePdf($field->name, $applicant, $application->tracking_number));

                $userDoc = UserDocument::create([
                    'user_id'           => $user->id,
                    'document_field_id' => $field->id,
                    'file_path'         => $path,
                ]);

                ApplicationDocument::create([
                    'application_id'    => $application->id,
                    'document_field_id' => $field->id,
                    'user_document_id'  => $userDoc->id,
                    'status'            => $accredited ? 'approved' : 'pending',
                ]);
            }

            // Profile, CV sections and ID photo — staged the way POST /register
            // stages them, then saved the way the verification link saves them.
            $staged = "pending/seed-practitioner-{$user->id}/photo.png";
            Storage::disk('local')->put($staged, $this->samplePhoto($sample['core']['first_name'], $sample['core']['last_name'], $sample['type']));

            $data = $practitioners->normalize($sample['practitioner']);
            $data['photo_path'] = $staged;
            $practitioners->persist($data, $user, $application, $profile, $docPath);
            Storage::disk('local')->deleteDirectory(dirname($staged));

            ApplicationStatusLog::create([
                'application_id' => $application->id,
                'status_id'      => $status->id,
                'remarks'        => 'Application submitted by applicant after email verification.',
            ])->forceFill(['created_at' => $submittedAt, 'updated_at' => $submittedAt])->save();

            $practitioners->generateApplicationForm($application->fresh());

            if ($accredited) {
                $this->accredit($application->fresh(), $submittedAt, $typeName, $applicant);
            }
        }
    }

    /**
     * The day the accredited sample was accredited: three years (the validity
     * period) before its expiry, RENEWAL_DAYS_LEFT days from today — on a
     * weekday, as the office issues them.
     */
    private function accreditedOn(): Carbon
    {
        $day = Carbon::today()
            ->addDays(self::RENEWAL_DAYS_LEFT)
            ->subYears((int) config('accreditation.accreditation_validity_years', 3));

        while ($day->isWeekend()) {
            $day->subDay();
        }

        return $day;
    }

    /**
     * Take a submitted sample the rest of the way, as the Accreditation team
     * would have: evaluated, interviewed, recommended, paid, approved — the
     * accreditation issued, its signed certificate and ID card uploaded and
     * released. Every step dated from $submittedAt, the PCT timeline complete.
     */
    private function accredit(Application $application, Carbon $submittedAt, ?string $typeName, string $applicant): void
    {
        $disk     = Storage::disk('local');
        $userId   = $application->user_id;
        $typeId   = (int) $application->accreditation_type_id;
        $admin    = User::where('email', self::PROCESSED_BY)->value('id');
        $at       = fn (int $weekdays, int $hour, int $minute = 0) => $submittedAt->copy()->addWeekdays($weekdays)->setTime($hour, $minute);
        $approved = $at(15, 10);
        $released = $at(19, 11, 40);

        $application->forceFill(['assigned_evaluator_id' => $admin])->save();
        $application->documents()->update(['status' => 'approved']);

        // The face-to-face panel interview the applicant booked.
        $interview = new Interview([
            'application_id' => $application->id,
            'interview_date' => $at(9, 10)->toDateString(),
            'interview_time' => '10:00:00',
            'mode'           => 'f2f',
            'venue'          => 'OSHC, North Avenue corner Agham Road, Diliman, Quezon City',
        ]);
        $interview->save();

        // The signed recommendation form, and the proof of payment it was validated against.
        $stamp          = $approved->timestamp;
        $recommendation = ApplicantStoragePath::recommendationLetter($typeName, $userId) . "/signed_recommendation_{$stamp}.pdf";
        $proof          = ApplicantStoragePath::proofOfPayments($typeName, $userId) . "/proof_of_payment_{$stamp}.pdf";
        $disk->put($recommendation, $this->samplePdf('Signed Recommendation Form', $applicant, $application->tracking_number));
        $disk->put($proof, $this->samplePdf('Proof of Payment', $applicant, $application->tracking_number));

        ApplicationPayment::create([
            'application_id'               => $application->id,
            'proof_of_payment'             => $proof,
            'proof_of_payment_status'      => 'approved',
            'signed_recommendation_letter' => $recommendation,
        ])->forceFill(['created_at' => $at(12, 15), 'updated_at' => $approved])->save();

        // The accreditation, numbered in the OSH Practitioner series.
        $settings = config("accreditation.accreditation_numbers.{$typeId}", []);
        $number   = implode('-', array_filter([
            $settings['prefix'] ?? '1033',
            $approved->format($settings['date_format'] ?? 'ymd'),
            $settings['infix'] ?? null,
            str_pad((string) ((int) ($settings['last_issued'] ?? 0) + 1), (int) ($settings['pad'] ?? 3), '0', STR_PAD_LEFT),
        ]));
        $validity = $approved->copy()->startOfDay()->addYears((int) config('accreditation.accreditation_validity_years', 3));

        $accreditation = Accreditation::create([
            'user_id'               => $userId,
            'application_id'        => $application->id,
            'accreditation_type_id' => $typeId,
            'accreditation_number'  => $number,
            'date_of_accreditation' => $approved->toDateString(),
            'validity_date'         => $validity->toDateString(),
            'status'                => 'active',
            // Already sent, as they would have been by now: re-seeding sends no reminder.
            'reminder_3mo_sent_at'  => $validity->copy()->subMonths(3)->setTime(8, 0),
            'reminder_2mo_sent_at'  => $validity->copy()->subMonths(2)->setTime(8, 0),
        ]);

        // Signed certificate (the OSHC template, as the admins generate it) and ID card.
        $folder      = ApplicantStoragePath::certificate($typeName, $userId);
        $certificate = "{$folder}/scanned_certificate_{$stamp}.pdf";
        $idCard      = "{$folder}/id_card_{$stamp}.pdf";
        $disk->put($certificate, app(PractitionerController::class)
            ->certificate(Request::create('/'), $application->fresh())
            ->getContent());
        $disk->put($idCard, $this->samplePdf('Identification Card — ' . $number, $applicant, $application->tracking_number));

        $accreditation->forceFill([
            'scanned_certificate' => $certificate,
            'id_card'             => $idCard,
            'released_at'         => $released,
            'created_at'          => $approved,
            'updated_at'          => $released,
        ])->save();

        // The status trail after "Submitted", as the team's actions write it.
        $trail = [
            ['Under Evaluation',        $at(1, 9),        'Application is now being evaluated.'],
            ['Scheduled for Interview', $at(5, 14),       'All documents approved. Applicant asked to choose an interview schedule.'],
            ['For Recommendation',      $at(9, 12),       'Passed the panel interview. For recommendation.'],
            ['Awaiting Payment',        $at(12, 15),      'Signed recommendation form uploaded. Payment instructions emailed to the applicant.'],
            ['Payment Verification',    $at(14, 10, 30),  'Proof of payment submitted by applicant. Awaiting verifier review.'],
            ['Approved',                $approved,        "Payment validated and approved. Accreditation number {$number} issued."],
            ['Approved',                $at(19, 11),      'Signed certificate and ID card uploaded. Ready for release.'],
            ['Approved',                $released,        'Certificate and ID card released. Applicant has been emailed that they are ready for pickup.'],
        ];
        foreach ($trail as [$status, $when, $remarks]) {
            ApplicationStatusLog::create([
                'application_id' => $application->id,
                'status_id'      => ApplicationStatus::findByName($status)->id,
                'updated_by'     => $status === 'Payment Verification' ? null : $admin,
                'remarks'        => $remarks,
            ])->forceFill(['created_at' => $when, 'updated_at' => $when])->save();
        }

        // PCT: all nine steps completed, each within its target.
        $steps = [
            1 => [$submittedAt->copy(), $at(0, 13, 30), 14400],
            2 => [$at(0, 13, 30),       $at(1, 9),       16200],
            3 => [$at(1, 9),            $at(5, 14),      147600],
            4 => [$at(5, 14),           $at(7, 14),      64800],
            5 => [$at(9, 10),           $at(9, 11, 30),  5400],
            6 => [$at(9, 11, 30),       $at(12, 15),     109800],
            7 => [$at(12, 15),          $approved,       73800],
            8 => [$approved,            $at(19, 11),     133200],
            9 => [$at(19, 11),          $released,       2400],
        ];
        foreach ($steps as $step => [$started, $completed, $elapsed]) {
            PctEntry::create([
                'application_id'  => $application->id,
                'step_number'     => $step,
                'step_name'       => PctService::PRACTITIONER_STEPS[$step]['name'],
                'target_days'     => PctService::PRACTITIONER_STEPS[$step]['target_days'],
                'started_at'      => $started,
                'completed_at'    => $completed,
                'elapsed_seconds' => $elapsed,
                'is_active'       => false,
            ]);
        }

        $application->forceFill(['updated_at' => $released])->save();
    }

    /**
     * One applicant per type: the practitioner sparse (only the required
     * fields — the form fills the rest with N/A), the consultant fully filled.
     */
    private function applicants(): array
    {
        $no = [
            'has_pending_admin_case' => '0', 'has_pending_criminal_case' => '0', 'has_crime_conviction' => '0',
            'has_admin_offense_conviction' => '0', 'has_forced_separation' => '0',
        ];

        return [
            [
                'type'               => 'consultant',
                'email'              => 'queenief102702@gmail.com',
                'submitted_days_ago' => 0,
                'skip_documents'     => [],
                'core' => [
                    'first_name' => 'Ana', 'middle_name' => 'Gomez', 'last_name' => 'Reyes', 'sex' => 'Female',
                    'birthday' => '1985-03-14', 'region' => 'NCR', 'city' => 'Quezon City', 'address' => '25 Kalayaan Ave., Diliman',
                ],
                'practitioner' => [
                    'profile' => [
                        'civil_status' => 'Married', 'citizenship' => 'Filipino', 'religion' => 'Roman Catholic',
                        'height_cm' => '158', 'weight_kg' => '54', 'blood_type' => 'O+',
                        'home_provincial_address' => 'Brgy. Poblacion, Lipa City, Batangas',
                        'business_address' => '8F Tower One, Ayala Ave., Makati City',
                        'tin_no' => '123-456-789-000', 'prc_license_no' => '0123456', 'sss_gsis_no' => '34-1234567-8',
                        'contact_number' => '09171234567', 'home_telephone_no' => '0281234567', 'company_telephone_no' => '0288881000',
                        'type_of_industry' => 'Manufacturing',
                    ],
                    'workplace' => [
                        'hazard_level' => 'Hazardous', 'employees_male' => '320', 'employees_female' => '180',
                        'psic_code' => 'C1079', 'region_of_employment' => 'NCR — National Capital Region', 'geo_code' => '137404', 'zip_code' => '1101',
                    ],
                    'experience'   => ['total_osh_experience_years' => '12'],
                    'declarations' => $no,
                    'education' => [
                        ['degree' => 'BS Chemical Engineering', 'school_name_address' => 'University of Santo Tomas, España, Manila', 'date_from' => '2005-06-01', 'date_to' => '2010-04-01', 'awards_honors' => 'Cum Laude'],
                        ['degree' => 'Master in Occupational Safety and Health', 'school_name_address' => 'UP Open University, Los Baños', 'date_from' => '2014-08-01', 'date_to' => '2016-05-01', 'awards_honors' => ''],
                    ],
                    'licenses' => [
                        ['license_type' => 'Registered Chemical Engineer', 'prc_license_no' => '0123456', 'date_issued' => '2010-11-20', 'validity_period' => '2025–2028'],
                    ],
                    'work' => [
                        ['company' => 'SafeWorks OSH Consulting Group', 'designation' => 'Senior OSH Consultant', 'date_from' => '2020-03-01', 'date_to' => '', 'length_of_service' => '5 yrs, 8 mos (present)', 'appointment_status' => 'Consultant'],
                        ['company' => 'Pacific Foods Manufacturing Corp.', 'designation' => 'Safety Officer III', 'date_from' => '2014-02-01', 'date_to' => '2020-02-15', 'length_of_service' => '6 yrs', 'appointment_status' => 'Permanent'],
                        ['company' => 'Northern Chemicals Inc.', 'designation' => 'Process Engineer', 'date_from' => '2010-12-01', 'date_to' => '2014-01-15', 'length_of_service' => '3 yrs, 1 mo', 'appointment_status' => 'Permanent'],
                    ],
                    'trainings' => [
                        ['title' => 'Basic Occupational Safety and Health (BOSH)', 'conducted_by' => 'OSHC', 'date_from' => '2016-07-04', 'date_to' => '2016-07-08', 'no_of_hours' => '40', 'venue' => 'OSHC, Quezon City'],
                        ['title' => 'Construction Safety and Health (COSH)', 'conducted_by' => 'OSHC', 'date_from' => '2018-03-05', 'date_to' => '2018-03-09', 'no_of_hours' => '40', 'venue' => 'OSHC, Quezon City'],
                        ['title' => 'Chemical Safety Management', 'conducted_by' => 'DOLE-BWC', 'date_from' => '2021-09-13', 'date_to' => '2021-09-14', 'no_of_hours' => '16', 'venue' => 'Online'],
                    ],
                    'lectures' => [
                        ['topic' => 'Hazard Identification and Risk Assessment', 'conducted_for' => 'Pacific Foods Supervisors', 'date_from' => '2023-05-10', 'date_to' => '2023-05-10', 'no_of_hours' => '4', 'venue' => 'Plant Training Room'],
                    ],
                    'skills' => [
                        ['trade_occupation' => 'Safety Officer', 'field_of_expertise' => 'Process Safety', 'description' => 'HIRAC, permit-to-work systems, chemical handling', 'years_of_experience' => '9'],
                        ['trade_occupation' => 'Chemical Engineer', 'field_of_expertise' => 'Industrial Hygiene', 'description' => 'Workplace exposure monitoring', 'years_of_experience' => '6'],
                    ],
                    'awards' => [
                        ['title' => 'Gawad Kaligtasan at Kalusugan — Outstanding Safety Officer', 'issued_by' => 'DOLE-OSHC', 'date_issued' => '2022-10-28'],
                    ],
                    'examinations' => [
                        ['title' => 'Chemical Engineering Licensure Examination', 'given_by' => 'PRC', 'year_taken' => '2010', 'rating' => '84.50'],
                    ],
                    'memberships' => [
                        ['organization' => 'Safety Organization of the Philippines', 'designation' => 'Member', 'validity' => '2026'],
                    ],
                    'references' => [
                        ['full_name' => 'Engr. Roberto Cruz', 'designation' => 'Plant Manager', 'company_address' => 'Pacific Foods, Valenzuela City', 'contact_number' => '09181112222'],
                        ['full_name' => 'Dr. Liza Ramos', 'designation' => 'Professor', 'company_address' => 'UST, Manila', 'contact_number' => '09192223333'],
                        ['full_name' => 'Atty. Jose Villanueva', 'designation' => 'HR Director', 'company_address' => 'Northern Chemicals, Bulacan', 'contact_number' => '09173334444'],
                    ],
                ],
            ],
            [
                // Only the required fields: the AF-PCN-A1 form fills the rest with N/A.
                'type'               => 'practitioner',
                'email'              => 'queeniefrancisco2002@gmail.com',
                'submitted_days_ago' => 1,
                'skip_documents'     => ['PRAC_03'],
                'core' => [
                    'first_name' => 'Juan', 'middle_name' => null, 'last_name' => 'Dela Cruz', 'sex' => 'Male',
                    'birthday' => '1995-11-02', 'region' => 'Region VII', 'city' => 'Cebu City', 'address' => '14 Osmeña Blvd.',
                ],
                'practitioner' => [
                    'profile' => [
                        'civil_status' => 'Single', 'citizenship' => 'Filipino', 'contact_number' => '09221234567',
                        'type_of_industry' => 'Construction',
                    ],
                    'workplace'    => ['region_of_employment' => 'Region VII — Central Visayas'],
                    'experience'   => ['total_osh_experience_years' => '2'],
                    'declarations' => $no,
                    'education'  => [['degree' => 'BS Civil Engineering', 'school_name_address' => 'Cebu Institute of Technology – University']],
                    'work'       => [['company' => 'Visayan Builders Inc.', 'designation' => 'Safety Officer II', 'date_from' => '2023-06-01', 'length_of_service' => '2 yrs, 4 mos (present)']],
                    'trainings'  => [['title' => 'Construction Safety and Health (COSH)', 'conducted_by' => 'OSHC Regional', 'no_of_hours' => '40']],
                    'lectures'   => [['topic' => 'N.A.', 'conducted_for' => 'N.A.']],
                    'skills'     => [['trade_occupation' => 'Safety Officer', 'field_of_expertise' => 'Construction Safety']],
                    'references' => [
                        ['full_name' => 'Engr. Paolo Tan', 'designation' => 'Project Manager', 'company_address' => 'Visayan Builders, Cebu', 'contact_number' => '09175556666'],
                        ['full_name' => 'Grace Uy', 'designation' => 'HR Officer', 'company_address' => 'Visayan Builders, Cebu', 'contact_number' => '09176667777'],
                        ['full_name' => 'Engr. Ramon Lim', 'designation' => 'Instructor', 'company_address' => 'CIT-U, Cebu City', 'contact_number' => '09177778888'],
                    ],
                ],
            ],
            [
                // Accredited three years ago, due for renewal (see accredit()):
                // every section filled, so the Renewal page opens complete.
                // No award descriptions — the AF-PCN-A1 does not ask for them;
                // the renewal form does.
                'type'           => 'practitioner',
                'email'          => 'cooperflg2026@gmail.com',
                'accredited'     => true,
                'skip_documents' => [],
                'core' => [
                    'first_name' => 'Cooper', 'middle_name' => 'Reyes', 'last_name' => 'Flagger', 'sex' => 'Male',
                    'birthday' => '1990-04-12', 'region' => 'NCR', 'city' => 'Pasig City', 'address' => '27 Shaw Blvd., Brgy. Kapitolyo',
                ],
                'practitioner' => [
                    'profile' => [
                        'civil_status' => 'Married', 'citizenship' => 'Filipino', 'religion' => 'Roman Catholic',
                        'height_cm' => '175', 'weight_kg' => '72', 'blood_type' => 'A+',
                        'home_provincial_address' => 'Purok 3, Brgy. San Isidro, Tarlac City, Tarlac',
                        'business_address' => '12F Strata 2000, F. Ortigas Jr. Road, Ortigas Center, Pasig City',
                        'tin_no' => '234-567-890-000', 'prc_license_no' => '0145678', 'sss_gsis_no' => '33-4567890-1',
                        'contact_number' => '09178889999', 'home_telephone_no' => '0286541234', 'company_telephone_no' => '0287765000',
                        'type_of_industry' => 'Construction',
                    ],
                    'workplace' => [
                        'hazard_level' => 'Hazardous', 'employees_male' => '410', 'employees_female' => '65',
                        'psic_code' => 'F4100', 'region_of_employment' => 'NCR — National Capital Region', 'geo_code' => '137403', 'zip_code' => '1605',
                    ],
                    'experience'   => ['total_osh_experience_years' => '8'],
                    'declarations' => $no,
                    'education' => [
                        ['degree' => 'BS Civil Engineering', 'school_name_address' => 'Mapúa University, Intramuros, Manila', 'date_from' => '2007-06-01', 'date_to' => '2012-04-01', 'awards_honors' => ''],
                    ],
                    'licenses' => [
                        ['license_type' => 'Civil Engineer', 'prc_license_no' => '0145678', 'date_issued' => '2012-12-10', 'validity_period' => '2021–2024'],
                    ],
                    'work' => [
                        ['company' => 'MetroBuild Construction Corp.', 'designation' => 'Safety Officer III', 'date_from' => '2019-07-01', 'date_to' => '', 'length_of_service' => '4 yrs, 5 mos (present)', 'appointment_status' => 'Permanent'],
                        ['company' => 'Pacific Towers Development Inc.', 'designation' => 'Safety Officer II', 'date_from' => '2015-08-01', 'date_to' => '2019-06-15', 'length_of_service' => '3 yrs, 10 mos', 'appointment_status' => 'Permanent'],
                        ['company' => 'Luzon Civil Works Co.', 'designation' => 'Site Engineer', 'date_from' => '2013-01-15', 'date_to' => '2015-07-15', 'length_of_service' => '2 yrs, 6 mos', 'appointment_status' => 'Contractual'],
                    ],
                    'trainings' => [
                        ['title' => 'Basic Occupational Safety and Health (BOSH)', 'conducted_by' => 'OSHC', 'date_from' => '2015-09-07', 'date_to' => '2015-09-11', 'no_of_hours' => '40', 'venue' => 'OSHC, Quezon City'],
                        ['title' => 'Construction Safety and Health (COSH)', 'conducted_by' => 'OSHC', 'date_from' => '2016-02-15', 'date_to' => '2016-02-19', 'no_of_hours' => '40', 'venue' => 'OSHC, Quezon City'],
                        ['title' => 'Safety Officer 3 Training', 'conducted_by' => 'DOLE-BWC', 'date_from' => '2020-10-05', 'date_to' => '2020-10-16', 'no_of_hours' => '80', 'venue' => 'Online'],
                        ['title' => 'Working at Heights and Fall Protection', 'conducted_by' => 'Safety Organization of the Philippines', 'date_from' => '2022-05-23', 'date_to' => '2022-05-24', 'no_of_hours' => '16', 'venue' => 'Pasig City'],
                    ],
                    'lectures' => [
                        ['topic' => 'Toolbox Talks: Excavation and Trenching Safety', 'conducted_for' => 'MetroBuild site personnel', 'date_from' => '2022-08-15', 'date_to' => '2022-08-15', 'no_of_hours' => '2', 'venue' => 'BGC Project Site, Taguig City'],
                        ['topic' => 'Construction Safety and Health Program (CSHP) Writing', 'conducted_for' => 'Pasig City Contractors Association', 'date_from' => '2023-03-09', 'date_to' => '2023-03-09', 'no_of_hours' => '4', 'venue' => 'Pasig City Hall'],
                    ],
                    'skills' => [
                        ['trade_occupation' => 'Safety Officer', 'field_of_expertise' => 'Construction Safety', 'description' => 'CSHP preparation, scaffolding and excavation permits, site inspections', 'years_of_experience' => '8'],
                        ['trade_occupation' => 'Civil Engineer', 'field_of_expertise' => 'Working at Heights', 'description' => 'Fall protection planning and rescue drills', 'years_of_experience' => '5'],
                    ],
                    'awards' => [
                        ['title' => 'Zero Lost-Time Accident Award — Ortigas Tower Project', 'issued_by' => 'MetroBuild Construction Corp.', 'date_issued' => '2022-12-15'],
                        ['title' => 'Outstanding Safety Officer (Construction Sector)', 'issued_by' => 'DOLE-NCR', 'date_issued' => '2023-04-28'],
                    ],
                    'examinations' => [
                        ['title' => 'Civil Engineering Licensure Examination', 'given_by' => 'PRC', 'year_taken' => '2012', 'rating' => '82.10'],
                    ],
                    'memberships' => [
                        ['organization' => 'Philippine Institute of Civil Engineers', 'designation' => 'Member', 'validity' => '2026'],
                        ['organization' => 'Safety Organization of the Philippines', 'designation' => 'Member', 'validity' => '2026'],
                    ],
                    'references' => [
                        ['full_name' => 'Engr. Victor Ramos', 'designation' => 'Project Director', 'company_address' => 'MetroBuild Construction Corp., Pasig City', 'contact_number' => '09189990000'],
                        ['full_name' => 'Maricel Tan', 'designation' => 'HR Manager', 'company_address' => 'Pacific Towers Development Inc., Makati City', 'contact_number' => '09201112233'],
                        ['full_name' => 'Engr. Danilo Castro', 'designation' => 'Professor', 'company_address' => 'Mapúa University, Manila', 'contact_number' => '09213334455'],
                    ],
                ],
            ],
        ];
    }

    /** ARMS{year}-{2 letters}{4 digits}, the format the tracking page accepts. */
    private function trackingNumber(): string
    {
        do {
            $number = 'ARMS' . date('Y') . '-' . chr(random_int(65, 90)) . chr(random_int(65, 90))
                . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (Application::where('tracking_number', $number)->exists());

        return $number;
    }

    /** A one-page placeholder so "View" opens a real PDF. */
    private function samplePdf(string $document, string $applicant, string $trackingNumber): string
    {
        $html = '<h2>' . e($document) . '</h2>'
            . '<p>Sample document for <strong>' . e($applicant) . '</strong> (' . e($trackingNumber) . ').</p>'
            . '<p>Seeded test data — not a real record.</p>';

        return Pdf::loadHTML($html)->setPaper('a4')->output();
    }

    /**
     * A plain 1"x1"-style ID photo with the applicant's initials, on the
     * background the form asks for: red for a Practitioner, blue for a
     * Consultant.
     */
    private function samplePhoto(string $first, string $last, string $type): string
    {
        $img = imagecreatetruecolor(300, 300);
        imagefill($img, 0, 0, $type === 'consultant'
            ? imagecolorallocate($img, 30, 90, 190)
            : imagecolorallocate($img, 190, 35, 45));

        $initials = strtoupper(substr($first, 0, 1) . substr($last, 0, 1));
        $font     = 5;
        $x        = (int) ((300 - imagefontwidth($font) * strlen($initials)) / 2);
        $y        = (int) ((300 - imagefontheight($font)) / 2);
        imagestring($img, $font, $x, $y, $initials, imagecolorallocate($img, 255, 255, 255));

        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }
}
