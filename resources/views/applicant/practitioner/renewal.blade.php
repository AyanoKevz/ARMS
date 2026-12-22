@extends('layouts.applicant')

@section('title', 'Renewal of Accreditation')

{{--
    OSH Practitioner / OSH Consultant renewal (DOLE-BWC AF-PCR-A2), in the
    practitioner portal (PractitionerRenewalController).

    The new-application form (landing/partials/practitioner/form) in its
    renewal mode, filled in with the answers of the application that earned
    the accreditation. What the AF-PCR-A2 does not ask again is shown locked
    (and carried over on submission). "Review Details" renders the AF-PCR-A2
    from the form; Submit posts it (practitioner-renewal.js, with the upload
    progress) to PractitionerRenewalController::store. Once submitted, the
    renewal is followed on renewal_status.blade.php.
--}}
@push('styles')
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/af-pcn-a1.css') }}">
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/practitioner-renewal.css') }}">
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/missing-fields.css') }}">
@endpush
@push('scripts')
<script src="{{ \App\Support\AssetVersion::url('js/missing-fields.js') }}" defer></script>
<script src="{{ \App\Support\AssetVersion::url('js/practitioner-form.js') }}" defer></script>
<script src="{{ \App\Support\AssetVersion::url('js/practitioner-renewal.js') }}" defer></script>
@endpush

@section('content')
<div class="page-title">
    <div class="title_left">
        <h3>Renewal of Accreditation</h3>
    </div>
</div>
<div class="clearfix"></div>

@if(! $accreditation)
    <div class="x_panel">
        <div class="x_content">
            <p class="mb-0 text-muted">No OSH Practitioner or OSH Consultant accreditation is on record for this account.</p>
        </div>
    </div>
@elseif(! $renewable)
    <div class="x_panel">
        <div class="x_content">
            <p class="mb-0 text-muted">
                Accreditation No. <strong>{{ $accreditation->accreditation_number }}</strong> is
                <strong>{{ $accreditation->status }}</strong>, so it cannot be renewed online.
                Please contact the Accreditation Division.
            </p>
        </div>
    </div>
@else
<div class="prac-renewal">
    @include('applicant.practitioner._renewal_flash')

    @include('applicant.partials.current_accreditation', ['accreditation' => $accreditation, 'dates' => $dates])

    <div class="x_panel">
        <div class="x_title">
            <h2>Renewal Application Form <small>DOLE-BWC AF-PCR-A2</small></h2>
            <div class="clearfix"></div>
        </div>
        <div class="x_content">
            <div class="pr-intro">
                <i class="bi bi-pencil-square"></i>
                <span>
                    Filled in with what you submitted in your last application. Change anything that is no longer
                    correct. Fields marked <span class="prac-locked-hint"><i class="bi bi-lock-fill"></i> Not on the renewal form</span>
                    and the locked steps are not asked again and are kept as they are.
                </span>
            </div>

            <form id="practitionerRenewalForm" action="{{ route('applicant.practitioner.renewal.store') }}" method="POST"
                  enctype="multipart/form-data" novalidate>
                @csrf

                <p class="form-section-title">Step 1 &mdash; Personal Information</p>
                <div class="row g-3">
                    @foreach([
                        ['name' => 'first_name',  'label' => 'First Name',          'type' => 'text',   'col' => 'col-md-4', 'required' => true],
                        ['name' => 'middle_name', 'label' => 'Middle Name',         'type' => 'text',   'col' => 'col-md-3', 'placeholder' => '(optional)'],
                        ['name' => 'last_name',   'label' => 'Last Name',           'type' => 'text',   'col' => 'col-md-3', 'required' => true],
                        ['name' => 'suffix',      'label' => 'Suffix',              'type' => 'text',   'col' => 'col-md-2', 'placeholder' => 'Jr., Sr., III', 'attrs' => 'maxlength="20"'],
                        ['name' => 'sex',         'label' => 'Sex',                 'type' => 'select', 'col' => 'col-md-4', 'required' => true, 'options' => ['Male', 'Female']],
                        ['name' => 'birthday',    'label' => 'Date of Birth',       'type' => 'date',   'col' => 'col-md-4', 'required' => true, 'renewalLocked' => true],
                        ['name' => 'region',      'label' => 'Region',              'type' => 'ph-address', 'part' => 'region', 'col' => 'col-md-4', 'required' => true],
                        ['name' => 'city',        'label' => 'City / Municipality', 'type' => 'ph-address', 'part' => 'city',   'col' => 'col-md-6', 'required' => true],
                        ['name' => 'address',     'label' => 'City / Mailing Address', 'type' => 'text', 'col' => 'col-md-6', 'required' => true, 'placeholder' => 'No. & Street, Barangay'],
                    ] as $f)
                        @include('landing.partials.practitioner.field', ['f' => $f, 'group' => 'person', 'idPrefix' => 'prac_person', 'renewal' => true])
                    @endforeach

                    {{-- On the AF-PCR-A2, but it is the account's own address. --}}
                    <div class="col-md-6 prac-field">
                        <label class="form-label fw-semibold prac-label" for="renewal_email">E-mail</label>
                        <input type="email" class="form-control form-control-sm" id="renewal_email" value="{{ $email }}" readonly>
                        <div class="form-text prac-help">The e-mail address of your account.</div>
                    </div>
                </div>

                @include('landing.partials.practitioner.form', [
                    'renewal'    => true,
                    'pracType'   => $accreditation->accreditation_type_id,
                    'previewUrl' => route('applicant.practitioner.renewal.preview'),
                ])

                {{-- Review Details with required fields still empty or wrong:
                     each listed here, a link to the field (missing-fields.js). --}}
                <div id="renewalMissingFields" class="mf-box" role="alert" aria-live="polite" hidden></div>

                {{-- What the server sent back: a validation list, or why it was refused. --}}
                <div id="renewalSubmitErrors" class="alert alert-danger" role="alert" hidden></div>

                <div class="pr-actions">
                    <button type="button" class="btn btn-primary fw-semibold px-4" data-renewal-review>
                        <i class="bi bi-eye me-1"></i> Review Details
                    </button>
                    <button type="submit" class="btn btn-success fw-semibold px-4" data-renewal-submit>
                        <span class="spinner-border spinner-border-sm me-1" data-renewal-spinner hidden></span>
                        <i class="bi bi-send me-1"></i> Submit Renewal Application
                    </button>
                    <span class="pr-actions-note">Review the generated AF-PCR-A2 before you submit.</span>
                </div>
            </form>
        </div>
    </div>

    {{-- Review Details: the AF-PCR-A2 rendered from the form (practitioner-renewal.js). --}}
    <div class="x_panel" id="renewalReview" hidden>
        <div class="x_title">
            <h2>Review Details</h2>
            <button type="button" class="btn btn-outline-secondary btn-sm float-end" data-renewal-back>
                <i class="bi bi-arrow-left me-1"></i> Back to the form
            </button>
            <div class="clearfix"></div>
        </div>
        <div class="x_content" data-renewal-review-body></div>
    </div>

    {{-- Item 5's full list, opened from its "View list". Kept outside the
         panels: an .x_panel moves on hover (transform), which would put a
         modal inside it under its own backdrop. --}}
    @include('landing.partials.practitioner.proof_of_osh_modal', ['modalId' => 'proofOfOshModal'])
</div>
@endif
@endsection
