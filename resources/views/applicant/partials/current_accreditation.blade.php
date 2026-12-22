{{--
    The accreditation being renewed, at the top of the renewal page: FATPro's
    (applicant/renewal) and the OSH Practitioner / Consultant's
    (applicant/practitioner/renewal). Besides the accreditation itself, what
    the AF-PCR-A2 asks beside the renewal choice: what it is an accreditation
    as, and when it was first accredited and last renewed. Styled in portal.css.

    @param \App\Models\Accreditation $accreditation
    @param array $dates  PractitionerForm::accreditationDates($accreditation)
--}}
@php
    $longDate = fn ($date) => $date ? \Carbon\Carbon::parse($date)->format('F d, Y') : 'N/A';
@endphp
<div class="x_panel acc-current">
    <div class="x_title border-0 mb-0 pb-0">
        <h2 class="fw-bold acc-current-title">Current Accreditation</h2>
        <div class="clearfix"></div>
    </div>
    <div class="x_content mt-2">
        <div class="row g-3">
            <div class="col-6 col-lg acc-current-item">
                <p class="acc-current-label">Renewal of Accreditation as</p>
                <p class="acc-current-value">{{ $accreditation->application?->accreditationTitle() ?? 'N/A' }}</p>
            </div>
            <div class="col-6 col-lg acc-current-item">
                <p class="acc-current-label">Accreditation Number</p>
                <p class="acc-current-value is-number">{{ $accreditation->accreditation_number ?? 'N/A' }}</p>
            </div>
            <div class="col-6 col-lg acc-current-item">
                <p class="acc-current-label">Date Accredited</p>
                <p class="acc-current-value">{{ $longDate($dates['accredited'] ?? $accreditation->date_of_accreditation) }}</p>
            </div>
            <div class="col-6 col-lg acc-current-item">
                <p class="acc-current-label">Date of Last Renewal</p>
                <p class="acc-current-value">{{ $longDate($dates['last_renewal'] ?? null) }}</p>
            </div>
            <div class="col-6 col-lg acc-current-item">
                <p class="acc-current-label">Validity Period</p>
                <p class="acc-current-value">{{ $longDate($accreditation->validity_date) }}</p>
            </div>
            @if($accreditation->status === 'revoked')
            <div class="col-6 col-lg acc-current-item">
                <p class="acc-current-label">Revoked Date</p>
                <p class="acc-current-value text-danger">{{ $longDate($accreditation->updated_at) }}</p>
            </div>
            @endif
            <div class="col-6 col-lg acc-current-item">
                <p class="acc-current-label">Status</p>
                @if($accreditation->status === 'active')
                    <span class="badge bg-success acc-current-status">Active</span>
                @elseif($accreditation->status === 'expired')
                    <span class="badge bg-warning text-dark acc-current-status">Expired</span>
                @elseif($accreditation->status === 'revoked')
                    <span class="badge bg-danger acc-current-status">Revoked</span>
                @else
                    <span class="badge bg-secondary acc-current-status">{{ ucfirst($accreditation->status) }}</span>
                @endif
            </div>
        </div>
    </div>
</div>
