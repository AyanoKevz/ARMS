<?php

use App\Models\User;
use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\ApplicationDocument;
use App\Models\DocumentField;
use App\Models\DocumentType;
use App\Models\UserDocument;
use App\Models\Role;
use App\Models\AdminRole;
use App\Models\AdminProfile;
use App\Models\Division;
use Illuminate\Support\Facades\Mail;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->fatproTypeId = \App\Models\AccreditationType::firstOrCreate(['name' => 'First Aid Training Providers'])->id;
});

test('evaluator show page self-heals missing PCT entries', function () {
    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'eval_test@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-01',
    ]);

    $status = ApplicationStatus::firstOrCreate(['name' => 'Under Evaluation']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
        'remarks' => 'Application under evaluation',
    ]);

    $application->pctEntries()->delete();

    $response = $this->actingAs($evaluator)
        ->get(route('admin.hcd.applications.show', $application->id));

    $response->assertStatus(200);
    expect($application->pctEntries()->count())->toBeGreaterThan(0);
});

test('finalizeEvaluation blocks transition if there are rejected documents', function () {
    $this->withoutExceptionHandling();
    Mail::fake();

    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'eval_test2@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test2@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-02',
    ]);

    $docType = DocumentType::firstOrCreate([
        'code' => 'TEST_TYPE',
        'name' => 'Test Type',
    ]);

    $field = DocumentField::firstOrCreate([
        'code' => 'TEST_01',
    ], [
        'name' => 'Test Document',
        'input_type' => 'file',
        'document_type_id' => $docType->id,
    ]);

    $userDoc = UserDocument::create([
        'user_id' => $applicant->id,
        'document_field_id' => $field->id,
        'file_path' => 'dummy.pdf',
    ]);

    $appDoc = ApplicationDocument::create([
        'application_id' => $application->id,
        'document_field_id' => $field->id,
        'user_document_id' => $userDoc->id,
        'status' => 'rejected',
    ]);

    $status = ApplicationStatus::firstOrCreate(['name' => 'Under Evaluation']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
    ]);

    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($evaluator)
        ->post(route('admin.hcd.applications.finalize_evaluation', $application->id), [
            'evaluations' => [
                [
                    'id' => $appDoc->id,
                    'status' => 'rejected',
                    'remarks' => 'rejected remarks',
                ]
            ]
        ]);

    // Check JSON response for rejection action
    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
        'action' => 'rejection_sent',
    ]);
});

test('resubmitAll blocks uploads if application status is not For Update', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test3@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-03',
    ]);

    $status = ApplicationStatus::firstOrCreate(['name' => 'Under Evaluation']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
    ]);

    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->post(route('track.resubmit.all'), [
            'tracking_number' => $application->tracking_number,
            'files' => [],
        ]);

    $response->assertRedirect();
    $response->assertSessionHas('error', 'Invalid action. You can only resubmit documents if your application status is "For Update".');
});

test('submitReupload blocks uploads if application status is not For Update', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test4@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-04',
    ]);

    $status = ApplicationStatus::firstOrCreate(['name' => 'Under Evaluation']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
    ]);

    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($applicant)
        ->post(route('applicant.renewal.reupload.store'), [
            'application_id' => $application->id,
            'files' => [],
        ]);

    $response->assertRedirect();
    $response->assertSessionHas('resubmit_error', 'Invalid action. You can only resubmit documents if your application status is "For Update".');
});

test('verifier can upload and view scanned certificate', function () {
    $this->withoutExceptionHandling();
    Mail::fake();
    \Illuminate\Support\Facades\Storage::fake('local');

    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $verifierAdminRole = AdminRole::firstOrCreate(['name' => 'Verifier']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $verifier = User::forceCreate([
        'email' => 'verifier_test@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $verifier->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Verifier',
        'position' => 'Verifier',
        'admin_role_id' => $verifierAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test5@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-05',
    ]);

    $status = ApplicationStatus::firstOrCreate(['name' => 'Approved']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
    ]);

    $accreditation = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => 'FATPRO-TEST-05',
        'date_of_accreditation' => now()->format('Y-m-d'),
        'validity_date' => now()->addYears(2)->format('Y-m-d'),
        'status' => 'active',
    ]);

    // Mock PDF file upload
    $file = \Illuminate\Http\UploadedFile::fake()->create('scanned_certificate.pdf', 100, 'application/pdf');

    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($verifier)
        ->post(route('admin.hcd.accreditations.upload_scanned', $accreditation->id), [
            'scanned_certificate' => $file,
        ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $accreditation->refresh();
    expect($accreditation->scanned_certificate)->not->toBeNull();
    expect(\Illuminate\Support\Facades\Storage::disk('local')->exists($accreditation->scanned_certificate))->toBeTrue();

    // View scanned certificate
    $viewResponse = $this->actingAs($verifier)
        ->get(route('admin.hcd.accreditations.view_scanned', $accreditation->id));

    $viewResponse->assertStatus(200);
    $viewResponse->assertHeader('Content-Type', 'application/pdf');

    // Replace: the new file takes over and the old one is deleted, so files
    // never pile up. The applicant is not emailed again.
    $disk      = \Illuminate\Support\Facades\Storage::disk('local');
    $oldPath   = $accreditation->scanned_certificate;
    $fileCount = count($disk->allFiles());
    $readyMails = fn () => Mail::queued(\App\Mail\ApplicationNoticeEmail::class)->count() + Mail::sent(\App\Mail\ApplicationNoticeEmail::class)->count();
    $mailsBefore = $readyMails();

    $this->actingAs($verifier)
        ->post(route('admin.hcd.accreditations.upload_scanned', $accreditation->id), [
            'scanned_certificate' => \Illuminate\Http\UploadedFile::fake()->create('corrected.pdf', 100, 'application/pdf'),
        ])
        ->assertSessionHas('success', 'Scanned certificate replaced. The old file has been deleted.');

    $accreditation->refresh();
    expect($accreditation->scanned_certificate)->not->toBe($oldPath)
        ->and($disk->exists($accreditation->scanned_certificate))->toBeTrue()
        ->and($disk->exists($oldPath))->toBeFalse()
        ->and(count($disk->allFiles()))->toBe($fileCount)
        ->and($readyMails())->toBe($mailsBefore)
        ->and(ApplicationStatusLog::where('application_id', $application->id)->latest('id')->value('remarks'))->toBe('Scanned certificate replaced.');

    // A failed save keeps the current file and leaves nothing new behind.
    $current = $accreditation->scanned_certificate;
    \App\Models\Accreditation::saving(fn () => throw new RuntimeException('Save failed.'));
    $this->actingAs($verifier)
        ->post(route('admin.hcd.accreditations.upload_scanned', $accreditation->id), [
            'scanned_certificate' => \Illuminate\Http\UploadedFile::fake()->create('again.pdf', 100, 'application/pdf'),
        ])
        ->assertSessionHas('error', 'The upload failed, so the current file was kept. Please try again.');
    expect($accreditation->fresh()->scanned_certificate)->toBe($current)
        ->and($disk->exists($current))->toBeTrue()
        ->and(count($disk->allFiles()))->toBe($fileCount);
});

test('the FATPro certificate PDF is a front and a back, with the renewal wording for a renewal or reinstatement', function () {
    $verifier = User::forceCreate([
        'email' => 'cert_verifier@example.com', 'password' => bcrypt('password'),
        'role_id' => Role::firstOrCreate(['name' => 'Admin'])->id, 'profile_type' => 'Individual',
    ]);
    AdminProfile::create([
        'user_id' => $verifier->id, 'division_id' => Division::firstOrCreate(['name' => 'HCD'])->id,
        'first_name' => 'Test', 'last_name' => 'Verifier', 'position' => 'Verifier',
        'admin_role_id' => AdminRole::firstOrCreate(['name' => 'Verifier'])->id,
    ]);
    $applicant = User::forceCreate([
        'email' => 'cert_fatpro@example.com', 'password' => bcrypt('password'),
        'role_id' => Role::firstOrCreate(['name' => 'Applicant'])->id, 'profile_type' => 'Organization',
    ]);

    // The view's backPage for each download.
    $backPages = [];
    \Illuminate\Support\Facades\View::composer('admin.accreditation_certificate', function ($view) use (&$backPages) {
        $backPages[] = $view->getData()['backPage'] ?? null;
    });

    foreach (['new', 'renewal', 'reinstatement'] as $i => $type) {
        $application = Application::create([
            'user_id' => $applicant->id, 'accreditation_type_id' => $this->fatproTypeId,
            'application_type' => $type, 'tracking_number' => 'ARMS-CERT-0' . $i,
        ]);
        $accreditation = \App\Models\Accreditation::create([
            'user_id' => $applicant->id, 'application_id' => $application->id,
            'accreditation_type_id' => $this->fatproTypeId, 'accreditation_number' => '235-250104-000' . $i,
            'date_of_accreditation' => '2025-01-04', 'validity_date' => '2028-01-04', 'status' => 'active',
        ]);

        $pdf = $this->actingAs($verifier)->get(route('admin.hcd.accreditations.certificate', $accreditation))
            ->assertOk()->assertHeader('content-type', 'application/pdf')
            ->getContent();
        expect(preg_match_all('#/Type ?/Page(?!s)#', $pdf))->toBe(2);
    }
    expect($backPages)->toBe(['new', 'renewal', 'renewal']);

    $render = fn (?string $backPage) => view('admin.accreditation_certificate', [
        'accreditation' => $accreditation, 'fatproName' => 'Philippine Red Cross',
        'executiveDirector' => 'JOSE MARIA S. BATINO', 'backPage' => $backPage,
    ])->render();

    expect($render('new'))
        ->toContain('CERTIFICATE OF ACCREDITATION')->toContain('No. 235-250104-0002')
        ->toContain('Valid until: January 4, 2028')->toContain('Given this 4<sup>th</sup> day of January 2025')
        ->toContain('CONFORME:')->toContain('Supervising Occupational Health Officer')->toContain('Chief, Health Control Division')
        ->toContain('certifies that <strong>Philippine Red Cross</strong> has satisfactorily complied with all the requirements for the accreditation as First Aid Training Provider (FATPro)');
    expect($render('renewal'))
        ->toContain('all the requirements for the renewal of accreditation as First Aid Training Provider (FATPro)');
    expect($render(null))->not->toContain('CONFORME:')->not->toContain('CERTIFICATION');

    // The back's two signatories: typed in the pop-up, blank when not.
    $signatories = [];
    \Illuminate\Support\Facades\View::composer('admin.accreditation_certificate', function ($view) use (&$signatories) {
        $signatories = \Illuminate\Support\Arr::only($view->getData(), ['hcdSupervisor', 'hcdChief']);
    });
    $this->actingAs($verifier)->get(route('admin.hcd.accreditations.certificate', [
        $accreditation, 'executive_director' => 'JOSE MARIA S. BATINO', 'hcd_supervisor' => ' Ana Santos, RN ', 'hcd_chief' => 'Pedro Reyes, MD',
    ]))->assertOk();
    expect($signatories)->toBe(['hcdSupervisor' => 'Ana Santos, RN', 'hcdChief' => 'Pedro Reyes, MD']);
    expect(view('admin.accreditation_certificate', [
        'accreditation' => $accreditation, 'fatproName' => 'Philippine Red Cross', 'executiveDirector' => 'X',
        'backPage' => 'new', 'hcdSupervisor' => 'Ana Santos, RN', 'hcdChief' => 'Pedro Reyes, MD',
    ])->render())
        ->toContain('<div class="cert-hcd-name">Ana Santos, RN</div>')
        ->toContain('<div class="cert-hcd-name">Pedro Reyes, MD</div>');

    $this->actingAs($verifier)->get(route('admin.hcd.accreditations.certificate', $accreditation))->assertOk();
    expect($signatories)->toBe(['hcdSupervisor' => '', 'hcdChief' => '']);
});

test('approve/reject buttons are hidden and remarks are readonly when status is rejected or returned', function () {
    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'eval_test3@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test6@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-06',
    ]);

    $docType = DocumentType::firstOrCreate([
        'code' => 'TEST_TYPE',
        'name' => 'Test Type',
    ]);

    $field = DocumentField::firstOrCreate([
        'code' => 'TEST_01',
    ], [
        'name' => 'Test Document',
        'input_type' => 'file',
        'document_type_id' => $docType->id,
    ]);

    $userDoc = UserDocument::create([
        'user_id' => $applicant->id,
        'document_field_id' => $field->id,
        'file_path' => 'dummy.pdf',
    ]);

    $appDoc = ApplicationDocument::create([
        'application_id' => $application->id,
        'document_field_id' => $field->id,
        'user_document_id' => $userDoc->id,
        'status' => 'rejected',
        'remarks' => 'Some remarks here',
    ]);

    // Move application status to For Update
    $status = ApplicationStatus::firstOrCreate(['name' => 'For Update']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
    ]);

    $response = $this->actingAs($evaluator)
        ->get(route('admin.hcd.applications.show', $application->id));

    $response->assertStatus(200);

    $html = $response->getContent();
    expect($html)->not->toContain('onclick="evaluateItem(' . $appDoc->id . ', \'approved\')"');
    expect($html)->not->toContain('onclick="evaluateItem(' . $appDoc->id . ', \'rejected\')"');
    expect($html)->toContain('id="remarks-' . $appDoc->id . '"');
    expect($html)->toContain('readonly');
});

test('applicant track and renewal pages display original statuses like "Requires Resubmission" and "Rejected" for rejected or returned items', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test_badges@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $newApplication = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS2026-TB0001',
    ]);

    $renewalApplication = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'renewal',
        'tracking_number' => 'ARMS2026-TB0002',
    ]);

    $docType = DocumentType::firstOrCreate([
        'code' => 'TEST_TYPE_BADGES',
        'name' => 'Test Type Badges',
    ]);

    $field = DocumentField::firstOrCreate([
        'code' => 'TEST_BADGE_01',
    ], [
        'name' => 'Test Badge Document',
        'input_type' => 'file',
        'document_type_id' => $docType->id,
    ]);

    $userDoc = UserDocument::create([
        'user_id' => $applicant->id,
        'document_field_id' => $field->id,
        'file_path' => 'dummy.pdf',
    ]);

    $appDocNew = ApplicationDocument::create([
        'application_id' => $newApplication->id,
        'document_field_id' => $field->id,
        'user_document_id' => $userDoc->id,
        'status' => 'rejected',
        'remarks' => 'Requires re-upload remarks',
    ]);

    $appDocRen = ApplicationDocument::create([
        'application_id' => $renewalApplication->id,
        'document_field_id' => $field->id,
        'user_document_id' => $userDoc->id,
        'status' => 'rejected',
        'remarks' => 'Requires re-upload remarks',
    ]);

    // Set status to For Update
    $status = ApplicationStatus::firstOrCreate(['name' => 'For Update']);
    ApplicationStatusLog::create([
        'application_id' => $newApplication->id,
        'status_id' => $status->id,
    ]);
    ApplicationStatusLog::create([
        'application_id' => $renewalApplication->id,
        'status_id' => $status->id,
    ]);

    // 1. Check public tracking page
    $trackResponse = $this->get(route('track', ['tracking_number' => $newApplication->tracking_number]));
    $trackResponse->assertStatus(200);
    $trackHtml = $trackResponse->getContent();
    expect($trackHtml)->toContain('Requires Resubmission');
    expect($trackHtml)->not->toContain('Awaiting Re-upload');

    // 2. Check applicant renewal page
    $renewalResponse = $this->actingAs($applicant)
        ->get(route('applicant.renewal.index'));
    $renewalResponse->assertStatus(200);
    $renewalHtml = $renewalResponse->getContent();
    expect($renewalHtml)->toContain('Rejected');
    expect($renewalHtml)->not->toContain('Awaiting Re-upload');
});

test('pending interview table displays "Pending" status label', function () {
    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'evaluator_test_tbl@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Evaluator',
        'position' => 'Evaluator',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test_tbl@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-TBL',
    ]);

    $status = ApplicationStatus::firstOrCreate(['name' => 'Scheduled for Interview']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
    ]);

    $response = $this->actingAs($evaluator)
        ->get(route('admin.hcd.interviews.pending'));

    $response->assertStatus(200);
    $html = $response->getContent();
    expect($html)->toContain('Pending');
    expect($html)->not->toContain('Scheduled for Interview');
});

test('finalizeEvaluation preserves already approved items and does not reset them to pending', function () {
    $this->withoutExceptionHandling();
    Mail::fake();

    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'eval_test_safeguard@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test_safeguard@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-SAFEGUARD',
    ]);

    $docType = DocumentType::firstOrCreate([
        'code' => 'TEST_TYPE',
        'name' => 'Test Type',
    ]);

    $field1 = DocumentField::firstOrCreate([
        'code' => 'TEST_01',
    ], [
        'name' => 'Test Document 1',
        'input_type' => 'file',
        'document_type_id' => $docType->id,
    ]);

    $field2 = DocumentField::firstOrCreate([
        'code' => 'TEST_02',
    ], [
        'name' => 'Test Document 2',
        'input_type' => 'file',
        'document_type_id' => $docType->id,
    ]);

    $userDoc1 = UserDocument::create([
        'user_id' => $applicant->id,
        'document_field_id' => $field1->id,
        'file_path' => 'dummy1.pdf',
    ]);

    $userDoc2 = UserDocument::create([
        'user_id' => $applicant->id,
        'document_field_id' => $field2->id,
        'file_path' => 'dummy2.pdf',
    ]);

    // doc1 is already approved
    $appDoc1 = ApplicationDocument::create([
        'application_id' => $application->id,
        'document_field_id' => $field1->id,
        'user_document_id' => $userDoc1->id,
        'status' => 'approved',
    ]);

    // doc2 is rejected
    $appDoc2 = ApplicationDocument::create([
        'application_id' => $application->id,
        'document_field_id' => $field2->id,
        'user_document_id' => $userDoc2->id,
        'status' => 'rejected',
    ]);

    $status = ApplicationStatus::firstOrCreate(['name' => 'Under Evaluation']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
    ]);

    // Call finalize_evaluation. In the payload, appDoc1 is sent as 'pending'
    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($evaluator)
        ->post(route('admin.hcd.applications.finalize_evaluation', $application->id), [
            'evaluations' => [
                [
                    'id' => $appDoc1->id,
                    'status' => 'pending',
                ],
                [
                    'id' => $appDoc2->id,
                    'status' => 'rejected',
                    'remarks' => 'Needs update',
                ]
            ]
        ]);

    $response->assertStatus(200);
    
    // Assert appDoc1 stayed approved
    $appDoc1->refresh();
    expect($appDoc1->status)->toBe('approved');

    // Assert appDoc2 stayed rejected
    $appDoc2->refresh();
    expect($appDoc2->status)->toBe('rejected');
});

test('approved application hides documents and credentials if there is a pending renewal', function () {
    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'eval_test_pending_ren@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test_pending_ren@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    // Active approved application
    $approvedApp = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-APPROVED-01',
    ]);

    $approvedStatus = ApplicationStatus::firstOrCreate(['name' => 'Approved']);
    ApplicationStatusLog::create([
        'application_id' => $approvedApp->id,
        'status_id' => $approvedStatus->id,
    ]);

    // Link it to an active accreditation
    \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $approvedApp->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => 'FATPRO-APPROVED-01',
        'date_of_accreditation' => now()->format('Y-m-d'),
        'validity_date' => now()->addYears(2)->format('Y-m-d'),
        'status' => 'active',
    ]);

    // Pending renewal application
    $renewalApp = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'renewal',
        'tracking_number' => 'ARMS-TEST-RENEWAL-01',
    ]);

    $underEvalStatus = ApplicationStatus::firstOrCreate(['name' => 'Under Evaluation']);
    ApplicationStatusLog::create([
        'application_id' => $renewalApp->id,
        'status_id' => $underEvalStatus->id,
    ]);

    $response = $this->actingAs($evaluator)
        ->get(route('admin.hcd.applications.show', $approvedApp->id));

    $response->assertStatus(200);
    $html = $response->getContent();

    expect($html)->toContain('Currently Applying for Renewal');
    expect($html)->not->toContain('Submitted Documents</h5>');
    expect($html)->not->toContain('Instructor Credentials</h5>');
});

test('applicant instructor list hides instructors still pending evaluation', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test_dedup@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    // Instructor from the active accreditation — already evaluated
    $approvedInstructor = \App\Models\Instructor::create([
        'user_id' => $applicant->id,
        'first_name' => 'John',
        'last_name' => 'Doe',
        'status' => 'approved',
    ]);

    // Clone created by submitting a renewal — higher id, still awaiting evaluation
    \App\Models\Instructor::create([
        'user_id' => $applicant->id,
        'first_name' => 'John',
        'last_name' => 'Doe',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($applicant)
        ->get(route('applicant.instructors.index'));

    $response->assertStatus(200);

    // Retrieve the view data
    $instructors = $response->viewData('instructors');

    // The in-flight renewal copy must not surface here even though it is newer —
    // this list shows the FATPro's accredited instructors, not an application
    // that is still under review.
    expect($instructors->count())->toBe(1);
    expect($instructors->first()->id)->toBe($approvedInstructor->id);
    expect($instructors->first()->status)->toBe('approved');
});

test('applicant instructor list hides instructors whose credentials are still pending', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test_pending_cred@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    // Service agreement is approved, but a credential is still awaiting evaluation.
    $instructor = \App\Models\Instructor::create([
        'user_id' => $applicant->id,
        'first_name' => 'Jane',
        'last_name' => 'Roe',
        'status' => 'approved',
    ]);

    \App\Models\InstructorCredential::create([
        'instructor_id' => $instructor->id,
        'type' => 'certificate',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($applicant)
        ->get(route('applicant.instructors.index'));

    $response->assertStatus(200);

    expect($response->viewData('instructors')->count())->toBe(0);
});

test('accreditation number middle part updates to current date on renewal', function () {
    $this->withoutExceptionHandling();
    Mail::fake();

    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $verifierAdminRole = AdminRole::firstOrCreate(['name' => 'Verifier']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $verifier = User::forceCreate([
        'email' => 'eval_test_renewal_num@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $verifier->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Verifier',
        'position' => 'Verifier',
        'admin_role_id' => $verifierAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test_renewal_num@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    // Create a previous application
    $prevApplication = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-PREV',
    ]);

    // 1. Create a previous active accreditation for the user linked to prevApplication
    $prevAccreditation = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $prevApplication->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-240101-048',
        'date_of_accreditation' => '2024-01-01',
        'validity_date' => '2027-01-01',
        'status' => 'active',
    ]);

    // 2. Create a renewal application
    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'renewal',
        'tracking_number' => 'ARMS-TEST-REN-NUM',
    ]);

    // Set status to Payment Verification
    $status = ApplicationStatus::firstOrCreate(['name' => 'Payment Verification']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
    ]);

    // Create payment record
    $payment = \App\Models\ApplicationPayment::create([
        'application_id' => $application->id,
        'proof_of_payment' => 'dummy_payment.pdf',
        'proof_of_payment_status' => 'pending',
    ]);

    // Mock PDF file upload
    $file = \Illuminate\Http\UploadedFile::fake()->create('signed_recommendation.pdf', 100, 'application/pdf');

    // Submit payment evaluation approving the payment
    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($verifier)
        ->post(route('admin.hcd.applications.evaluate_payment', $application->id), [
            'signed_recommendation_letter' => $file,
            'proof_of_payment_status' => 'approved',
            'proof_of_payment_remarks' => 'Looks good',
        ]);

    $response->assertRedirect();

    // Verify the old accreditation is expired and has kept its number
    $prevAccreditation->refresh();
    expect($prevAccreditation->status)->toBe('expired');
    expect($prevAccreditation->accreditation_number)->toBe('235-240101-048');

    // Verify a new accreditation record was created with the updated middle part and correct suffix
    $newAccreditation = \App\Models\Accreditation::where('application_id', $application->id)->first();
    expect($newAccreditation)->not->toBeNull();
    $expectedDatePrefix = now()->format('ymd');
    expect($newAccreditation->accreditation_number)->toBe("235-{$expectedDatePrefix}-048");
    expect($newAccreditation->status)->toBe('active');

    // Clean up mock file
    $payment->refresh();
    if ($payment->signed_recommendation_letter && \Illuminate\Support\Facades\Storage::disk('local')->exists($payment->signed_recommendation_letter)) {
        \Illuminate\Support\Facades\Storage::disk('local')->delete($payment->signed_recommendation_letter);
    }
});

test('optional documents not uploaded in renewal are not created and thus hidden from admin show page', function () {
    $this->withoutExceptionHandling();
    Mail::fake();

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test_opt_docs@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    // Create organization profile
    \App\Models\OrganizationProfile::create([
        'user_id' => $applicant->id,
        'name' => 'Test Organization',
        'address' => 'Test Address',
        'email' => 'app_test_opt_docs@example.com',
        'head_name' => 'Head Name',
        'designation' => 'Director',
    ]);

    // Create previous application
    $prevApplication = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-OPT-PREV',
    ]);

    // Create previous active accreditation
    \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $prevApplication->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-240101-048',
        'date_of_accreditation' => '2024-01-01',
        'validity_date' => '2027-01-01',
        'status' => 'active',
    ]);

    // Seed document fields: one optional (TRAIN_02) and one required (LEGAL_01)
    $optField = DocumentField::where('code', 'TRAIN_02')->first();
    $reqField = DocumentField::where('code', 'LEGAL_01')->first();

    // Let's seed UserDocument for ALL document fields for the user
    $documentFields = DocumentField::all();
    foreach ($documentFields as $field) {
        $val = null;
        $filePath = null;
        if ($field->input_type === 'file') {
            $filePath = "dummy_files/test_document_{$field->code}.pdf";
        } elseif ($field->input_type === 'date') {
            $val = '2026-01-01';
        } else {
            $val = 'test value';
        }

        UserDocument::create([
            'user_id' => $applicant->id,
            'document_field_id' => $field->id,
            'file_path' => $filePath,
            'value' => $val,
        ]);
    }



    $file = \Illuminate\Http\UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf');

    // Post to renewal store without submitting the optional document
    $response = $this->actingAs($applicant)
        ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->post(route('applicant.renewal.store'), [
            'application_type' => 'renewal',
            'org_name' => 'Test Organization',
            'org_address' => 'Test Address',
            'head_name' => 'Head Name',
            'head_sex' => 'Female',
            'org_email' => 'app_test_opt_docs@example.com',
            'rep_full_name' => 'Rep Full Name',
            'rep_sex' => 'Male',
            'rep_position' => 'Rep Position',
            'rep_contact_number' => '09171234567',
            'rep_email' => 'rep@example.com',
            'documents' => [
                'LEGAL_02_TYPE' => 'DTI',
            ],
            'instructors' => [
                [
                    'first_name' => 'John',
                    'last_name' => 'Doe',
                    'sex' => 'Male',
                    'service_agreement' => $file,
                    'cv' => $file,
                    'credentials' => [
                        'EMS' => [
                            'number' => 'EMS-123',
                            'issued_date' => '2026-01-01',
                            'validity_date' => '2028-01-01',
                            'pdf' => $file,
                        ],
                        'TM1' => [
                            'number' => 'TM1-123',
                            'issued_date' => '2026-01-01',
                            'validity_date' => '2028-01-01',
                            'pdf' => $file,
                        ],
                        'NTTC' => [
                            'number' => 'NTTC-123',
                            'issued_date' => '2026-01-01',
                            'validity_date' => '2028-01-01',
                            'pdf' => $file,
                        ],
                    ],
                ],
            ],
        ]);

    $response->assertRedirect();

    // Verify a new renewal application is created
    $renewalApp = Application::where('user_id', $applicant->id)->where('application_type', 'renewal')->first();
    expect($renewalApp)->not->toBeNull();

    // Verify ApplicationDocument for LEGAL_01 was created (copied because it's required)
    $reqAppDoc = ApplicationDocument::where('application_id', $renewalApp->id)
        ->where('document_field_id', $reqField->id)
        ->first();
    expect($reqAppDoc)->not->toBeNull();

    // Verify ApplicationDocument for TRAIN_02 was NOT created (optional and not uploaded)
    $optAppDoc = ApplicationDocument::where('application_id', $renewalApp->id)
        ->where('document_field_id', $optField->id)
        ->first();
    expect($optAppDoc)->toBeNull();
});

test('seeded FATPro applications carry only the FATPro checklist, not the Practitioner or Consultant one', function () {
    $fatproDocs = fn () => ApplicationDocument::whereHas('application', fn ($q) => $q->where('accreditation_type_id', $this->fatproTypeId));

    expect($fatproDocs()->count())->toBeGreaterThan(0)
        ->and($fatproDocs()->whereHas('documentField.documentType', fn ($q) => $q->where('accreditation_type_id', '!=', $this->fatproTypeId))->count())->toBe(0);

    // And so the evaluator's page shows only FATPro sections.
    $application = Application::where('accreditation_type_id', $this->fatproTypeId)->whereHas('documents')->firstOrFail();

    $this->actingAs(User::where('email', 'data@oshc.dole.gov.ph')->firstOrFail())
        ->get(route('admin.hcd.applications.show', $application))
        ->assertOk()
        ->assertSee('Legal Requirements to Operate Business')
        ->assertDontSee('Practitioner Documentary Requirements')
        ->assertDontSee('Consultant Documentary Requirements')
        ->assertDontSee('Practitioner Renewal Requirements')
        ->assertDontSee('Consultant Renewal Requirements');
});

test('a FATPro renewal ignores Practitioner and Consultant uploads', function () {
    Mail::fake();

    $applicant = User::forceCreate([
        'email' => 'app_renewal_scope@example.com',
        'password' => bcrypt('password'),
        'role_id' => Role::firstOrCreate(['name' => 'Applicant'])->id,
        'profile_type' => 'Organization',
    ]);

    \App\Models\OrganizationProfile::create([
        'user_id' => $applicant->id,
        'name' => 'Scope Test Organization',
        'address' => 'Test Address',
        'email' => 'app_renewal_scope@example.com',
        'head_name' => 'Head Name',
        'designation' => 'Director',
    ]);

    $previous = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-SCOPE-PREV',
    ]);

    \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $previous->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-240101-049',
        'date_of_accreditation' => '2024-01-01',
        'validity_date' => '2027-01-01',
        'status' => 'active',
    ]);

    // The FATPro's documents on file, so the required ones carry forward.
    foreach (DocumentField::whereHas('documentType', fn ($q) => $q->where('accreditation_type_id', $this->fatproTypeId))->get() as $field) {
        UserDocument::create([
            'user_id' => $applicant->id,
            'document_field_id' => $field->id,
            'file_path' => $field->input_type === 'file' ? "dummy_files/test_document_{$field->code}.pdf" : null,
            'value' => $field->input_type === 'file' ? null : ($field->input_type === 'date' ? '2026-01-01' : 'test value'),
        ]);
    }

    $file = \Illuminate\Http\UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf');
    $credential = fn (string $type) => ['number' => "{$type}-123", 'issued_date' => '2026-01-01', 'validity_date' => '2028-01-01', 'pdf' => $file];

    $this->actingAs($applicant)
        ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->post(route('applicant.renewal.store'), [
            'application_type' => 'renewal',
            'org_name' => 'Scope Test Organization',
            'org_address' => 'Test Address',
            'head_name' => 'Head Name',
            'head_sex' => 'Female',
            'org_email' => 'app_renewal_scope@example.com',
            'rep_full_name' => 'Rep Full Name',
            'rep_sex' => 'Male',
            'rep_position' => 'Rep Position',
            'rep_contact_number' => '09171234567',
            'rep_email' => 'rep@example.com',
            'documents' => [
                'LEGAL_02_TYPE' => 'DTI',
                // Another accreditation type's requirements.
                'PRAC_07' => $file,
                'CONS_R05' => $file,
            ],
            'instructors' => [[
                'first_name' => 'John',
                'last_name' => 'Doe',
                'sex' => 'Male',
                'service_agreement' => $file,
                'cv' => $file,
                'credentials' => ['EMS' => $credential('EMS'), 'TM1' => $credential('TM1'), 'NTTC' => $credential('NTTC')],
            ]],
        ])
        ->assertRedirect();

    $renewal = Application::where('user_id', $applicant->id)->where('application_type', 'renewal')->firstOrFail();
    $codes   = ApplicationDocument::where('application_id', $renewal->id)->with('documentField')->get()->pluck('documentField.code');

    expect($codes)->toContain('LEGAL_01')
        ->and($codes)->not->toContain('PRAC_07')
        ->and($codes)->not->toContain('CONS_R05');
});

test('ntc document evaluation auto-saves immediately without deleting file or sending mail', function () {
    $this->withoutExceptionHandling();
    Mail::fake();

    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Training Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'evaluator_ntc@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'NTC',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'applicant_ntc@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-01',
    ]);

    $accreditation = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-240101-049',
        'date_of_accreditation' => '2024-01-01',
        'validity_date' => '2027-01-01',
        'status' => 'active',
    ]);

    $trainingType = \App\Models\NtcTrainingType::first();
    $trainingMode = \App\Models\NtcTrainingMode::first();

    $ntcReport = \App\Models\NtcReport::create([
        'accreditation_id' => $accreditation->id,
        'ntc_training_type_id' => $trainingType->id,
        'ntc_training_mode_id' => $trainingMode->id,
        'training_start_date' => now()->addDays(15)->format('Y-m-d'),
        'training_end_date' => now()->addDays(18)->format('Y-m-d'),
        'status' => 'submitted',
    ]);

    $docType = \App\Models\NtcDocumentType::first();

    $document = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType->id,
        'file_path' => 'dummy_ntc.pdf',
        'original_filename' => 'test_ntc.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'pending',
    ]);

    // Send single document evaluate POST request
    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($evaluator)
        ->post(route('admin.hcd.reports.ntc.documents.evaluate', $document->id), [
            'status' => 'rejected',
            'remarks' => 'Incorrect form filled',
        ]);

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
        'status' => 'rejected',
        'remarks' => 'Incorrect form filled',
    ]);

    $document->refresh();
    expect($document->status)->toBe('rejected');
    expect($document->remarks)->toBe('Incorrect form filled');
    // Ensure the file was not deleted during auto-save
    expect($document->file_path)->toBe('dummy_ntc.pdf');

    // Verify email was not sent yet
    Mail::assertNothingSent();
});

test('ntc document evaluation buttons and remarks are visible when rejected but file exists, and hidden/readonly when file is deleted', function () {
    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Training Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'evaluator_ntc_ui@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'NTC UI',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'applicant_ntc_ui@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-UI-01',
    ]);

    $accreditation = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-240101-050',
        'date_of_accreditation' => '2024-01-01',
        'validity_date' => '2027-01-01',
        'status' => 'active',
    ]);

    $trainingType = \App\Models\NtcTrainingType::first();
    $trainingMode = \App\Models\NtcTrainingMode::first();

    $ntcReport = \App\Models\NtcReport::create([
        'accreditation_id' => $accreditation->id,
        'ntc_training_type_id' => $trainingType->id,
        'ntc_training_mode_id' => $trainingMode->id,
        'training_start_date' => now()->addDays(15)->format('Y-m-d'),
        'training_end_date' => now()->addDays(18)->format('Y-m-d'),
        'status' => 'submitted',
    ]);

    $docType = \App\Models\NtcDocumentType::first();

    // Document 1: status is rejected but file exists
    $document1 = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType->id,
        'file_path' => 'dummy_ntc1.pdf',
        'original_filename' => 'test_ntc1.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'rejected',
    ]);

    // Document 2: status is rejected and file path is null (rejection finalized)
    $document2 = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType->id,
        'file_path' => null,
        'original_filename' => 'test_ntc2.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'rejected',
    ]);

    $response = $this->actingAs($evaluator)
        ->get(route('admin.hcd.reports.ntc.show', $ntcReport->id));

    $response->assertStatus(200);
    $html = $response->getContent();

    // Document 1: should contain evaluate buttons and NOT contain readonly
    expect($html)->toContain('onclick="setNtcDocStatus(' . $document1->id . ', \'approved\')"');
    expect($html)->toContain('id="ntc-remarks-' . $document1->id . '"');
    $doc1RemarksBlock = substr($html, strpos($html, 'id="ntc-remarks-' . $document1->id . '"'), 300);
    expect($doc1RemarksBlock)->not->toContain('readonly');

    // Document 2: should NOT contain evaluate buttons, should contain "Awaiting re-upload", and remarks should be readonly
    expect($html)->not->toContain('onclick="setNtcDocStatus(' . $document2->id . ', \'approved\')"');
    expect($html)->toContain('Awaiting re-upload from FATPro');
    $doc2RemarksBlock = substr($html, strpos($html, 'id="ntc-remarks-' . $document2->id . '"'), 300);
    expect($doc2RemarksBlock)->toContain('readonly');
});

test('admin ntc show page displays Re-uploaded — Awaiting Review for returned documents', function () {
    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Training Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'evaluator_ntc_returned@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'NTC Returned',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'applicant_ntc_returned@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-RET-01',
    ]);

    $accreditation = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-240101-999',
        'date_of_accreditation' => '2024-01-01',
        'validity_date' => '2027-01-01',
        'status' => 'active',
    ]);

    $trainingType = \App\Models\NtcTrainingType::first();
    $trainingMode = \App\Models\NtcTrainingMode::first();

    $ntcReport = \App\Models\NtcReport::create([
        'accreditation_id' => $accreditation->id,
        'ntc_training_type_id' => $trainingType->id,
        'ntc_training_mode_id' => $trainingMode->id,
        'training_start_date' => now()->addDays(15)->format('Y-m-d'),
        'training_end_date' => now()->addDays(18)->format('Y-m-d'),
        'status' => 'submitted',
    ]);

    $docType = \App\Models\NtcDocumentType::first();

    // Document: status is returned (re-uploaded by applicant)
    $document = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType->id,
        'file_path' => 'dummy_ntc_returned.pdf',
        'original_filename' => 'test_ntc_returned.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'returned',
    ]);

    // Request NTC show page as evaluator
    $response = $this->actingAs($evaluator)
        ->get(route('admin.hcd.reports.ntc.show', $ntcReport->id));

    $response->assertStatus(200);
    $html = $response->getContent();

    // The document badge label should be "Re-uploaded — Awaiting Review"
    expect($html)->toContain('Re-uploaded — Awaiting Review');
    expect($html)->not->toContain('Awaiting Re-upload'); // since the file is present and status is returned
});

test('applicant portal ntc view hides rejection status and form early if file still exists', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'applicant_ntc_portal@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-PORTAL-01',
    ]);

    $accreditation = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-240101-051',
        'date_of_accreditation' => '2024-01-01',
        'validity_date' => '2027-01-01',
        'status' => 'active',
    ]);

    $trainingType = \App\Models\NtcTrainingType::first();
    $trainingMode = \App\Models\NtcTrainingMode::first();

    $ntcReport = \App\Models\NtcReport::create([
        'accreditation_id' => $accreditation->id,
        'ntc_training_type_id' => $trainingType->id,
        'ntc_training_mode_id' => $trainingMode->id,
        'training_start_date' => now()->addDays(15)->format('Y-m-d'),
        'training_end_date' => now()->addDays(18)->format('Y-m-d'),
        'status' => 'submitted',
    ]);

    $docType = \App\Models\NtcDocumentType::first();

    // Document 1: status is rejected but file still exists (not finalized by admin)
    $document1 = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType->id,
        'file_path' => 'dummy_ntc1.pdf',
        'original_filename' => 'test_ntc1.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'rejected',
    ]);

    // Document 2: status is rejected and file path is null (finalized rejection)
    $document2 = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType->id,
        'file_path' => null,
        'original_filename' => 'test_ntc2.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'rejected',
    ]);

    $response = $this->actingAs($applicant)
        ->get(route('applicant.ntc.index'));

    $response->assertStatus(200);
    $html = $response->getContent();

    // The NTC report status should show "Requires Re-submission" because document 2 has NO file (finalized rejection)
    expect($html)->toContain('Requires Re-submission');

    // Document 1: status is rejected but file path is NOT null. So it should show "Under Review" instead of "Rejected"
    expect($html)->toContain('Under Review');
    expect($html)->not->toContain('name="files[' . $document1->id . ']"');

    // Document 2: status is rejected and file path IS null. So it should show "Rejected" and render the re-upload form
    expect($html)->toContain('Rejected');
    expect($html)->toContain('action="' . route('applicant.ntc.reupload_batch', $ntcReport->id) . '"');
    expect($html)->toContain('name="files[' . $document2->id . ']"');
});

test('applicant portal ntc report does not show Action Required or Requires Re-submission if all rejections are not finalized', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'applicant_ntc_portal2@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-PORTAL-02',
    ]);

    $accreditation = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-240101-052',
        'date_of_accreditation' => '2024-01-01',
        'validity_date' => '2027-01-01',
        'status' => 'active',
    ]);

    $trainingType = \App\Models\NtcTrainingType::first();
    $trainingMode = \App\Models\NtcTrainingMode::first();

    $ntcReport = \App\Models\NtcReport::create([
        'accreditation_id' => $accreditation->id,
        'ntc_training_type_id' => $trainingType->id,
        'ntc_training_mode_id' => $trainingMode->id,
        'training_start_date' => now()->addDays(15)->format('Y-m-d'),
        'training_end_date' => now()->addDays(18)->format('Y-m-d'),
        'status' => 'submitted',
    ]);

    $docType = \App\Models\NtcDocumentType::first();

    // Document: status is rejected but file still exists
    $document = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType->id,
        'file_path' => 'dummy_ntc1.pdf',
        'original_filename' => 'test_ntc1.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'rejected',
    ]);

    $response = $this->actingAs($applicant)
        ->get(route('applicant.ntc.index'));

    $response->assertStatus(200);
    $html = $response->getContent();

    // The NTC report status should show "Submitted" and NOT "Requires Re-submission"
    expect($html)->toContain('Submitted');
    expect($html)->not->toContain('Requires Re-submission');
    expect($html)->not->toContain('Action Required');
});

test('applicant with ongoing renewal or reinstatement cannot access ntc page or store ntc', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'applicant_ntc_block@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    // Create an ongoing renewal application
    $renewalApp = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'renewal',
        'tracking_number' => 'ARMS-NTC-REN-01',
    ]);

    $submittedStatus = ApplicationStatus::firstOrCreate(['name' => 'Submitted']);
    ApplicationStatusLog::create([
        'application_id' => $renewalApp->id,
        'status_id' => $submittedStatus->id,
    ]);

    // Try to access NTC index page - should be redirected to dashboard with error
    $response = $this->actingAs($applicant)
        ->get(route('applicant.ntc.index'));

    $response->assertRedirect(route('applicant.dashboard'));
    $response->assertSessionHas('error', 'You cannot access or submit a Submission report while you have an ongoing renewal or reinstatement application.');

    // Try to store NTC - should be redirected to dashboard with error
    $responsePost = $this->actingAs($applicant)
        ->post(route('applicant.ntc.store'), [
            'ntc_training_type_id' => 1,
            'ntc_training_mode_id' => 1,
            'venue' => 'OSHC Auditorium, Quezon City',
            'training_start_date' => now()->addDays(15)->format('Y-m-d'),
            'training_end_date' => now()->addDays(18)->format('Y-m-d'),
        ]);

    $responsePost->assertRedirect(route('applicant.dashboard'));
    $responsePost->assertSessionHas('error', 'You cannot submit a Submission report while you have an ongoing renewal or reinstatement application.');
});

test('applicant with revoked accreditation cannot access ntc page or store ntc', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'applicant_ntc_revoked@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    // Create application
    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-REVOKED-01',
    ]);

    // Create a revoked accreditation
    \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => 'FATPRO-REVOKED-01',
        'date_of_accreditation' => now()->subYear()->format('Y-m-d'),
        'validity_date' => now()->addYear()->format('Y-m-d'),
        'status' => 'revoked',
    ]);

    // Try to access NTC index page - should be redirected to dashboard with error
    $response = $this->actingAs($applicant)
        ->get(route('applicant.ntc.index'));

    $response->assertRedirect(route('applicant.dashboard'));
    $response->assertSessionHas('error', 'Your accreditation has been revoked. You cannot access or submit a Submission report.');

    // Try to store NTC - should be redirected to dashboard with error
    $responsePost = $this->actingAs($applicant)
        ->post(route('applicant.ntc.store'), [
            'ntc_training_type_id' => 1,
            'ntc_training_mode_id' => 1,
            'venue' => 'OSHC Auditorium, Quezon City',
            'training_start_date' => now()->addDays(15)->format('Y-m-d'),
            'training_end_date' => now()->addDays(18)->format('Y-m-d'),
        ]);

    $responsePost->assertRedirect(route('applicant.dashboard'));
    $responsePost->assertSessionHas('error', 'Your accreditation has been revoked. You cannot access or submit a Submission report.');
});

test('approve/reject buttons are hidden outside working hours', function () {
    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'eval_test_wh@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_test_wh@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-WH',
    ]);

    $docType = DocumentType::firstOrCreate([
        'code' => 'TEST_TYPE',
        'name' => 'Test Type',
    ]);

    $field = DocumentField::firstOrCreate([
        'code' => 'TEST_01',
    ], [
        'name' => 'Test Document',
        'input_type' => 'file',
        'document_type_id' => $docType->id,
    ]);

    $userDoc = UserDocument::create([
        'user_id' => $applicant->id,
        'document_field_id' => $field->id,
        'file_path' => 'dummy.pdf',
    ]);

    $appDoc = ApplicationDocument::create([
        'application_id' => $application->id,
        'document_field_id' => $field->id,
        'user_document_id' => $userDoc->id,
        'status' => 'pending',
    ]);

    // Move application status to Under Evaluation
    $status = ApplicationStatus::firstOrCreate(['name' => 'Under Evaluation']);
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id' => $status->id,
    ]);

    // Scenario 1: Inside Working Hours (e.g. Wednesday 10:00 AM)
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 7, 15, 10, 0, 0, 'Asia/Manila'));

    $response = $this->actingAs($evaluator)
        ->get(route('admin.hcd.applications.show', $application->id));

    $response->assertStatus(200);
    $html = $response->getContent();
    // Verify that pct-working-only elements do NOT have inline style display none
    expect($html)->toContain('class="doc-eval-actions pct-working-only"');
    expect($html)->not->toContain('class="doc-eval-actions pct-working-only" style="display: none !important;"');

    // Scenario 2: Outside Working Hours (e.g. Wednesday 6:00 PM)
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 7, 15, 18, 0, 0, 'Asia/Manila'));

    $response = $this->actingAs($evaluator)
        ->get(route('admin.hcd.applications.show', $application->id));

    $response->assertStatus(200);
    $html = $response->getContent();
    // Verify that pct-working-only elements DO have inline style display none
    expect($html)->toContain('class="doc-eval-actions pct-working-only" style="display: none !important;"');

    // Scenario 3: Weekend (e.g. Sunday 10:00 AM)
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 7, 19, 10, 0, 0, 'Asia/Manila'));

    $response = $this->actingAs($evaluator)
        ->get(route('admin.hcd.applications.show', $application->id));

    $response->assertStatus(200);
    $html = $response->getContent();
    expect($html)->toContain('class="doc-eval-actions pct-working-only" style="display: none !important;"');

    // Reset Carbon test time
    \Carbon\Carbon::setTestNow();
});

test('applicant can submit report of changes and evaluation status resets to pending and keeps old files for comparison', function () {
    $this->withoutExceptionHandling();
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Mail::fake();

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_changes@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-CHANGES-01',
    ]);

    $acc = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => 'ACC-12345',
        'date_of_accreditation' => now()->subDay()->format('Y-m-d'),
        'status' => 'active',
        'validity_date' => now()->addYear(),
    ]);

    $trainingType = \App\Models\NtcTrainingType::first();
    $trainingMode = \App\Models\NtcTrainingMode::first();

    $instructorPerson = \App\Models\InstructorPerson::create([
        'user_id' => $applicant->id,
        'first_name' => 'Rosa',
        'last_name' => 'Cruz',
    ]);

    $instructor = \App\Models\Instructor::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'instructor_person_id' => $instructorPerson->id,
        'first_name' => 'Rosa',
        'last_name' => 'Cruz',
        'cv_path' => 'dummy_files/cv.pdf',
        'cv_status' => 'approved',
        'status' => 'approved',
    ]);

    foreach (['EMS', 'TM1', 'NTTC'] as $credentialType) {
        \App\Models\InstructorCredential::create([
            'instructor_id' => $instructor->id,
            'type' => $credentialType,
            'number' => $credentialType . '-CHANGES-01',
            'validity_date' => now()->addYear()->format('Y-m-d'),
            'status' => 'approved',
        ]);
    }

    $ntcReport = \App\Models\NtcReport::create([
        'accreditation_id' => $acc->id,
        'ntc_training_type_id' => $trainingType->id,
        'ntc_training_mode_id' => $trainingMode->id,
        'training_start_date' => now()->addDays(15),
        'training_end_date' => now()->addDays(18),
        'status' => 'acknowledged',
    ]);

    $ntcReport->instructors()->sync([$instructorPerson->id]);

    $docType1 = \App\Models\NtcDocumentType::where('code', 'RTCMan')->first() ?? \App\Models\NtcDocumentType::first();
    $docType2 = \App\Models\NtcDocumentType::where('code', 'PROG')->first() ?? \App\Models\NtcDocumentType::first();

    // Create existing approved documents
    $oldFilePath1 = 'documents/old_rtcman.pdf';
    $oldFilePath2 = 'documents/old_prog.pdf';
    \Illuminate\Support\Facades\Storage::disk('local')->put($oldFilePath1, 'old rtcman content');
    \Illuminate\Support\Facades\Storage::disk('local')->put($oldFilePath2, 'old prog content');

    $doc1 = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType1->id,
        'file_path' => $oldFilePath1,
        'original_filename' => 'old_rtcman.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'approved',
    ]);

    $doc2 = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType2->id,
        'file_path' => $oldFilePath2,
        'original_filename' => 'old_prog.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'approved',
    ]);

    // Send Report of Changes request
    $newFileRtcman = \Illuminate\Http\UploadedFile::fake()->create('new_rtcman.pdf', 500);
    $newFileProg = \Illuminate\Http\UploadedFile::fake()->create('new_prog.pdf', 500);

    $response = $this->actingAs($applicant)
        ->post(route('applicant.ntc.report_changes', $ntcReport->id), [
            'ntc_training_type_id' => $trainingType->id,
            'ntc_training_mode_id' => $trainingMode->id,
            'venue' => 'Updated Venue / Zoom Link https://zoom.us/j/999888777',
            // EFA runs for a single day, so one date is the whole training.
            // The start and end dates are derived from it, not submitted.
            'training_dates' => [1 => [now()->addDays(20)->format('Y-m-d')]],
            'instructor_ids' => [$instructorPerson->id],
            'file_rtcman' => $newFileRtcman,
            'file_prog' => $newFileProg,
        ]);

    $response->assertRedirect(route('applicant.ntc.index'));
    
    // Assert status is now report_changes
    $ntcReport->refresh();
    expect($ntcReport->status)->toBe('report_changes');
    expect($ntcReport->training_start_date->format('Y-m-d'))->toBe(now()->addDays(20)->format('Y-m-d'));

    // Old files are kept for the evaluator to compare against until the
    // changes are acknowledged, not deleted on submission.
    \Illuminate\Support\Facades\Storage::disk('local')->assertExists($oldFilePath1);
    \Illuminate\Support\Facades\Storage::disk('local')->assertExists($oldFilePath2);

    // Assert documents reset to pending
    $doc1->refresh();
    $doc2->refresh();
    expect($doc1->previous_file_path)->toBe($oldFilePath1);
    expect($doc2->previous_file_path)->toBe($oldFilePath2);
    expect($doc1->status)->toBe('pending');
    expect($doc2->status)->toBe('pending');
    expect($doc1->file_path)->not->toBe($oldFilePath1);
    expect($doc2->file_path)->not->toBe($oldFilePath2);
});

test('applicant cannot submit report of changes if less than 3 working days remain', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Mail::fake();

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_changes_fail@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-CHANGES-FAIL',
    ]);

    $acc = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => 'ACC-54321',
        'date_of_accreditation' => now()->subDay()->format('Y-m-d'),
        'status' => 'active',
        'validity_date' => now()->addYear(),
    ]);

    $trainingType = \App\Models\NtcTrainingType::first();
    $trainingMode = \App\Models\NtcTrainingMode::first();

    // If training_start_date is 2 days from now, it is less than 3 working days
    $ntcReport = \App\Models\NtcReport::create([
        'accreditation_id' => $acc->id,
        'ntc_training_type_id' => $trainingType->id,
        'ntc_training_mode_id' => $trainingMode->id,
        'training_start_date' => now()->addDays(2),
        'training_end_date' => now()->addDays(5),
        'status' => 'acknowledged',
    ]);

    // Check helper
    expect($ntcReport->canSubmitReportChanges())->toBeFalse();

    // Test that the Report of Changes button is NOT visible in the HTML
    $response = $this->actingAs($applicant)->get(route('applicant.ntc.index'));
    $response->assertStatus(200);
    expect($response->getContent())->not->toContain('data-id="' . $ntcReport->id . '"');

    // Test that server side check rejects the request
    $newFileRtcman = \Illuminate\Http\UploadedFile::fake()->create('new_rtcman.pdf', 500);
    $newFileProg = \Illuminate\Http\UploadedFile::fake()->create('new_prog.pdf', 500);

    $response = $this->actingAs($applicant)
        ->from(route('applicant.ntc.index'))
        ->post(route('applicant.ntc.report_changes', $ntcReport->id), [
            'ntc_training_type_id' => $trainingType->id,
            'ntc_training_mode_id' => $trainingMode->id,
            'venue' => 'Updated Venue / Zoom Link',
            'training_start_date' => now()->addDays(15)->format('Y-m-d'),
            'training_end_date' => now()->addDays(18)->format('Y-m-d'),
            'file_rtcman' => $newFileRtcman,
            'file_prog' => $newFileProg,
        ]);

    $response->assertRedirect(route('applicant.ntc.index'));
    $response->assertSessionHasErrors('error');
    
    // Status must remain acknowledged
    $ntcReport->refresh();
    expect($ntcReport->status)->toBe('acknowledged');
});

test('applicant can submit report of changes if exactly or more than 3 working days remain', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Mail::fake();

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_changes_success@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-CHANGES-SUCCESS',
    ]);

    $acc = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => 'ACC-54322',
        'date_of_accreditation' => now()->subDay()->format('Y-m-d'),
        'status' => 'active',
        'validity_date' => now()->addYear(),
    ]);

    $trainingType = \App\Models\NtcTrainingType::first();
    $trainingMode = \App\Models\NtcTrainingMode::first();

    // 15 days is plenty of time (at least 3 working days)
    $ntcReport = \App\Models\NtcReport::create([
        'accreditation_id' => $acc->id,
        'ntc_training_type_id' => $trainingType->id,
        'ntc_training_mode_id' => $trainingMode->id,
        'training_start_date' => now()->addDays(15),
        'training_end_date' => now()->addDays(18),
        'status' => 'acknowledged',
    ]);

    // Check helper
    expect($ntcReport->canSubmitReportChanges())->toBeTrue();

    // Test that the Report of Changes button IS visible in the HTML
    $response = $this->actingAs($applicant)->get(route('applicant.ntc.index'));
    $response->assertStatus(200);
    expect($response->getContent())->toContain('data-id="' . $ntcReport->id . '"');
});

test('admin finalize evaluation sends acknowledgment email to applicant when all documents approved', function () {
    \Illuminate\Support\Facades\Mail::fake();

    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Training Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'evaluator_ntc_ack@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'NTC Ack',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'applicant_ntc_ack@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $application = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-NTC-ACK-01',
    ]);

    $accreditation = \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $application->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-240101-150',
        'date_of_accreditation' => '2024-01-01',
        'validity_date' => '2027-01-01',
        'status' => 'active',
    ]);

    $trainingType = \App\Models\NtcTrainingType::first();
    $trainingMode = \App\Models\NtcTrainingMode::first();

    $ntcReport = \App\Models\NtcReport::create([
        'accreditation_id' => $accreditation->id,
        'ntc_training_type_id' => $trainingType->id,
        'ntc_training_mode_id' => $trainingMode->id,
        'training_start_date' => now()->addDays(15)->format('Y-m-d'),
        'training_end_date' => now()->addDays(18)->format('Y-m-d'),
        'status' => 'submitted',
    ]);

    $docType = \App\Models\NtcDocumentType::first();

    $document = \App\Models\NtcDocument::create([
        'ntc_report_id' => $ntcReport->id,
        'ntc_document_type_id' => $docType->id,
        'file_path' => 'dummy_ntc.pdf',
        'original_filename' => 'test_ntc.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
        'status' => 'approved',
    ]);

    // Finalize evaluation with all approved
    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($evaluator)
        ->post(route('admin.hcd.reports.ntc.finalize_evaluation', $ntcReport->id), [
            'evaluations' => [
                [
                    'id' => $document->id,
                    'status' => 'approved',
                    'remarks' => '',
                ]
            ]
        ]);

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
        'ntc_acknowledged' => true,
    ]);

    $ntcReport->refresh();
    expect($ntcReport->status)->toBe('acknowledged');

    // Verify email was queued for the applicant. The mailable implements ShouldQueue
    // so the request does not block on SMTP — MailFake records it as queued, not sent.
    \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\NtcEvaluationEmail::class, function ($mail) use ($applicant, $ntcReport) {
        return $mail->hasTo($applicant->email) &&
               $mail->rejectedDocuments->isEmpty() &&
               $mail->ntcReport->id === $ntcReport->id;
    });
});







test('renewal application from an accredited FATPro skips the interview and proceeds to payment instead of taking the credential-update shortcut', function () {
    $this->withoutExceptionHandling();
    Mail::fake();

    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'eval_renewal_interview@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_renewal_interview@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    // The FATPro's original application and the accreditation it produced. This stays
    // 'active' for the whole time the renewal is under evaluation.
    $originalApplication = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-TEST-RENEW-ORIG',
    ]);

    \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $originalApplication->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-260101-001',
        'date_of_accreditation' => now()->subYears(3)->toDateString(),
        'validity_date' => now()->addMonth()->toDateString(),
        'status' => 'active',
    ]);

    // The renewal now under evaluation.
    $renewal = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'renewal',
        'tracking_number' => 'ARMS-TEST-RENEW-01',
    ]);

    $docType = DocumentType::firstOrCreate(['code' => 'TEST_TYPE'], ['name' => 'Test Type']);
    $field = DocumentField::firstOrCreate(['code' => 'TEST_RENEWAL_01'], [
        'name' => 'Test Renewal Document',
        'input_type' => 'file',
        'document_type_id' => $docType->id,
    ]);

    $userDoc = UserDocument::create([
        'user_id' => $applicant->id,
        'document_field_id' => $field->id,
        'file_path' => 'dummy.pdf',
    ]);

    $appDoc = ApplicationDocument::create([
        'application_id' => $renewal->id,
        'document_field_id' => $field->id,
        'user_document_id' => $userDoc->id,
        'status' => 'pending',
    ]);

    $underEvaluation = ApplicationStatus::firstOrCreate(['name' => 'Under Evaluation']);
    ApplicationStatusLog::create([
        'application_id' => $renewal->id,
        'status_id' => $underEvaluation->id,
    ]);

    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($evaluator)
        ->post(route('admin.hcd.applications.finalize_evaluation', $renewal->id), [
            'evaluations' => [
                ['id' => $appDoc->id, 'status' => 'approved'],
            ],
        ]);

    $response->assertStatus(200);

    // The active accreditation from the previous cycle must not divert this renewal
    // into the instructor-credential-update branch — and a renewal is not interviewed,
    // so an all-approved evaluation lands straight on Awaiting Payment.
    $response->assertJson([
        'success' => true,
        'action' => 'proceed_to_payment',
        'new_status' => 'Awaiting Payment',
    ]);

    // And the status transition must actually be recorded.
    $awaitingPayment = ApplicationStatus::where('name', 'Awaiting Payment')->first();
    expect(ApplicationStatusLog::where('application_id', $renewal->id)
        ->where('status_id', $awaitingPayment->id)
        ->exists())->toBeTrue();

    // The interview status must never be logged for a renewal.
    $scheduled = ApplicationStatus::where('name', 'Scheduled for Interview')->first();
    expect(ApplicationStatusLog::where('application_id', $renewal->id)
        ->where('status_id', $scheduled?->id)
        ->exists())->toBeFalse();

    // PCT jumps Evaluation (3) → Recommendation & Payment (7); the interview steps
    // 4-6 are never started.
    $steps = \App\Models\PctEntry::where('application_id', $renewal->id)->pluck('step_number')->all();
    expect($steps)->not->toContain(4)
        ->and($steps)->not->toContain(5)
        ->and($steps)->not->toContain(6)
        ->and($steps)->toContain(7);
});

test('interview endpoints are refused for a renewal application', function () {
    $adminRole = Role::firstOrCreate(['name' => 'Admin']);
    $evaluatorAdminRole = AdminRole::firstOrCreate(['name' => 'Evaluator']);
    $division = Division::firstOrCreate(['name' => 'HCD']);

    $evaluator = User::forceCreate([
        'email' => 'eval_renewal_no_interview@example.com',
        'password' => bcrypt('password'),
        'role_id' => $adminRole->id,
        'profile_type' => 'Individual',
    ]);

    AdminProfile::create([
        'user_id' => $evaluator->id,
        'division_id' => $division->id,
        'first_name' => 'Test',
        'last_name' => 'Evaluator',
        'position' => 'LSO III',
        'admin_role_id' => $evaluatorAdminRole->id,
    ]);

    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_renewal_no_interview@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    $renewal = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'renewal',
        'tracking_number' => 'ARMS-TEST-RENEW-NOINT',
    ]);

    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($evaluator)
        ->post(route('admin.hcd.applications.schedule_interview', $renewal->id), [
            'interview_date' => now()->addDay()->toDateString(),
            'interview_time' => '10:00',
            'mode'           => 'online',
            'venue'          => 'https://meet.example.com/abc',
        ]);

    $response->assertSessionHas('error', 'Renewal applications do not go through an interview.');
    expect(\App\Models\Interview::where('application_id', $renewal->id)->exists())->toBeFalse();

    $result = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->actingAs($evaluator)
        ->post(route('admin.hcd.applications.interview_result', $renewal->id), [
            'result' => 'passed',
        ]);

    $result->assertSessionHas('error', 'Renewal applications do not go through an interview.');
});

test('applicant instructor list shows only the accredited roster during an ongoing renewal', function () {
    $applicantRole = Role::firstOrCreate(['name' => 'Applicant']);
    $applicant = User::forceCreate([
        'email' => 'app_renewal_roster@example.com',
        'password' => bcrypt('password'),
        'role_id' => $applicantRole->id,
        'profile_type' => 'Organization',
    ]);

    // The application behind the FATPro's current accreditation.
    $accreditedApplication = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'new',
        'tracking_number' => 'ARMS-ROSTER-ORIG',
    ]);

    \App\Models\Accreditation::create([
        'user_id' => $applicant->id,
        'application_id' => $accreditedApplication->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'accreditation_number' => '235-260101-777',
        'date_of_accreditation' => now()->subYears(3)->toDateString(),
        'validity_date' => now()->addMonth()->toDateString(),
        'status' => 'active',
    ]);

    $accreditedInstructor = \App\Models\Instructor::create([
        'user_id' => $applicant->id,
        'application_id' => $accreditedApplication->id,
        'first_name' => 'Jhames',
        'middle_name' => null,
        'last_name' => 'Yup',
        'status' => 'approved',
    ]);

    // An ongoing renewal clones the roster. Note the middle name differs, so the
    // name-based de-duplication does NOT collapse these two rows.
    $renewal = Application::create([
        'user_id' => $applicant->id,
        'accreditation_type_id' => $this->fatproTypeId,
        'application_type' => 'renewal',
        'tracking_number' => 'ARMS-ROSTER-RENEWAL',
    ]);

    \App\Models\Instructor::create([
        'user_id' => $applicant->id,
        'application_id' => $renewal->id,
        'first_name' => 'Jhames',
        'middle_name' => 'Munzon',
        'last_name' => 'Yup',
        'status' => 'approved', // already approved by the evaluator, but not yet accredited
    ]);

    $response = $this->actingAs($applicant)->get(route('applicant.instructors.index'));
    $response->assertStatus(200);

    $instructors = $response->viewData('instructors');

    expect($instructors->count())->toBe(1);
    expect($instructors->first()->id)->toBe($accreditedInstructor->id);
    expect($instructors->first()->middle_name)->toBeNull();
});
