{{--
    The rejected AF-PCR-A2, back as the renewal form itself (renewal status
    page) — the renewal's counterpart of landing.partials.practitioner.correction.

    Filled in with the renewal's answers ($pracValues, from
    PractitionerApplicationService::correctionValues()); what the AF-PCR-A2
    does not ask stays locked, and the checklist and the employer answer are
    not asked again. Sent with the rest of the resubmission;
    TrackingController::resubmitFor() saves the corrected answers and
    generates the form again from them.

    Expects: $document (the rejected PRAC_R00 / CONS_R00 document), $pracValues,
    $application, $email.
--}}
@push('styles')
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/track-correction.css') }}">
@endpush
@push('scripts')
<script src="{{ \App\Support\AssetVersion::url('js/practitioner-form.js') }}" defer></script>
@endpush

<div class="prac-correction">
    <div class="prac-correction-head">
        <div class="prac-correction-title">
            <i class="bi bi-pencil-square me-1"></i>{{ $document->documentField?->name ?? 'Renewal Application Form' }}
        </div>
        @if($document->remarks)
            <div class="prac-correction-remarks">
                <i class="bi bi-chat-left-text me-1"></i>{{ $document->remarks }}
            </div>
        @endif
        <p class="prac-correction-hint mb-0">
            Correct your answers below — they are filled in with what you submitted. Your renewal application form
            is generated again from them when you resubmit, so there is nothing to upload.
        </p>
    </div>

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
    </div>

    @include('landing.partials.practitioner.form', [
        'renewal'    => true,
        'correcting' => true,
        'pracType'   => $application->accreditation_type_id,
    ])
</div>
