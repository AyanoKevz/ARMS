@extends('layouts.applicant')

@section('title', 'Renewal of Accreditation')

{{--
    The OSH Practitioner / Consultant renewal in progress, followed in the
    practitioner portal (PractitionerRenewalController::index) from
    submission until its certificate is released — or, archived, until the
    applicant may renew again.

    The tracking page's pieces, posting to the portal instead: its notices
    (division_notice), payment stage (payment_stage), interview slot picker
    and banner, and the re-upload of rejected documents — the rejected
    AF-PCR-A2 coming back as the renewal form to correct.

    Expects $application, $renewed, $interviewSlots, $formToCorrect, $pracValues, $email.
--}}
@push('styles')
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/practitioner-renewal.css') }}">
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/track-notice.css') }}">
@endpush
@push('scripts')
<script src="{{ \App\Support\AssetVersion::url('js/practitioner-renewal.js') }}" defer></script>
@endpush

@php
    $status = $application->latestStatus?->status?->name ?? 'Submitted';
    $label  = $status === 'Scheduled for Interview' && ! $application->interview ? 'Pending for Interview' : $status;
    $tone   = match ($status) {
        'For Update', 'Awaiting Payment' => 'bg-warning text-dark',
        'Rejected'                      => 'bg-danger',
        'Approved'                      => 'bg-success',
        'Submitted'                     => 'bg-secondary',
        default                         => 'bg-primary',
    };

    $documents = $application->documents
        ->filter(fn ($doc) => $doc->userDocument?->file_path)
        ->sortBy(fn ($doc) => $doc->documentField?->code)
        ->values();
    $rejected  = $status === 'For Update'
        ? $documents->filter(fn ($doc) => in_array($doc->status, ['rejected', 'returned'], true))
        : collect();
@endphp

@section('content')
<div class="page-title">
    <div class="title_left">
        <h3>Renewal of Accreditation</h3>
    </div>
</div>
<div class="clearfix"></div>

<div class="prac-renewal">
    @include('applicant.practitioner._renewal_flash')

    {{-- ── The renewal ── --}}
    <div class="x_panel">
        <div class="x_title">
            <h2>Renewal Application <small>DOLE-BWC AF-PCR-A2</small></h2>
            <div class="clearfix"></div>
        </div>
        <div class="x_content">
            <div class="row text-center text-md-start">
                <div class="col-md mb-2 mb-md-0 border-end">
                    <p class="pr-label">Tracking Number</p>
                    <p class="pr-value is-number">{{ $application->tracking_number }}</p>
                </div>
                <div class="col-md mb-2 mb-md-0 border-end">
                    <p class="pr-label">Renewal of Accreditation as</p>
                    <p class="pr-value">{{ $application->accreditationTitle() }}</p>
                </div>
                <div class="col-md mb-2 mb-md-0 border-end">
                    <p class="pr-label">Accreditation No. Renewed</p>
                    <p class="pr-value is-number">{{ $renewed?->accreditation_number ?? 'N/A' }}</p>
                </div>
                <div class="col-md mb-2 mb-md-0 border-end">
                    <p class="pr-label">Submitted</p>
                    <p class="pr-value">{{ ($application->submitted_at ?? $application->created_at)->format('F d, Y') }}</p>
                </div>
                <div class="col-md">
                    <p class="pr-label">Current Status</p>
                    <span class="badge rounded-pill px-3 py-2 {{ $tone }}">{{ $label }}</span>
                </div>
            </div>

            <p class="pr-status-note mt-3 mb-0">
                <i class="bi bi-info-circle me-1"></i>
                {{ match (true) {
                    $status === 'Submitted'        => 'Your renewal has been received and is waiting for the Accreditation Division to start its evaluation.',
                    $status === 'Under Evaluation' => 'The Accreditation Division is evaluating your renewal documents.',
                    $application->practitionerProfile?->employer_changed === true
                        => 'You reported a change of employer or position, so your renewal includes a panel interview.',
                    default                        => 'We will email you at ' . $email . ' at every step.',
                } }}
            </p>
        </div>
    </div>

    {{-- ── The tracking page's notices: deadline, passed / approved, accredited, archived ── --}}
    @include('landing.partials.division_notice', ['application' => $application])

    {{-- ── Recommendation approved: proof of payment ── --}}
    @include('landing.partials.payment_stage', [
        'application' => $application,
        'paymentUrl'  => route('applicant.practitioner.renewal.payment'),
    ])

    {{-- ── Change of employer or position: the interview ── --}}
    @if($status === 'Scheduled for Interview' && ! $application->interview)
        @include('landing.partials.interview_slot_picker', [
            'application' => $application,
            'slotsByDate' => $interviewSlots,
            'bookUrl'     => route('applicant.practitioner.renewal.interview'),
        ])
    @endif
    @include('landing.partials.interview_banner', ['application' => $application])

    {{-- ── For Update: correct the form, re-upload the rest ── --}}
    @if($rejected->isNotEmpty())
    <div class="x_panel">
        <div class="x_title">
            <h2><i class="bi bi-arrow-repeat me-2 text-danger"></i> Resubmit Rejected Documents</h2>
            <div class="clearfix"></div>
        </div>
        <div class="x_content">
            <form action="{{ route('applicant.practitioner.renewal.resubmit') }}" method="POST" enctype="multipart/form-data"
                  id="renewalResubmitForm" data-renewal-busy-form novalidate>
                @csrf

                @foreach($rejected as $doc)
                    @if($formToCorrect && $doc->is($formToCorrect) && $pracValues)
                        @include('applicant.practitioner._renewal_correction', ['document' => $doc])
                    @elseif(! \App\Services\PractitionerApplicationService::isApplicationFormCode($doc->documentField?->code))
                        <div class="pr-resubmit-item">
                            <div class="fw-semibold">{{ $doc->documentField?->name }}</div>
                            @if($doc->remarks)
                                <div class="pr-resubmit-remarks"><i class="bi bi-chat-left-text me-1"></i>{{ $doc->remarks }}</div>
                            @endif
                            <div class="file-upload-wrapper mt-2">
                                <input class="real-file-input visually-hidden" type="file" name="files[{{ $doc->id }}]" id="resubmit_{{ $doc->id }}"
                                       accept=".pdf" data-allowed-ext="pdf" required>
                                <div class="d-flex align-items-center gap-2">
                                    <label for="resubmit_{{ $doc->id }}" class="btn btn-outline-primary btn-sm mb-0 px-3 fw-semibold custom-file-btn">
                                        <i class="bi bi-cloud-upload me-1"></i> Choose File
                                    </label>
                                    <span class="file-name-text text-muted text-truncate">No file chosen</span>
                                </div>
                                <div class="invalid-feedback file-invalid-feedback">Please select a PDF file.</div>
                            </div>
                        </div>
                    @endif
                @endforeach

                <div class="pr-actions">
                    <button type="submit" class="btn btn-danger fw-semibold px-4" data-renewal-busy-label="Resubmitting…">
                        <i class="bi bi-cloud-arrow-up me-1"></i> Resubmit
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- ── Every document and its evaluation ── --}}
    <div class="x_panel">
        <div class="x_title">
            <h2>Submitted Documents</h2>
            <div class="clearfix"></div>
        </div>
        <div class="x_content">
            <ul class="list-group list-group-flush">
                @forelse($documents as $doc)
                    @php
                        [$docTone, $docLabel] = match ($doc->status) {
                            'approved'            => ['text-success', 'Approved'],
                            'rejected', 'returned' => ['text-danger', 'Needs Correction'],
                            default               => ['text-secondary', 'Pending Review'],
                        };
                    @endphp
                    <li class="list-group-item d-flex justify-content-between align-items-center gap-2 px-0">
                        <span><i class="bi bi-file-earmark-pdf me-2 text-muted"></i>{{ $doc->documentField?->name }}</span>
                        <span class="fw-semibold small {{ $docTone }}">{{ $docLabel }}</span>
                    </li>
                @empty
                    <li class="list-group-item px-0 text-muted">No documents on file.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
