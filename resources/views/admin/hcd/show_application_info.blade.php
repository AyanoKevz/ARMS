@extends('layouts.admin')

@section('title', 'Application – ' . $application->tracking_number)

@push('styles')
<link rel="stylesheet" href="{{ asset('css/show-application.css') }}?v={{ filemtime(public_path('css/show-application.css')) }}">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
<link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/table-component.css') }}">
@endpush

@section('content')

@php
$isAdminRole = \App\Support\AdminAccess::hcdRole(auth()->user());
$isEvaluator = strtolower($isAdminRole) === 'evaluator';
$isVerifier  = strtolower($isAdminRole) === 'verifier';
$isTeamLead  = strtolower($isAdminRole) === 'team lead';
$isTrainingEvaluator = strtolower($isAdminRole) === 'training evaluator';

// Roles that read this page but take no action on it. The Team Lead oversees the
// evaluation rather than performing it; the Training Evaluator is here only for the
// FATPro's details behind its training reports. Every action control below is gated
// on this, and the matching endpoints reject both roles server-side.
$isViewOnly = $isTeamLead || $isTrainingEvaluator;

// Check if currently within working hours for PCT
$pctNow = \Carbon\Carbon::now();
$pctTodayHolidays = \App\Services\PctService::getHolidays($pctNow->year, $pctNow->year);
$pctIsTodayHoliday = in_array($pctNow->format('Y-m-d'), $pctTodayHolidays);
$pctWorkStart = $pctNow->copy()->setTime(8, 0, 0);
$pctWorkEnd   = $pctNow->copy()->setTime(17, 0, 0);

$isWorkingHours = true;
// TESTING MODE: Always set to true so Accept/Approve and Reject buttons remain visible for testing outside working hours/weekends
// if ($pctNow->isWeekend()) {
//     $isWorkingHours = false;
// } elseif ($pctIsTodayHoliday) {
//     $isWorkingHours = false;
// } elseif ($pctNow->lessThan($pctWorkStart) || $pctNow->greaterThanOrEqualTo($pctWorkEnd)) {
//     $isWorkingHours = false;
// }

// Check if this is an approved/active application and if there is a pending renewal/reinstatement application
$pendingRenewalOrReinstatement = null;
$isApprovedOrAccredited = ($application->latestStatus?->status?->name === 'Approved' || $application->accreditation);
if ($isApprovedOrAccredited && $application->user) {
    $pendingRenewalOrReinstatement = \App\Models\Application::where('user_id', $application->user_id)
        ->whereIn('application_type', ['renewal', 'reinstatement'])
        ->whereHas('latestStatus', function($q) {
            $q->whereHas('status', function($q2) {
                $q2->whereNotIn('name', ['Approved', 'Rejected']);
            });
        })
        ->first();
}

// Filter out documents that have no uploaded file/value
$filteredDocs = $application->documents->reject(function ($doc) {
    $field = $doc->documentField;
    if (!$field) return false;
    
    $userDoc = $doc->userDocument;
    if ($field->input_type === 'file') {
        return !$userDoc || is_null($userDoc->file_path) || $userDoc->file_path === '';
    }
    return !$userDoc || is_null($userDoc->value) || $userDoc->value === '';
});
$application->setRelation('documents', $filteredDocs);

$user = $application->user;
$isOrg = $user->profile_type === 'Organization';
$org = $user->organizationProfile;
$ind = $user->individualProfile;
$reps = $org?->authorizedRepresentatives ?? collect();

$grouped = $application->documents
    ->sortBy(function ($doc) {
        $typeId = $doc->documentField?->documentType?->id ?? 999999;
        $fieldId = $doc->documentField?->id ?? 999999;
        return sprintf('%08d-%08d', $typeId, $fieldId);
    })
    ->groupBy(fn($doc) => optional($doc->documentField?->documentType)->id);

$currentStatus = $application->latestStatus?->status?->name ?? 'Under Evaluation';
$isScheduled = $currentStatus === 'Scheduled for Interview';
$docApproved = $application->documents->count() === 0 || $application->documents->every(fn($d) => $d->status === 'approved');
$applicationInstructors = $application->instructors->isNotEmpty() ? $application->instructors : ($application->user ? $application->user->instructors->whereNull('application_id') : collect());
$instApproved = $applicationInstructors->count() === 0 || $applicationInstructors->every(fn($i) => $i->status === 'approved');
$credApproved = $applicationInstructors->count() === 0 || $applicationInstructors->flatMap->credentials->every(fn($c) => $c->status === 'approved');
$allApproved = $application->documents->count() > 0 && $docApproved && $instApproved && $credApproved;

$interview = $application->interview;
// Renewals are not interviewed — the whole interview stage is hidden for them and
// an approved evaluation goes straight to Awaiting Payment.
$skipsInterview = $application->skipsInterview();
$isAccredited = (bool) $application->accreditation;
$isApproved = $currentStatus === 'Approved';
$isRejected = $currentStatus === 'Rejected';

$hasPendingUpdate = $applicationInstructors->contains('update_request_status', 'pending_review');

$activePct = $application->activePctEntry;
$activeStep = $activePct->step_number ?? 0;
$pctStatus = $activePct ? $activePct->stepStatus() : '';
@endphp

{{-- ── Flash Messages ── --}}
@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-exclamation-triangle-fill me-2"></i> <strong>Please fix the following errors:</strong>
    <ul class="mb-0 mt-1">
        @foreach($errors->all() as $error)
        <li>{{ $error }}</li>
        @endforeach
    </ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show">
    <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif
@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

{{-- ── Page Header ── --}}
<div class="page-title d-flex justify-content-between align-items-center">
    <div class="title_left">
        <h3>Application Details</h3>
    </div>
    <a href="{{ url()->previous() }}" class="btn btn-secondary btn-sm mt-3">
        Back
    </a>
</div>
<div class="clearfix"></div>

{{-- ── Tracking or Accreditation Strip ── --}}
@if($isAccredited && $application->accreditation->status === 'active')
<div class="ai-card d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3" style="background: linear-gradient(135deg, #f0fdf4, #dcfce7); border: 1px solid #bbf7d0;">
    <div>
        <div class="lbl" style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#166534;letter-spacing:.45px;"><i class="bi bi-patch-check-fill me-1"></i>Accreditation Number</div>
        <h4 class="m-0 fw-bold" style="color:#14532d;">{{ $application->accreditation->accreditation_number }}</h4>
        <small style="color:#166534;"><i class="bi bi-calendar-check me-1"></i>Valid Until: {{ \Carbon\Carbon::parse($application->accreditation->validity_date)->format('F d, Y') }}</small>
    </div>
    <div class="d-flex flex-column align-items-end gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge fs-6 px-3 py-2 bg-success text-white">
                <i class="bi bi-check-circle-fill me-1"></i> Active
            </span>
            @if($isVerifier)
            <button type="button"
               class="btn btn-success btn-sm m-0 fw-semibold {{ !$application->accreditation->scanned_certificate ? 'btn-pulse-highlight' : '' }}"
               style="border-radius:8px;font-size:.82rem;background:#15803d;border-color:#166534;"
               data-bs-toggle="modal"
               data-bs-target="#certDirectorModal"
               onclick="setCertUrl('{{ route('admin.hcd.accreditations.certificate', $application->accreditation->id) }}')">
                <i class="bi bi-file-earmark-arrow-down me-1"></i> View Certificate PDF
            </button>
            @endif
        </div>
        @if(!$isTrainingEvaluator)
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-outline-danger btn-sm m-0 fw-bold" style="border-radius:8px;font-size:.78rem;" data-bs-toggle="modal" data-bs-target="#revokeAccreditationModal">
                <i class="bi bi-shield-x me-1"></i> Revoke Accreditation
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm m-0 fw-bold" style="border-radius:8px;font-size:.78rem;" data-bs-toggle="modal" data-bs-target="#archiveAccreditationModal">
                <i class="bi bi-archive me-1"></i> Move to Archived
            </button>
        </div>
        @endif
        <small style="color:#166534;">
            {{ $application->accreditationType->name ?? 'N/A' }}
        </small>
    </div>
</div>
{{-- First-aider certificate renewals during the accreditation (FATPro only). --}}
@if(!$isTrainingEvaluator && $application->accreditation->hasFirstAiderCertificate())
    @include('admin.hcd.partials.first_aider_certificate_review', ['accreditation' => $application->accreditation])
@endif
@elseif($isAccredited && $application->accreditation->status === 'revoked')
<div class="ai-card d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3" style="background: linear-gradient(135deg, #fef2f2, #fee2e2); border: 1px solid #fecaca;">
    <div>
        <div class="lbl" style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#991b1b;letter-spacing:.45px;"><i class="bi bi-shield-x me-1"></i>Accreditation Number</div>
        <h4 class="m-0 fw-bold" style="color:#7f1d1d; text-decoration: line-through;">{{ $application->accreditation->accreditation_number }}</h4>
        <small style="color:#991b1b; display: block;"><i class="bi bi-calendar-check me-1"></i>Date Accredited: {{ \Carbon\Carbon::parse($application->accreditation->date_of_accreditation)->format('F d, Y') }}</small>
        <small style="color:#991b1b; display: block;"><i class="bi bi-calendar-x me-1"></i>Valid Until: {{ \Carbon\Carbon::parse($application->accreditation->validity_date)->format('F d, Y') }}</small>
        <small style="color:#991b1b; display: block;"><i class="bi bi-calendar-minus me-1"></i>Revoked Date: {{ $application->accreditation->updated_at->format('F d, Y') }}</small>
    </div>
    <div class="d-flex flex-column align-items-end gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge fs-6 px-3 py-2 bg-danger text-white">
                <i class="bi bi-x-circle-fill me-1"></i> Revoked
            </span>
            @if(!$isTrainingEvaluator)
            <button type="button" class="btn btn-warning btn-sm m-0 text-dark fw-bold" style="border-radius:8px;font-size:.82rem;" data-bs-toggle="modal" data-bs-target="#archiveAccreditationModal">
                <i class="bi bi-archive me-1"></i> Move to Archived
            </button>
            @endif
        </div>
        <small style="color:#991b1b;">
            {{ $application->accreditationType->name ?? 'N/A' }}
        </small>
    </div>
</div>
@elseif($isAccredited && $application->accreditation->status === 'expired')
<div class="ai-card d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3" style="background: linear-gradient(135deg, #fffbeb, #fef3c7); border: 1px solid #fde68a;">
    <div>
        <div class="lbl" style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#92400e;letter-spacing:.45px;"><i class="bi bi-clock-history me-1"></i>Accreditation Number</div>
        <h4 class="m-0 fw-bold" style="color:#78350f;">{{ $application->accreditation->accreditation_number }}</h4>
        <small style="color:#92400e; display: block;"><i class="bi bi-calendar-check me-1"></i>Date Accredited: {{ \Carbon\Carbon::parse($application->accreditation->date_of_accreditation)->format('F d, Y') }}</small>
        <small style="color:#92400e; display: block;"><i class="bi bi-calendar-x me-1"></i>Valid Until: {{ \Carbon\Carbon::parse($application->accreditation->validity_date)->format('F d, Y') }}</small>
    </div>
    <div class="d-flex flex-column align-items-end gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge fs-6 px-3 py-2 bg-warning text-dark">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> Expired
            </span>
            @if(!$isTrainingEvaluator)
            <button type="button" class="btn btn-warning btn-sm m-0 text-dark fw-bold" style="border-radius:8px;font-size:.82rem;" data-bs-toggle="modal" data-bs-target="#archiveAccreditationModal">
                <i class="bi bi-archive me-1"></i> Move to Archived
            </button>
            @endif
        </div>
        <small style="color:#92400e;">
            {{ $application->accreditationType->name ?? 'N/A' }}
        </small>
    </div>
</div>
@elseif($isAccredited && $application->accreditation->status === 'archived')
<div class="ai-card d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3" style="background: linear-gradient(135deg, #f3f4f6, #e5e7eb); border: 1px solid #d1d5db;">
    <div>
        <div class="lbl" style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#4b5563;letter-spacing:.45px;"><i class="bi bi-archive me-1"></i>Accreditation Number</div>
        <h4 class="m-0 fw-bold" style="color:#374151;">{{ $application->accreditation->accreditation_number }}</h4>
        <small style="color:#4b5563; display: block;"><i class="bi bi-calendar-check me-1"></i>Date Accredited: {{ \Carbon\Carbon::parse($application->accreditation->date_of_accreditation)->format('F d, Y') }}</small>
        <small style="color:#4b5563; display: block;"><i class="bi bi-calendar-x me-1"></i>Valid Until: {{ \Carbon\Carbon::parse($application->accreditation->validity_date)->format('F d, Y') }}</small>
        <small style="color:#4b5563; display: block;"><i class="bi bi-archive me-1"></i>Archived Date: {{ $application->accreditation->updated_at->format('F d, Y') }}</small>
    </div>
    <div class="d-flex flex-column align-items-end gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge fs-6 px-3 py-2 bg-secondary text-white">
                <i class="bi bi-archive-fill me-1"></i> Archived
            </span>
            @if(!$isTrainingEvaluator)
            <button type="button" class="btn btn-success btn-sm m-0 text-white fw-bold" style="border-radius:8px;font-size:.82rem;" data-bs-toggle="modal" data-bs-target="#unarchiveAccreditationModal">
                <i class="bi bi-arrow-counterclockwise me-1"></i> Unarchive Accreditation
            </button>
            @endif
        </div>
        <small style="color:#4b5563;">
            {{ $application->accreditationType->name ?? 'N/A' }}
        </small>
    </div>
</div>
@else
<div class="ai-card d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <div class="lbl" style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#999;letter-spacing:.45px;">Tracking Number</div>
        <h4 class="m-0 fw-bold" style="color:#2A3F54;">{{ $application->tracking_number }}</h4>
        <small class="text-muted"><i class="bi bi-calendar3 me-1"></i>Submitted: {{ $application->created_at->format('F d, Y h:i A') }}</small>
        <small class="text-muted d-block"><i class="bi bi-person-check me-1"></i>In-Charge: {{ $application->assignedEvaluator?->name ?? 'Unassigned' }}</small>
    </div>
    <div class="d-flex flex-column align-items-end gap-2">
        @php
        $displayStatusName = $currentStatus;
        if ($currentStatus === 'Scheduled for Interview' && !$interview) {
            $displayStatusName = 'Pending Interview';
        }

        $statusColor = match($displayStatusName) {
        'Scheduled for Interview' => 'bg-primary',
        'Pending Interview' => 'bg-info',
        'For Update' => 'bg-warning text-dark',
        'Approved' => 'bg-success',
        'Rejected' => 'bg-danger',
        'Awaiting Payment' => 'bg-warning text-dark',
        default => 'bg-info',
        };
        @endphp
        <div class="d-flex align-items-center gap-2">
            <span id="app-status-badge" class="badge fs-6 px-3 py-2 {{ $statusColor }}">
                {{ $displayStatusName }}
            </span>
            @if($displayStatusName === 'Rejected' && !$isTrainingEvaluator)
            <button type="button" class="btn btn-success btn-sm m-0 text-white fw-bold" style="border-radius:8px;font-size:.82rem;" data-bs-toggle="modal" data-bs-target="#unarchiveApplicationModal">
                <i class="bi bi-arrow-counterclockwise me-1"></i> Unarchive Application
            </button>
            @elseif(!$isViewOnly && !$isAccredited && !$isRejected)
            <button type="button" class="btn btn-danger btn-sm m-0 text-white fw-bold" style="border-radius:8px;font-size:.82rem;" data-bs-toggle="modal" data-bs-target="#archivePaymentModal">
                <i class="bi bi-archive me-1"></i> Archive Application
            </button>
            @endif
        </div>
        <small class="text-muted">
            {{ ucfirst($application->application_type) }} Application &mdash;
            {{ $application->accreditationType->name ?? 'N/A' }}
        </small>
    </div>
</div>
@endif

{{-- ══ Process Cycle Time (PCT) Timeline ══ --}}
@if($pctSummary['has_entries'])
@php
    $pctPercent = $pctSummary['percent'];
    $pctOverdue = $pctSummary['is_overdue'];
    $pctColor = $pctOverdue ? '#dc2626' : ($pctPercent >= 80 ? '#f59e0b' : '#22c55e');
    $pctStrokeDash = round(($pctPercent / 100) * 251.2, 1);
@endphp
<div class="ai-card mb-4 pct-card">
    <div class="ai-card-header" style="cursor:pointer;" data-bs-toggle="collapse" data-bs-target="#pctTimelineBody" 
aria-expanded="{{ $isAccredited || $isApproved || $isRejected ? 'false' : 'true' }}">
        <div style="width:32px;height:32px;background:linear-gradient(135deg,#1A4A8A,#0D2B55);border-radius:8px;display:flex;align-items:center;justify-content:center;">
            <i class="bi bi-clock-history text-white" style="font-size:.95rem;"></i>
        </div>
        <h5 class="mb-0">Process Cycle Time (PCT)</h5>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <span class="badge {{ $pctOverdue ? 'bg-danger' : ($pctPercent >= 80 ? 'bg-warning text-dark' : 'bg-success') }}" style="font-size:.75rem;">
                {{ $pctSummary['total_elapsed'] }} / {{ $pctSummary['total_target'] }} Days
            </span>
            <i class="bi bi-chevron-down" id="pctChevron"></i>
        </div>
    </div>
    <div id="pctTimelineBody" class="collapse {{ $isAccredited || $isApproved || $isRejected ? '' : 'show' }}">
        <div class="pct-summary-row">
            {{-- Progress Ring --}}
            <div class="pct-ring-wrapper">
                <svg class="pct-ring" viewBox="0 0 90 90">
                    <circle class="pct-ring-bg" cx="45" cy="45" r="40" />
                    <circle class="pct-ring-fill" cx="45" cy="45" r="40"
                            style="stroke: {{ $pctColor }}; stroke-dasharray: {{ $pctStrokeDash }} 251.2;" />
                </svg>
                <div class="pct-ring-text">
                    <span class="pct-ring-value" style="color: {{ $pctColor }};">{{ $pctPercent }}%</span>
                </div>
            </div>
            {{-- Summary Stats --}}
            <div class="pct-stats">
                <div class="pct-stat-item">
                    <div class="pct-stat-label">Elapsed</div>
                    <div class="pct-stat-value" style="color: {{ $pctColor }};">{{ $pctSummary['total_elapsed'] }} <small>days</small></div>
                </div>
                <div class="pct-stat-item">
                    <div class="pct-stat-label">Max Limit</div>
                    <div class="pct-stat-value" style="color:#2A3F54;">{{ $pctSummary['total_target'] }} <small>days</small></div>
                </div>
                <div class="pct-stat-item">
                    <div class="pct-stat-label">Remaining</div>
                    @php $remaining = max(0, $pctSummary['total_target'] - $pctSummary['total_elapsed']); @endphp
                    <div class="pct-stat-value" style="color: {{ $remaining > 0 ? '#22c55e' : '#dc2626' }};">{{ $remaining }} <small>days</small></div>
                </div>
            </div>
        </div>

        {{-- Step Timeline --}}
        <div class="pct-timeline">
            @php
                // Compute holidays ONCE before the loop (avoids repeated array_merge on each step)
                $pctNow = \Carbon\Carbon::now();
                $pctTodayHolidays = \App\Services\PctService::getHolidays($pctNow->year, $pctNow->year);
                $pctIsTodayHoliday = in_array($pctNow->format('Y-m-d'), $pctTodayHolidays);
                $pctWorkStart = $pctNow->copy()->setTime(8, 0, 0);
                $pctWorkEnd   = $pctNow->copy()->setTime(17, 0, 0);
            @endphp
            @foreach($pctSummary['steps'] as $step)
            @php
                $stepStatus = $step['status'];
                $now = $pctNow;
                $isWorkingHours = true;
                // TESTING MODE: Always true so buttons remain visible across entire page
                // if ($now->isWeekend()) {
                //     $isWorkingHours = false;
                // } elseif ($pctIsTodayHoliday) {
                //     $isWorkingHours = false;
                // } elseif ($now->lessThan($pctWorkStart) || $now->greaterThanOrEqualTo($pctWorkEnd)) {
                //     $isWorkingHours = false;
                // }
                
                $displayStatus = $stepStatus;
                if ($stepStatus === 'active' && !$isWorkingHours) {
                    $displayStatus = 'paused';
                }

                // A "skipped" step is one this application never runs at all — the
                // interview steps of a renewal. It carries no clock, so it is drawn
                // like a pending step but labelled, and it never gets an SLA bar.
                $isSkippedStep = $stepStatus === 'skipped';
                $isUntimedStep = $isSkippedStep || $stepStatus === 'pending';

                $stepColorClass = match($displayStatus) {
                    'completed' => 'pct-step-completed',
                    'active'    => 'pct-step-active',
                    'paused'    => 'pct-step-paused',
                    'skipped'   => 'pct-step-skipped',
                    default     => 'pct-step-pending',
                };
                $stepIcon = match($displayStatus) {
                    'completed' => 'bi-check-circle-fill',
                    'active'    => 'bi-play-circle-fill',
                    'paused'    => 'bi-pause-circle-fill',
                    'skipped'   => 'bi-slash-circle',
                    default     => 'bi-circle',
                };
                $stepSlaClass = '';
                if (!$isUntimedStep) {
                    if ($step['is_overdue']) {
                        $stepSlaClass = 'pct-sla-overdue';
                    } elseif ($step['percent'] >= 80) {
                        $stepSlaClass = 'pct-sla-warning';
                    } else {
                        $stepSlaClass = 'pct-sla-ok';
                    }
                }

                $pausedReason = '';
                if ($displayStatus === 'paused') {
                    if ($stepStatus === 'paused') {
                        if ($step['number'] == 3) {
                            $pausedReason = 'Waiting for applicant';
                        } elseif ($step['number'] == 5) {
                            $pausedReason = 'Waiting for scheduled interview';
                        } elseif ($step['number'] == 7) {
                            $pausedReason = 'Waiting for applicant';
                        } else {
                            $pausedReason = 'Waiting for applicant';
                        }
                    } else {
                        if ($now->isWeekend()) {
                            $pausedReason = 'Weekend';
                        } elseif ($pctIsTodayHoliday) {
                            $pausedReason = 'Holiday';
                        } elseif ($now->lessThan($pctWorkStart) || $now->greaterThanOrEqualTo($pctWorkEnd)) {
                            $pausedReason = 'Past Working Hours';
                        }
                    }
                }
            @endphp
            <div class="pct-step {{ $stepColorClass }}">
                <div class="pct-step-connector"></div>
                <div class="pct-step-icon">
                    <i class="bi {{ $stepIcon }}"></i>
                </div>
                <div class="pct-step-content">
                    <div class="pct-step-header">
                        <span class="pct-step-number">Step {{ $step['number'] }}</span>
                        <span class="pct-step-name">
                            {{ $step['name'] }}<span @if($stepStatus === 'active') id="pct-paused-reason-live" @endif class="text-warning fw-semibold ms-1 pct-paused-reason-text" style="{{ $pausedReason ? '' : 'display: none;' }}">@if($pausedReason) — {{ $pausedReason }} @endif</span>
                        </span>
                        @if(!$isUntimedStep)
                        @php
                            $s = $step['elapsed_seconds'] ?? 0;
                            $dCount = round($s / 32400, 1);
                            $hCount = floor($s / 3600);
                            $mCount = floor(($s % 3600) / 60);
                            $sCount = $s % 60;
                            $timeFmt = "{$hCount}h {$mCount}m {$sCount}s";
                        @endphp
                        <span class="pct-step-badge {{ $stepSlaClass }}" 
                              @if($stepStatus === 'active') id="livePctCounter" data-seconds="{{ $s }}" data-target="{{ $step['target_days'] }}" @endif>
                            <i class="bi bi-stopwatch me-1"></i>({{ $timeFmt }}) &nbsp;&nbsp;{{ $dCount }} days / {{ $step['target_days'] }} days
                        </span>
                        @else
                        <span class="pct-step-badge pct-sla-pending">{{ $isSkippedStep ? 'Not required for renewal' : $step['target_days'] . ' days target' }}</span>
                        @endif
                    </div>
                    @if(!$isUntimedStep)
                    <div class="pct-step-bar-wrapper">
                        <div class="pct-step-bar">
                            <div class="pct-step-bar-fill {{ $stepSlaClass }}" style="width: {{ min(100, $step['percent']) }}%;"></div>
                        </div>
                    </div>
                    @endif
                    @if($step['started_at'] || $step['completed_at'])
                    <div class="pct-step-meta">
                        @if($step['started_at'])
                            <span><i class="bi bi-arrow-right-circle me-1"></i>Started: {{ $step['started_at']->format('M d, Y h:i A') }}</span>
                        @endif
                        @if($step['completed_at'])
                            <span><i class="bi bi-check2 me-1"></i>Completed: {{ $step['completed_at']->format('M d, Y h:i A') }}</span>
                        @endif
                        @if($stepStatus === 'paused')
                            <span class="text-warning"><i class="bi bi-pause-fill me-1"></i>Paused</span>
                        @endif
                    </div>
                    @endif
                </div>
            </div>
            @endforeach
        </div>

        {{-- Legend --}}
        <div class="pct-legend">
            <span class="pct-legend-item"><i class="bi bi-check-circle-fill" style="color:#22c55e;"></i> Completed</span>
            <span class="pct-legend-item"><i class="bi bi-play-circle-fill" style="color:#3b82f6;"></i> Active</span>
            <span class="pct-legend-item"><i class="bi bi-pause-circle-fill" style="color:#f59e0b;"></i> Paused</span>
            <span class="pct-legend-item"><i class="bi bi-circle" style="color:#d1d5db;"></i> Pending</span>
        </div>
    </div>
</div>
@endif

{{-- ══ Org / Reps Card ══ --}}
<div class="ai-card mb-4">
    <div class="ai-card-header">
        <i class="bi bi-building fs-5 text-dark"></i>
        <h5>Organization Information</h5>
    </div>
    @if($isOrg && $org)
    <div class="row">
        <div class="col-md-3 col-6">
            <div class="info-pair">
                <div class="lbl">Organization Name</div>
                <div class="val">{{ $org->name }}</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="info-pair">
                <div class="lbl">Head of Organization</div>
                <div class="val">{{ $org->head_name ?? '—' }} @if(!empty($org->head_sex)) <span class="text-muted small">({{ $org->head_sex }})</span> @endif</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="info-pair">
                <div class="lbl">Designation</div>
                <div class="val">{{ $org->designation ?? '—' }}</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="info-pair">
                <div class="lbl">Organization Email</div>
                <div class="val">{{ $org->email ?? '—' }}</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="info-pair">
                <div class="lbl">Telephone</div>
                <div class="val">{{ $org->telephone ?? '—' }}</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="info-pair">
                <div class="lbl">Fax</div>
                <div class="val">{{ $org->fax ?? '—' }}</div>
            </div>
        </div>
        <div class="col-md-6 col-12">
            <div class="info-pair mb-0">
                <div class="lbl">Address</div>
                <div class="val">{{ $org->address ?? '—' }}</div>
            </div>
        </div>
    </div>
    @else
    <p class="text-muted small mb-0">Organization profile not found.</p>
    @endif

    <hr style="border:0; border-top:1px dashed #dde3ef; margin:16px -20px;">

    <div class="ai-card-header">
        <i class="bi bi-person-badge fs-5 text-dark"></i>
        <h5>Authorized Representative(s)</h5>
    </div>
    @forelse($reps as $rep)
    <div class="rep-block">
        <div class="row">
            <div class="col-md-3 col-6">
                <div class="info-pair">
                    <div class="lbl">Full Name</div>
                    <div class="val">{{ $rep->full_name }} @if(!empty($rep->rep_sex)) <span class="text-muted small">({{ $rep->rep_sex }})</span> @endif</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="info-pair">
                    <div class="lbl">Position</div>
                    <div class="val">{{ $rep->position ?? '—' }}</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="info-pair mb-0">
                    <div class="lbl">Contact Number</div>
                    <div class="val">{{ $rep->contact_number ?? '—' }}</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="info-pair mb-0">
                    <div class="lbl">Email</div>
                    <div class="val">{{ $rep->email ?? '—' }}</div>
                </div>
            </div>
        </div>
    </div>
    @empty
    <p class="text-muted small mb-0">No authorized representatives found.</p>
    @endforelse
</div>

{{-- ══ Accreditation History Card ══ --}}
@if($accreditationHistory->count() > 0)
<div class="ai-card mb-4">
    <div class="ai-card-header" style="cursor:pointer;" data-bs-toggle="collapse" data-bs-target="#accreditationHistoryBody" aria-expanded="false">
        <i class="bi bi-clock-history fs-5 text-dark"></i>
        <h5 class="mb-0">Accreditation History <span class="badge bg-secondary ms-2" style="font-size:.72rem;">{{ $accreditationHistory->count() }} records</span></h5>
        <i class="bi bi-chevron-down ms-auto" id="historyChevron"></i>
    </div>
    <div id="accreditationHistoryBody" class="collapse">
        <div class="table-responsive mt-3">
            <table class="table table-sm table-bordered mb-0" style="font-size:.85rem;">
                <thead style="background:#f0f4f8;">
                    <tr>
                        <th>Accreditation No.</th>
                        <th>Type</th>
                        <th class="text-center">Date Accredited</th>
                        <th class="text-center">Valid Until</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($accreditationHistory as $histAcc)
                    <tr>
                        <td class="fw-semibold">{{ $histAcc->accreditation_number ?? '—' }}</td>
                        <td>{{ $histAcc->accreditationType->name ?? '—' }}</td>
                        <td class="text-center">{{ $histAcc->date_of_accreditation ? \Carbon\Carbon::parse($histAcc->date_of_accreditation)->format('M d, Y') : '—' }}</td>
                        <td class="text-center">{{ $histAcc->validity_date ? \Carbon\Carbon::parse($histAcc->validity_date)->format('M d, Y') : '—' }}</td>
                        <td class="text-center">
                            @php
                            $histBadge = match($histAcc->status) {
                            'active' => 'bg-success',
                            'expired' => 'bg-warning text-dark',
                            'revoked' => 'bg-danger',
                            default => 'bg-secondary',
                            };
                            @endphp
                            <span class="badge {{ $histBadge }}">{{ ucfirst($histAcc->status) }}</span>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif

{{-- ══ Evaluation Form ══ --}}
<form id="evaluation-form"
    data-url="{{ route('admin.hcd.applications.finalize_evaluation', $application->id) }}">
    @csrf

    @if ($pendingRenewalOrReinstatement)
        <div class="ai-card mb-4" style="border-left: 5px solid #1A4A8A;">
            <div class="ai-card-body p-4 text-center">
                <div style="width: 56px; height: 56px; background: #e8f0fe; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 15px;">
                    <i class="bi bi-info-circle fs-3" style="color: #1A4A8A;"></i>
                </div>
                <h5 class="fw-bold mb-2" style="color: #1A4A8A; font-family: 'Outfit', sans-serif;">Currently Applying for {{ ucfirst($pendingRenewalOrReinstatement->application_type) }}</h5>
                <p class="text-muted mb-0" style="max-width: 600px; margin: 0 auto; font-size: 0.95rem; line-height: 1.6;">
                    This First Aid Training Provider has submitted a pending <strong>{{ ucfirst($pendingRenewalOrReinstatement->application_type) }}</strong> application.
                    The active accredited documents and instructor credentials are hidden because a new application is currently in progress.
                </p>
                <div class="mt-4">
                    <a href="{{ route('admin.hcd.applications.show', $pendingRenewalOrReinstatement->id) }}" class="btn btn-primary btn-sm fw-bold px-4 py-2" style="border-radius: 8px; box-shadow: 0 4px 10px rgba(13,110,253,0.15);">
                        <i class="bi bi-arrow-right-circle me-1"></i> View Pending {{ ucfirst($pendingRenewalOrReinstatement->application_type) }}
                    </a>
                </div>
            </div>
        </div>
    @else
    {{-- ── Documents Card ── --}}
    @php
        $totalDocs = $application->documents->count();
        $approvedDocs = $application->documents->where('status', 'approved')->count();
    @endphp
    <div class="ai-card mb-4">
        <div class="ai-card-header" style="cursor:pointer;" data-bs-toggle="collapse" data-bs-target="#submittedDocumentsBody" 
             aria-expanded="{{ $isAccredited || $isApproved || $isRejected ? 'false' : 'true' }}">
            <div style="width:32px;height:32px;background:linear-gradient(135deg,#1A4A8A,#0D2B55);border-radius:8px;display:flex;align-items:center;justify-content:center;">
                <i class="bi bi-folder2-open text-white" style="font-size:.95rem;"></i>
            </div>
            <h5 class="mb-0">Submitted Documents</h5>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <span class="badge bg-success" id="submitted-docs-progress" style="font-size:.75rem;">
                    {{ $approvedDocs }} / {{ $totalDocs }} Accepted
                </span>
                <i class="bi bi-chevron-down" id="docsChevron"></i>
            </div>
        </div>

        <div id="submittedDocumentsBody" class="collapse {{ $isAccredited || $isApproved || $isRejected ? '' : 'show' }}">
            <div class="pt-2">
                @if($application->documents->count() > 0)
                <div class="row g-3">
                    @foreach($grouped as $typeId => $docs)
                    @php
                        $sectionName = optional($docs->first()?->documentField?->documentType)->name ?? 'General Documents';
                        $totalDocsInFolder = $docs->count();
                        $approvedDocsInFolder = $docs->where('status', 'approved')->count();
                    @endphp
                    <div class="col-md-6" id="folder-section-{{ $typeId }}">
                        <div class="doc-section">
                            <div class="doc-section-header d-flex justify-content-between align-items-center"
                                 style="cursor:pointer;" data-bs-toggle="collapse" data-bs-target="#folder-body-{{ $typeId }}"
                                 aria-expanded="true">
                                <div>
                                    <i class="bi bi-folder-fill me-1"></i> {{ $sectionName }}
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-secondary" id="folder-progress-{{ $typeId }}" style="font-size:.72rem;">
                                        {{ $approvedDocsInFolder }} / {{ $totalDocsInFolder }} Accepted
                                    </span>
                                    <i class="bi bi-chevron-down" id="folder-chevron-{{ $typeId }}"></i>
                                </div>
                            </div>

                            <div id="folder-body-{{ $typeId }}" class="collapse show">
                                @foreach($docs as $doc)
                                @php
                                $field = $doc->documentField;
                                $userDoc = $doc->userDocument;
                                $inputType = $field?->input_type ?? 'text';
                                $filePath = $userDoc?->file_path;
                                $textVal = $userDoc?->value;

                                // Normalise: treat anything not approved/rejected/returned as pending for JS
                                $evalStatus = in_array($doc->status, ['approved','rejected','returned']) ? $doc->status : 'pending';

                                $badgeClass = match($doc->status) {
                                'approved' => 'doc-badge-approved',
                                'rejected' => 'doc-badge-for_revision',
                                'returned' => 'doc-badge-for_revision',
                                'for_revision' => 'doc-badge-for_revision',
                                default => 'doc-badge-pending',
                                };
                                $badgeLabel = match($doc->status) {
                                'approved' => 'Approved',
                                'rejected' => ($currentStatus === 'For Update') ? 'Awaiting Re-upload' : 'Rejected',
                                'returned' => 'Awaiting Re-upload',
                                'for_revision' => 'For Revision',
                                default => 'Pending',
                                };
                                @endphp
                                <div class="doc-row" id="doc-row-{{ $doc->id }}">
                                    {{-- Hidden form inputs --}}
                                    <input type="hidden" name="evaluations[{{ $doc->id }}][id]" value="{{ $doc->id }}">
                                    <input type="hidden" name="evaluations[{{ $doc->id }}][status]"
                                        id="status-input-{{ $doc->id }}" value="{{ $evalStatus }}" data-db-status="{{ $doc->status }}">

                                    {{-- Field name --}}
                                    <div class="doc-field-name">
                                        @if($inputType === 'file') <i class="bi bi-file-earmark-pdf text-danger me-1"></i>
                                        @elseif($inputType === 'date') <i class="bi bi-calendar-event text-info me-1"></i>
                                        @else <i class="bi bi-fonts text-secondary me-1"></i>
                                        @endif
                                        {{ $field?->name ?? 'Unknown Field' }}
                                    </div>

                                    {{-- Value display --}}
                                    @if($inputType === 'date' && $textVal)
                                    <div class="doc-value">{{ \Carbon\Carbon::parse($textVal)->format('M d, Y') }}</div>
                                    @elseif($inputType === 'text' && $textVal)
                                    <div class="doc-value">{{ $field ? $field->displayValue($textVal) : $textVal }}</div>
                                    @elseif($inputType === 'file')
                                    <div class="doc-value text-muted" style="font-size:.75rem;">
                                        {{ $filePath ? basename($filePath) : 'No file' }}
                                    </div>
                                    @endif

                                    {{-- Status badge --}}
                                    <span class="doc-badge {{ $badgeClass }}" id="badge-{{ $doc->id }}">{{ $badgeLabel }}</span>

                                    {{-- View button --}}
                                    @if($inputType === 'file' && $filePath)
                                    <div class="doc-actions">
                                        <a href="{{ route('admin.hcd.documents.view', $doc->id) }}?v={{ $doc->updated_at->timestamp ?? time() }}"
                                            data-file-modal data-file-title="{{ $field?->name ?? 'Document' }}"
                                            class="btn btn-outline-primary btn-xs px-2 py-0"
                                            style="font-size:.78rem;">
                                            <i class="bi bi-eye me-1"></i>View
                                        </a>
                                    </div>
                                    @endif

                                    {{-- Approve / Reject buttons + Reject panel (hidden once all docs approved) --}}
                                    @if(!$isViewOnly && !$allApproved && !in_array($currentStatus, ['Scheduled for Interview', 'Awaiting Payment', 'Payment Verification', 'Approved', 'Rejected']) && !$isAccredited)
                                        @if($currentStatus !== 'For Update')
                                        <div class="doc-eval-actions pct-working-only" style="display: flex !important;">
                                            <button type="button"
                                                class="btn-eval btn-approve {{ $evalStatus === 'approved' ? 'active' : '' }}"
                                                data-doc-id="{{ $doc->id }}"
                                                onclick="evaluateItem({{ $doc->id }}, 'approved')">
                                                <i class="bi bi-check-circle-fill"></i> Approve
                                            </button>
                                            <button type="button"
                                                class="btn-eval btn-reject {{ $evalStatus === 'rejected' ? 'active' : '' }}"
                                                data-doc-id="{{ $doc->id }}"
                                                onclick="evaluateItem({{ $doc->id }}, 'rejected')">
                                                <i class="bi bi-x-circle-fill"></i> Reject
                                            </button>
                                        </div>
                                        @endif
                                        <div class="reject-panel" id="reject-panel-{{ $doc->id }}"
                                            style="{{ $evalStatus === 'rejected' ? '' : 'display:none;' }}">
                                            <label class="reject-remarks-label">
                                                <i class="bi bi-pencil-square me-1"></i>Rejection Remarks <span class="text-muted">(optional)</span>
                                            </label>
                                            <textarea class="reject-remarks-input"
                                                name="evaluations[{{ $doc->id }}][remarks]"
                                                id="remarks-{{ $doc->id }}"
                                                placeholder="Explain why this document was rejected…"
                                                rows="2"
                                                data-default-readonly="{{ ($doc->status === 'returned' || $currentStatus === 'For Update') ? 'true' : 'false' }}"
                                                {{ ($doc->status === 'returned' || $currentStatus === 'For Update' || !$isWorkingHours) ? 'readonly' : '' }}>{{ $doc->remarks }}</textarea>
                                        </div>
                                    @endif

                                </div>{{-- /doc-row --}}
                                @endforeach
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
                @else
                <div class="alert alert-secondary text-center mb-0">
                    No documents have been uploaded for this application.
                </div>
                @endif
            </div>
        </div>
    </div>
    @endif

    {{-- ── Instructor Credentials Card ── --}}
    @if(!$pendingRenewalOrReinstatement && $applicationInstructors && $applicationInstructors->count() > 0)
    @php
        $totalInstructorItems = 0;
        $approvedInstructorItems = 0;
        foreach($applicationInstructors as $inst) {
            $totalInstructorItems += $inst->credentials->count() + 1;
            $approvedInstructorItems += $inst->credentials->where('status', 'approved')->count();
            if ($inst->status === 'approved') {
                $approvedInstructorItems += 1;
            }
        }
    @endphp
    <div class="ai-card mt-4">
        <div class="ai-card-header" style="cursor:pointer;" data-bs-toggle="collapse" data-bs-target="#instructorCredentialsBody"
             aria-expanded="{{ $isAccredited || $isApproved || $isRejected ? 'false' : 'true' }}">
            <div style="width:32px;height:32px;background:linear-gradient(135deg,#1A4A8A,#0D2B55);border-radius:8px;display:flex;align-items:center;justify-content:center;">
                <i class="bi bi-people-fill text-white" style="font-size:.95rem;"></i>
            </div>
            <h5 class="mb-0">Instructor Credentials</h5>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <span class="badge bg-success" id="instructor-creds-progress" style="font-size:.75rem;">
                    {{ $approvedInstructorItems }} / {{ $totalInstructorItems }} Accepted
                </span>
                <i class="bi bi-chevron-down" id="credsChevron"></i>
            </div>
        </div>

        <div id="instructorCredentialsBody" class="collapse {{ $isAccredited || $isApproved || $isRejected ? '' : 'show' }}">
            <div class="pt-2">
                <div class="row g-3">
                    @foreach($applicationInstructors as $instructor)
                    @php
                        $totalInstItems = $instructor->credentials->count() + 1;
                        $approvedInstItems = $instructor->credentials->where('status', 'approved')->count() + ($instructor->status === 'approved' ? 1 : 0);
                    @endphp
                    <div class="col-md-12" id="instructor-section-{{ $instructor->id }}">
                        <div class="doc-section">
                            <div class="doc-section-header d-flex justify-content-between align-items-center"
                                 style="cursor:pointer;" data-bs-toggle="collapse" data-bs-target="#instructor-body-{{ $instructor->id }}"
                                 aria-expanded="true">
                                <div><i class="bi bi-person-badge-fill me-1"></i> {{ trim($instructor->first_name . ' ' . $instructor->middle_name . ' ' . $instructor->last_name) }} @if(!empty($instructor->ins_sex)) <span class="badge bg-light text-dark border ms-1" style="font-size:.72rem;">{{ $instructor->ins_sex }}</span> @endif</div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-secondary me-2" id="instructor-progress-{{ $instructor->id }}" style="font-size:.72rem;">
                                        {{ $approvedInstItems }} / {{ $totalInstItems }} Accepted
                                    </span>
                                    @if($isAccredited && $application->accreditation->status === 'active' && in_array($instructor->update_request_status, ['none', 'completed']))
                                    <button type="button" class="btn btn-outline-warning btn-xs py-0 px-2" style="font-size:.72rem;" data-bs-toggle="modal" data-bs-target="#reqModal-inst-{{ $instructor->id }}" onclick="event.stopPropagation();">
                                        <i class="bi bi-pencil-square me-1"></i>Request Update
                                    </button>
                                    @endif
                                    <i class="bi bi-chevron-down" id="instructor-chevron-{{ $instructor->id }}"></i>
                                </div>
                            </div>

                            <div id="instructor-body-{{ $instructor->id }}" class="collapse show">
                                {{-- Update request status banners (non-none states) --}}
                                @if($instructor->update_request_status === 'admin_requested')
                                <div class="m-3 mb-0 p-3 rounded" style="background-color: #e0f7fa; color: #006064; border: 1px solid #b2ebf2;">
                                    <i class="bi bi-hourglass-split me-1"></i>
                                    <strong>Awaiting Applicant Upload</strong><br>
                                    @if($instructor->update_request_fields)
                                    <div class="mt-1" style="font-size:0.85rem;">
                                        <span class="fw-semibold">Fields:</span>
                                        <ul class="mb-0 mt-1" style="padding-left:1.2rem;">
                                            @foreach($instructor->update_request_fields as $field)
                                            <li>
                                                @if($field === 'service_agreement') Service Agreement between FATPro head and instructor
                                                @elseif($field === 'cv') Instructor CV / Resume
                                                @elseif($field === 'EMS') TESDA EMS NC II/III
                                                @elseif($field === 'TM1') TESDA TM1
                                                @elseif($field === 'NTTC') TESDA NTTC
                                                @else {{ $field }}
                                                @endif
                                            </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    @endif
                                </div>
                                @elseif($instructor->update_request_status === 'pending_review')
                                <div class="m-3 mb-0 p-3 rounded" style="background-color: #fff8e1; color: #f57f17; border: 1px solid #ffecb3;">
                                    <i class="bi bi-upload me-1"></i>
                                    <strong>Applicant Uploaded — Pending Re-evaluation</strong><br>
                                    <span style="font-size:0.85rem;">Review the updated credentials below and approve or reject them. Use the action button at the bottom of this section to complete or send a revision request.</span>
                                </div>
                                @elseif($instructor->update_request_status === 'completed' && session('instructor_update_completed_id') == $instructor->id)
                                <div class="m-3 mb-0 p-3 rounded auto-dismiss-5s" style="background-color: #e8f5e9; color: #2e7d32; border: 1px solid #c8e6c9; transition: opacity 0.6s ease-out, max-height 0.6s ease-out;">
                                    <i class="bi bi-check-circle-fill me-1"></i>
                                    <strong>Update Completed</strong><br>
                                    <span style="font-size:0.85rem;">All updated credentials have been approved and the applicant was notified.</span>
                                </div>
                                @endif


                                @if($isAccredited && $instructor->update_request_status !== 'pending_review')
                                {{-- Instructor Credentials Summary Table (Active FATPro Table Design) --}}
                                <div class="mt-3 mb-3 px-3">
                                    <div class="table-responsive">
                                        <table id="instructor-credentials-table-{{ $instructor->id }}" class="table table-striped table-bordered jambo_table bulk_action table-compact dynamic-table" style="width:100%" data-order="[]">
                                             <thead>
                                                 <tr class="headings">
                                                     <th class="column-title">Credential / Certificate Type</th>
                                                     <th class="column-title">Certificate Number</th>
                                                     <th class="column-title text-center">Issued On</th>
                                                     <th class="column-title text-center">Valid Until</th>
                                                     <th class="column-title no-link last text-center no-sort"><span class="nobr">File View</span></th>
                                                 </tr>
                                             </thead>
                                             <tbody>
                                                 @php
                                                     $sortedCredentials = $instructor->credentials->sortBy(function($c) {
                                                         return match($c->type) {
                                                             'NTTC'  => 1,
                                                             'TM1'   => 2,
                                                             'EMS'   => 3,
                                                             default => 50,
                                                         };
                                                     });
                                                 @endphp
                                                 @foreach($sortedCredentials as $credItem)
                                                 <tr class="even pointer">
                                                     <td><strong>
                                                         @if($credItem->type === 'EMS') TESDA Emergency Medical Services NC II or III Certificate
                                                         @elseif($credItem->type === 'TM1') TESDA Trainers Methodology Certificate 1
                                                         @elseif($credItem->type === 'NTTC') TESDA National TVET Trainer Certificate
                                                         @else {{ $credItem->type }} Credential
                                                         @endif
                                                     </strong></td>
                                                     <td>{{ $credItem->number ?? '—' }}</td>
                                                     <td class="text-center">{{ $credItem->issued_date ? \Carbon\Carbon::parse($credItem->issued_date)->format('M d, Y') : '—' }}</td>
                                                     <td class="text-center">
                                                         @if($credItem->validity_date)
                                                             @php
                                                                 $isPast = \Carbon\Carbon::parse($credItem->validity_date)->endOfDay()->isPast();
                                                             @endphp
                                                             <div>{{ \Carbon\Carbon::parse($credItem->validity_date)->format('M d, Y') }}</div>
                                                             @if($isPast)
                                                                 <span class="badge bg-danger text-white mt-1" style="font-size:.72rem; padding: 3px 8px; border-radius: 4px;"><i class="bi bi-exclamation-triangle-fill me-1"></i>Expired</span>
                                                             @else
                                                                 <span class="badge bg-success text-white mt-1" style="font-size:.72rem; padding: 3px 8px; border-radius: 4px;"><i class="bi bi-check-circle-fill me-1"></i>Valid</span>
                                                             @endif
                                                         @else
                                                             —
                                                         @endif
                                                     </td>
                                                     <td class="last text-center" style="white-space:nowrap;">
                                                         @if($credItem->pdf_path)
                                                         <a href="{{ route('admin.hcd.instructors.credentials.view', $credItem->id) }}?v={{ $credItem->updated_at->timestamp ?? time() }}" data-file-modal data-file-title="{{ $credItem->type }} Credential" class="btn btn-info btn-xs m-0">
                                                             <i class="fas fa-eye me-1"></i> View
                                                         </a>
                                                         @else
                                                         <span class="text-muted small">No file</span>
                                                         @endif
                                                     </td>
                                                 </tr>
                                                 @endforeach
                                             </tbody>
                                         </table>
                                    </div>
                                </div>
                                @else
                                {{-- Non-active / Under Evaluation: Original evaluation cards with text details and evaluation buttons --}}
                                 @php
                                     $sortedEvalCredentials = $instructor->credentials->sortBy(function($c) {
                                         return match($c->type) {
                                             'NTTC'  => 1,
                                             'TM1'   => 2,
                                             'EMS'   => 3,
                                             default => 50,
                                         };
                                     });
                                 @endphp
                                 @foreach($sortedEvalCredentials as $credential)
                                @php
                                $evalStatusCred = in_array($credential->status, ['approved','rejected','returned']) ? $credential->status : 'pending';
                                $isRequestedCred = is_array($instructor->update_request_fields) && in_array($credential->type, $instructor->update_request_fields);
                                $isExpiredCred = $credential->validity_date && \Carbon\Carbon::parse($credential->validity_date)->endOfDay()->isPast()
                                    && !in_array($credential->status, ['approved','rejected','returned','for_revision']);

                                if ($instructor->update_request_status === 'admin_requested' && $isRequestedCred) {
                                $badgeClassCred = 'doc-badge-pending';
                                $badgeLabelCred = 'Awaiting Upload';
                                } elseif ($isExpiredCred) {
                                $badgeClassCred = 'doc-badge-expired';
                                $badgeLabelCred = 'Expired';
                                } else {
                                $badgeClassCred = match($credential->status) {
                                'approved' => 'doc-badge-approved',
                                'rejected' => 'doc-badge-for_revision',
                                'returned' => 'doc-badge-for_revision',
                                'for_revision' => 'doc-badge-for_revision',
                                default => 'doc-badge-pending',
                                };
                                $badgeLabelCred = match($credential->status) {
                                'approved' => 'Approved',
                                'rejected' => ($currentStatus === 'For Update') ? 'Awaiting Re-upload' : 'Rejected',
                                'returned' => 'Awaiting Re-upload',
                                'for_revision' => 'For Revision',
                                default => 'Pending',
                                };
                                }
                                @endphp
                                <div class="doc-row" id="doc-row-cred-{{ $credential->id }}">
                                    <input type="hidden" name="credential_evaluations[{{ $credential->id }}][id]" value="{{ $credential->id }}">
                                    <input type="hidden" name="credential_evaluations[{{ $credential->id }}][status]" id="status-input-cred-{{ $credential->id }}" value="{{ $evalStatusCred }}" data-db-status="{{ $credential->status }}">

                                    <div class="doc-field-name">
                                        <div class="d-flex align-items-center mb-1">
                                            <i class="bi bi-file-earmark-pdf text-danger me-1"></i>
                                            <span class="fw-bold">
                                                @if($credential->type === 'EMS')
                                                TESDA Emergency Medical Services NC II or III Certificate
                                                @elseif($credential->type === 'TM1')
                                                TESDA Trainers Methodology Certificate 1
                                                @elseif($credential->type === 'NTTC')
                                                TESDA National TVET Trainer Certificate
                                                @else
                                                {{ $credential->type }} Credential
                                                @endif
                                            </span>
                                        </div>
                                        <div class="ms-4 text-muted" style="font-size: 0.78rem; line-height: 1.5;">
                                            @if($credential->number)
                                            <div><strong style="color:#555;">Certificate Number:</strong> {{ $credential->number }}</div>
                                            @endif
                                            @if($credential->issued_date)
                                            <div><strong style="color:#555;">Issued On:</strong> {{ \Carbon\Carbon::parse($credential->issued_date)->format('M d, Y') }}</div>
                                            @endif
                                            @if($credential->validity_date)
                                            <div><strong style="color:#555;">Valid Until:</strong> {{ \Carbon\Carbon::parse($credential->validity_date)->format('M d, Y') }}</div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="doc-value text-muted" style="font-size:.75rem;">
                                        {{ $credential->pdf_path ? basename($credential->pdf_path) : 'No file' }}
                                    </div>

                                    <span class="doc-badge {{ $badgeClassCred }}" id="badge-cred-{{ $credential->id }}">{{ $badgeLabelCred }}</span>

                                    @if($credential->pdf_path || ($isAccredited && $allApproved && $instructor->update_request_status === 'none'))
                                    <div class="doc-actions">
                                        @if($credential->pdf_path)
                                        <a href="{{ route('admin.hcd.instructors.credentials.view', $credential->id) }}?v={{ $credential->updated_at->timestamp ?? time() }}" data-file-modal data-file-title="{{ $credential->type }} Credential" class="btn btn-outline-primary btn-xs px-2 py-0" style="font-size:.78rem;">
                                            <i class="bi bi-eye me-1"></i>View
                                        </a>
                                        @endif
                                    </div>
                                    @endif

                                    @php
                                    $isRequested = $instructor->update_request_status === 'pending_review' &&
                                    (empty($instructor->update_request_fields) || (is_array($instructor->update_request_fields) && in_array($credential->type, $instructor->update_request_fields)) || $credential->status === 'pending');
                                    $showEvalButtons = !$isViewOnly && ((!$allApproved && !in_array($currentStatus, ['Scheduled for Interview', 'Awaiting Payment', 'Payment Verification', 'Approved', 'Rejected']) && !$isAccredited) || $isRequested);
                                    @endphp

                                    @if($showEvalButtons)
                                        @if($currentStatus !== 'For Update')
                                        <div class="doc-eval-actions pct-working-only" style="display: flex !important;">
                                            <button type="button" class="btn-eval btn-approve {{ $evalStatusCred === 'approved' ? 'active' : '' }}" data-doc-id="cred-{{ $credential->id }}" onclick="evaluateItem('cred-{{ $credential->id }}', 'approved')">
                                                <i class="bi bi-check-circle-fill"></i> Approve
                                            </button>
                                            <button type="button" class="btn-eval btn-reject {{ $evalStatusCred === 'rejected' ? 'active' : '' }}" data-doc-id="cred-{{ $credential->id }}" onclick="evaluateItem('cred-{{ $credential->id }}', 'rejected')">
                                                <i class="bi bi-x-circle-fill"></i> Reject
                                            </button>
                                        </div>
                                        @endif
                                        <div class="reject-panel" id="reject-panel-cred-{{ $credential->id }}" style="{{ $evalStatusCred === 'rejected' ? '' : 'display:none;' }}">
                                            <label class="reject-remarks-label"><i class="bi bi-pencil-square me-1"></i>Rejection Remarks <span class="text-muted">(optional)</span></label>
                                            <textarea class="reject-remarks-input"
                                                name="credential_evaluations[{{ $credential->id }}][remarks]"
                                                id="remarks-cred-{{ $credential->id }}"
                                                placeholder="Explain why this document was rejected…"
                                                rows="2"
                                                data-default-readonly="{{ ($credential->status === 'returned' || $currentStatus === 'For Update') ? 'true' : 'false' }}"
                                                {{ ($credential->status === 'returned' || $currentStatus === 'For Update' || !$isWorkingHours) ? 'readonly' : '' }}>{{ $credential->remarks }}</textarea>
                                        </div>
                                    @endif
                                </div>
                                @endforeach
                                @endif

                                {{-- CV / Resume. Evaluated in its own right (cv_status), so a
                                     wrong CV can be rejected without touching the service
                                     agreement. Instructors with no CV on file stay read-only. --}}
                                @php
                                $cvStatus = in_array($instructor->cv_status, ['approved','rejected','returned']) ? $instructor->cv_status : 'pending';
                                $isCvRequested = $instructor->update_request_status === 'pending_review' &&
                                    (empty($instructor->update_request_fields) || (is_array($instructor->update_request_fields) && in_array('cv', $instructor->update_request_fields)));

                                if ($instructor->update_request_status === 'admin_requested'
                                    && is_array($instructor->update_request_fields)
                                    && in_array('cv', $instructor->update_request_fields)) {
                                    $cvBadgeClass = 'doc-badge-pending';
                                    $cvBadgeLabel = 'Awaiting Upload';
                                } else {
                                    $cvBadgeClass = match($cvStatus) {
                                        'approved' => 'doc-badge-approved',
                                        'rejected' => 'doc-badge-for_revision',
                                        'returned' => 'doc-badge-for_revision',
                                        default    => 'doc-badge-pending',
                                    };
                                    $cvBadgeLabel = match($cvStatus) {
                                        'approved' => 'Accepted',
                                        'rejected' => 'Rejected',
                                        'returned' => 'Requires Resubmission',
                                        default    => 'Pending',
                                    };
                                }

                                $showCvEvalButtons = $instructor->cv_path && !$isViewOnly && ((!$allApproved && !in_array($currentStatus, ['Scheduled for Interview', 'Awaiting Payment', 'Payment Verification', 'Approved', 'Rejected']) && !$isAccredited) || $isCvRequested);
                                @endphp
                                <div class="doc-row">
                                    <div class="doc-field-name">
                                        <i class="bi bi-file-earmark-person text-primary me-1"></i>
                                        <span class="fw-bold">Instructor CV / Resume</span>
                                    </div>
                                    <div class="doc-value text-muted" style="font-size:.75rem;">
                                        {{ $instructor->cv_path ? basename($instructor->cv_path) : 'No file' }}
                                    </div>

                                    @if($instructor->cv_path)
                                    <input type="hidden" name="cv_evaluations[{{ $instructor->id }}][id]" value="{{ $instructor->id }}">
                                    <input type="hidden" name="cv_evaluations[{{ $instructor->id }}][status]" id="status-input-cv-{{ $instructor->id }}" value="{{ $cvStatus }}" data-db-status="{{ $instructor->cv_status }}">
                                    <span class="doc-badge {{ $cvBadgeClass }}" id="badge-cv-{{ $instructor->id }}">{{ $cvBadgeLabel }}</span>

                                    <div class="doc-actions">
                                        <a href="{{ route('admin.hcd.instructors.cv.view', $instructor->id) }}?v={{ $instructor->updated_at->timestamp ?? time() }}" data-file-modal data-file-title="CV / Resume – {{ $instructor->first_name }} {{ $instructor->last_name }}" class="btn btn-outline-primary btn-xs px-2 py-0" style="font-size:.78rem;">
                                            <i class="bi bi-eye me-1"></i>View
                                        </a>
                                    </div>

                                    @if($showCvEvalButtons)
                                        @if($currentStatus !== 'For Update')
                                        <div class="doc-eval-actions pct-working-only" style="display: flex !important;">
                                            <button type="button" class="btn-eval btn-approve {{ $cvStatus === 'approved' ? 'active' : '' }}" data-doc-id="cv-{{ $instructor->id }}" onclick="evaluateItem('cv-{{ $instructor->id }}', 'approved')">
                                                <i class="bi bi-check-circle-fill"></i> Approve
                                            </button>
                                            <button type="button" class="btn-eval btn-reject {{ $cvStatus === 'rejected' ? 'active' : '' }}" data-doc-id="cv-{{ $instructor->id }}" onclick="evaluateItem('cv-{{ $instructor->id }}', 'rejected')">
                                                <i class="bi bi-x-circle-fill"></i> Reject
                                            </button>
                                        </div>
                                        @endif
                                        <div class="reject-panel" id="reject-panel-cv-{{ $instructor->id }}" style="{{ $cvStatus === 'rejected' ? '' : 'display:none;' }}">
                                            <label class="reject-remarks-label"><i class="bi bi-pencil-square me-1"></i>Rejection Remarks <span class="text-muted">(optional)</span></label>
                                            <textarea class="reject-remarks-input"
                                                name="cv_evaluations[{{ $instructor->id }}][remarks]"
                                                id="remarks-cv-{{ $instructor->id }}"
                                                placeholder="Explain why this CV was rejected…"
                                                rows="2"
                                                data-default-readonly="{{ ($instructor->cv_status === 'returned' || $currentStatus === 'For Update') ? 'true' : 'false' }}"
                                                {{ ($instructor->cv_status === 'returned' || $currentStatus === 'For Update' || !$isWorkingHours) ? 'readonly' : '' }}>{{ $instructor->cv_remarks }}</textarea>
                                        </div>
                                    @endif
                                    @endif
                                </div>

                                {{-- Service Agreement --}}
                                @php
                                $evalStatus = in_array($instructor->status, ['approved','rejected','returned']) ? $instructor->status : 'pending';
                                $isSaRequested = is_array($instructor->update_request_fields) && in_array('service_agreement', $instructor->update_request_fields);

                                if ($instructor->update_request_status === 'admin_requested' && $isSaRequested) {
                                $badgeClass = 'doc-badge-pending';
                                $badgeLabel = 'Awaiting Upload';
                                } else {
                                $badgeClass = match($instructor->status) {
                                'approved' => 'doc-badge-approved',
                                'rejected' => 'doc-badge-for_revision',
                                'returned' => 'doc-badge-for_revision',
                                'for_revision' => 'doc-badge-for_revision',
                                default => 'doc-badge-pending',
                                };
                                $badgeLabel = match($instructor->status) {
                                'approved' => 'Approved',
                                'rejected' => ($currentStatus === 'For Update') ? 'Awaiting Re-upload' : 'Rejected',
                                'returned' => 'Awaiting Re-upload',
                                'for_revision' => 'For Revision',
                                default => 'Pending',
                                };
                                }
                                @endphp
                                <div class="doc-row" id="doc-row-inst-{{ $instructor->id }}">
                                    <input type="hidden" name="instructor_evaluations[{{ $instructor->id }}][id]" value="{{ $instructor->id }}">
                                    <input type="hidden" name="instructor_evaluations[{{ $instructor->id }}][status]" id="status-input-inst-{{ $instructor->id }}" value="{{ $evalStatus }}" data-db-status="{{ $instructor->status }}">

                                    <div class="doc-field-name">
                                        <i class="bi bi-file-earmark-pdf text-danger me-1"></i>
                                        <span class="fw-bold">Service Agreement between FATPro head and instructor</span>
                                    </div>
                                    <div class="doc-value text-muted" style="font-size:.75rem;">
                                        {{ $instructor->service_agreement_path ? basename($instructor->service_agreement_path) : 'No file' }}
                                    </div>

                                    <span class="doc-badge {{ $badgeClass }}" id="badge-inst-{{ $instructor->id }}">{{ $badgeLabel }}</span>

                                    @if($instructor->service_agreement_path || ($isAccredited && $allApproved && $instructor->update_request_status === 'none'))
                                    <div class="doc-actions">
                                        @if($instructor->service_agreement_path)
                                        <a href="{{ route('admin.hcd.instructors.service_agreement.view', $instructor->id) }}?v={{ $instructor->updated_at->timestamp ?? time() }}" data-file-modal data-file-title="Service Agreement – {{ $instructor->first_name }} {{ $instructor->last_name }}" class="btn btn-outline-primary btn-xs px-2 py-0" style="font-size:.78rem;">
                                            <i class="bi bi-eye me-1"></i>View
                                        </a>
                                        @endif
                                    </div>
                                    @endif

                                    @php
                                    $isSaRequested = $instructor->update_request_status === 'pending_review' &&
                                    (empty($instructor->update_request_fields) || (is_array($instructor->update_request_fields) && in_array('service_agreement', $instructor->update_request_fields)) || $instructor->status === 'pending');
                                    $showSaEvalButtons = !$isViewOnly && ((!$allApproved && !in_array($currentStatus, ['Scheduled for Interview', 'Awaiting Payment', 'Payment Verification', 'Approved', 'Rejected']) && !$isAccredited) || $isSaRequested);
                                    @endphp

                                    @if($showSaEvalButtons)
                                        @if($currentStatus !== 'For Update')
                                        <div class="doc-eval-actions pct-working-only" style="display: flex !important;">
                                            <button type="button" class="btn-eval btn-approve {{ $evalStatus === 'approved' ? 'active' : '' }}" data-doc-id="inst-{{ $instructor->id }}" onclick="evaluateItem('inst-{{ $instructor->id }}', 'approved')">
                                                <i class="bi bi-check-circle-fill"></i> Approve
                                            </button>
                                            <button type="button" class="btn-eval btn-reject {{ $evalStatus === 'rejected' ? 'active' : '' }}" data-doc-id="inst-{{ $instructor->id }}" onclick="evaluateItem('inst-{{ $instructor->id }}', 'rejected')">
                                                <i class="bi bi-x-circle-fill"></i> Reject
                                            </button>
                                        </div>
                                        @endif
                                        <div class="reject-panel" id="reject-panel-inst-{{ $instructor->id }}" style="{{ $evalStatus === 'rejected' ? '' : 'display:none;' }}">
                                            <label class="reject-remarks-label"><i class="bi bi-pencil-square me-1"></i>Rejection Remarks <span class="text-muted">(optional)</span></label>
                                            <textarea class="reject-remarks-input"
                                                name="instructor_evaluations[{{ $instructor->id }}][remarks]"
                                                id="remarks-inst-{{ $instructor->id }}"
                                                placeholder="Explain why this document was rejected…"
                                                rows="2"
                                                data-default-readonly="{{ ($instructor->status === 'returned' || $currentStatus === 'For Update') ? 'true' : 'false' }}"
                                                {{ ($instructor->status === 'returned' || $currentStatus === 'For Update' || !$isWorkingHours) ? 'readonly' : '' }}>{{ $instructor->remarks }}</textarea>
                                        </div>
                                    @endif
                                </div>

                                {{-- Instructor Evaluation Dynamic Action Bar --}}
                                @if(!$isViewOnly && ($instructor->update_request_status === 'pending_review' || ($isAccredited && $hasPendingUpdate)))
                                <div class="m-3 mt-3 p-3 rounded d-flex align-items-center justify-content-between flex-wrap gap-2"
                                     id="instructor-action-panel-{{ $instructor->id }}"
                                     style="background-color: #f8fafc; border: 1px solid #e2e8f0;">
                                    <div>
                                        <strong id="instructor-action-title-{{ $instructor->id }}" style="color: #2A3F54;">Instructor Evaluation Action</strong><br>
                                        <span id="instructor-action-desc-{{ $instructor->id }}" style="font-size:0.85rem;" class="text-muted">
                                            Approve or reject all requested credentials above to complete this review.
                                        </span>
                                    </div>
                                    <div id="instructor-action-btn-container-{{ $instructor->id }}">
                                        <button type="button"
                                                id="btn-instructor-action-{{ $instructor->id }}"
                                                class="btn btn-outline-secondary btn-sm fw-semibold px-4"
                                                style="border-radius:6px;"
                                                disabled>
                                            <i class="bi bi-clock-history me-1"></i> Pending Credentials
                                        </button>
                                    </div>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    @endif

</form>


{{-- ══ Interview Schedule Card ══ --}}
{{-- A renewal never has a schedule, a result, or a start/stop control — the branch
     below it still renders #btn-open-schedule, which is also the evaluation submit
     button, so hiding the card must not hide that. --}}
@if($interview && !$skipsInterview)
<div class="mt-3 mb-3"
    style="background:#fff;border:1px solid #dee2e6;border-radius:14px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.06);">

    {{-- Card Header --}}
    <div class="d-flex align-items-center justify-content-center gap-3 px-4 py-3"
        style="background:linear-gradient(135deg,#1A4A8A,#0D2B55);">
        <div style="width:38px;height:38px;background:rgba(255,255,255,.15);border-radius:8px;
                            display:flex;align-items:center;justify-content:center;">
            <i class="bi bi-calendar-check-fill text-white fs-5"></i>
        </div>
        <div class="text-start">
            <h6 class="text-white mb-0 fw-bold">Interview Schedule Details</h6>
        </div>
    </div>

    {{-- Card Body --}}
    <div class="px-4 pt-3 pb-2 text-center">
        {{-- Info chips row — centered --}}
        <div class="row g-2 mb-3 justify-content-center text-start">
            <div class="col-auto">
                <div style="background:#f0f5ff;border:1px solid #d0ddf7;border-radius:8px;padding:8px 14px;">
                    <div style="font-size:.7rem;color:#6b7c9e;font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:2px;">Date</div>
                    <div class="fw-semibold" style="font-size:.88rem;color:#1A3A6A;">{{ $interview->interview_date->format('F d, Y') }}</div>
                </div>
            </div>
            <div class="col-auto">
                <div style="background:#f0f5ff;border:1px solid #d0ddf7;border-radius:8px;padding:8px 14px;">
                    <div style="font-size:.7rem;color:#6b7c9e;font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:2px;">Time</div>
                    <div class="fw-semibold" style="font-size:.88rem;color:#1A3A6A;">{{ \Carbon\Carbon::parse($interview->interview_time)->format('h:i A') }}</div>
                </div>
            </div>
            <div class="col-auto">
                <div style="background:#f0f5ff;border:1px solid #d0ddf7;border-radius:8px;padding:8px 14px;">
                    <div style="font-size:.7rem;color:#6b7c9e;font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:2px;">Mode</div>
                    <div>
                        <span class="badge {{ $interview->mode === 'online' ? 'bg-info' : 'bg-secondary' }} text-white" style="font-size:.78rem;">
                            {{ strtoupper($interview->mode) }}
                        </span>
                    </div>
                </div>
            </div>
            @if($interview->venue)
            <div class="col-auto">
                <div style="background:#f0f5ff;border:1px solid #d0ddf7;border-radius:8px;padding:8px 14px;">
                    <div style="font-size:.7rem;color:#6b7c9e;font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:2px;">{{ $interview->mode === 'online' ? 'Meeting Link' : 'Venue' }}</div>
                    <div class="fw-semibold" style="font-size:.88rem;color:#1A3A6A;">
                        @if($interview->mode === 'online')
                        @php
                            $chipLink = $interview->venue;
                            if ($chipLink && !preg_match('/^https?:\/\//i', $chipLink)) {
                                $chipLink = 'https://' . $chipLink;
                            }
                        @endphp
                        <a href="{{ $chipLink }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;">Open Link <i class="bi bi-box-arrow-up-right ms-1" style="font-size:0.75rem;"></i></a>
                        @else
                        {{ $interview->venue }}
                        @endif
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>

    {{-- Card Footer — centered button --}}
    @if(!$isViewOnly && !$isRejected && !in_array($currentStatus, ['Awaiting Payment', 'Approved']) && ($activeStep === 5 && $pctStatus === 'paused'))
    <div class="px-4 py-2 text-center" style="border-top:1px solid #f0f0f0;">
        <button type="button"
            id="btn-open-schedule"
            class="btn btn-outline-primary btn-sm fw-semibold px-4"
            disabled
            data-bs-toggle="modal" data-bs-target="#scheduleInterviewModal"
            style="border-radius:6px;">
            <span id="btn-schedule-icon"></span>
            <span id="btn-schedule-text">Update Schedule</span>
        </button>
    </div>
    @endif

    {{-- Interview Result Actions / Status inside Card --}}
    @if(!$isAccredited && !$isApproved && $currentStatus !== 'Awaiting Payment')
    @if($isRejected)
    <div class="d-flex align-items-center justify-content-center gap-3 p-3 bg-light border-top" style="color: #dc3545;">
        <i class="bi bi-x-circle-fill fs-4 text-danger"></i>
        <div class="text-start">
            <div class="fw-bold" style="font-size:0.95rem;">Interview Result: Failed / Rejected</div>
            <small class="text-muted">This application did not pass the interview process.</small>
        </div>
    </div>
    @elseif(!$isViewOnly && $activeStep === 5 && $pctStatus === 'paused')
    {{-- Interview is scheduled, but PCT is paused (waiting to start) --}}
    <div class="px-4 py-3 bg-light border-top text-center">
        <p class="fw-semibold mb-2" style="font-size: 0.9rem; color: #2A3F54;">
            <i class="bi bi-play-circle-fill me-1 text-primary"></i>
            The interview is scheduled. Click below when it actually begins:
        </p>
        @php
            $interviewLink = '';
            if ($interview && $interview->mode === 'online' && !empty($interview->venue)) {
                $interviewLink = $interview->venue;
                if (!preg_match('/^https?:\/\//i', $interviewLink)) {
                    $interviewLink = 'https://' . $interviewLink;
                }
            }
        @endphp
        <form id="start-interview-form" action="{{ route('admin.hcd.applications.start_interview', $application->id) }}" method="POST"
              data-interview-mode="{{ $interview?->mode ?? '' }}"
              data-interview-link="{{ $interviewLink }}">
            @csrf
            <button type="submit" class="btn btn-primary btn-sm fw-bold px-4" style="border-radius:8px;">
                <span class="btn-text"><i class="bi bi-play-fill me-1"></i> Start Interview</span>
                <span class="btn-spinner d-none">
                    <span class="spinner-border spinner-border-sm me-1" role="status"></span> Starting...
                </span>
            </button>
        </form>
    </div>
    @elseif(!$isViewOnly && $activeStep === 5 && $pctStatus === 'active')
    {{-- Interview is Running --}}
    <div class="px-4 py-3 bg-light border-top text-center" style="background-color: #fff4e5 !important;">
        <p class="fw-bold mb-2 text-danger" style="font-size: 0.95rem; animation: pulse 2s infinite;">
            <i class="bi bi-record-circle-fill me-1"></i> Interview is currently running...
        </p>
        <button type="button" class="btn btn-danger btn-sm fw-bold px-4" style="border-radius:8px; box-shadow: 0 0 10px rgba(220,53,69,0.4);" data-bs-toggle="modal" data-bs-target="#stopInterviewModal">
            <i class="bi bi-stop-fill me-1"></i> Stop Interview
        </button>
    </div>
    @elseif(!$isViewOnly && $activeStep === 6)
    {{-- Interview completed, record result --}}
    <div class="px-4 py-3 bg-light border-top text-center">
        <p class="fw-semibold mb-2" style="font-size: 0.9rem; color: #2A3F54;">
            <i class="bi bi-question-circle-fill me-1 text-primary"></i>
            Please record the outcome of the scheduled interview:
        </p>
        <div class="d-flex justify-content-center gap-2 flex-wrap mt-2 pct-working-only" style="display: flex !important;">
            {{-- PASSED button --}}
            <button type="button"
                class="btn btn-success btn-sm fw-bold px-4"
                style="border-radius:8px;"
                data-bs-toggle="modal" data-bs-target="#passedConfirmModal">
                <i class="bi bi-check-circle-fill me-1"></i>Passed
            </button>
            {{-- NOT PASSED button --}}
            <button type="button"
                class="btn btn-danger btn-sm fw-bold px-4"
                style="border-radius:8px;"
                data-bs-toggle="modal" data-bs-target="#notPassedConfirmModal">
                <i class="bi bi-x-circle-fill me-1"></i>Not Passed
            </button>
        </div>
    </div>
    @endif
    @endif

</div>
@elseif(!$isViewOnly && !$isAccredited && !$isApproved && !in_array($currentStatus, ['Awaiting Payment', 'Payment Verification']))
{{-- The evaluation submit button, which doubles as "Set Schedule" once a new
     application reaches "Scheduled for Interview" without a booking yet.

     Both post-evaluation statuses have to be excluded, not just Awaiting Payment:
     a renewal skips the interview and lands on Awaiting Payment directly, then
     moves to Payment Verification when the applicant uploads proof — at which
     point there is nothing left to submit and the button was reappearing.
     "Scheduled for Interview" stays in scope on purpose: that is the state where
     an evaluator still needs it to open the scheduling modal. --}}
@if(!$isRejected)
<div class="mt-4 mb-4 text-center">
    <button type="button"
        id="btn-open-schedule"
        class="btn btn-outline-primary btn-sm fw-semibold px-4"
        disabled
        data-bs-toggle="modal" data-bs-target="#scheduleInterviewModal"
        style="border-radius:6px;">
        <span id="btn-schedule-icon"></span>
        <span id="btn-schedule-text">{{ $skipsInterview ? 'Save Approvals' : 'Set Schedule' }}</span>
    </button>
</div>
@endif
@elseif($hasPendingUpdate)
<div class="mt-4 mb-4 text-center">
    <button type="button"
        id="btn-open-schedule"
        class="btn btn-outline-primary btn-sm fw-semibold px-4"
        disabled
        style="border-radius:6px;">
        <span id="btn-schedule-icon"></span>
        <span id="btn-schedule-text">Pending Documents</span>
    </button>
</div>
@endif

{{-- ══ Awaiting Payment / Payment Verification Panels ══ --}}
@if(in_array($currentStatus, ['Awaiting Payment', 'Payment Verification']))
@if($isEvaluator && (!$application->payment || !$application->payment->signed_recommendation_letter))
<div class="ai-card mt-4">
    <div class="ai-card-header">
        <i class="bi bi-file-earmark-pdf fs-5 text-dark"></i>
        <h5>Recommendation Form</h5>
    </div>
    <div class="x_content p-3 mt-2">
        <p class="text-muted small">{{ $skipsInterview ? 'This renewal has passed evaluation — renewals require no interview.' : 'This application has passed the interview stage.' }} Fill out the recommendation form details and generate the PDF to print.</p>

        <form action="{{ route('admin.hcd.applications.generate_recommendation', $application->id) }}" method="POST" target="_blank" class="mb-3">
            @csrf
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Form Date</label>
                    <input type="date" name="date" class="form-control form-control-sm" value="{{ now()->format('Y-m-d') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold small">From Division</label>
                    <input type="text" name="from" class="form-control form-control-sm" value="Health Control Division (HCD)" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-semibold small">To Office</label>
                    <input type="text" name="to" class="form-control form-control-sm" value="Office of the Executive Director (OED)" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Specialization/Industry</label>
                    <input type="text" class="form-control form-control-sm" value="Not applicable for FATPro accreditation" disabled>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Evaluator Name</label>
                    <input type="text" name="evaluator" class="form-control form-control-sm" value="{{ auth()->user()->name }}" required>
                </div>
                <div class="col-md-12">
                    <label class="form-label fw-semibold small">
                        Interviewers (One per line) <span class="text-muted fw-normal" style="font-size: 0.72rem;">— Press Enter after each name to add each interviewer on a new line.</span>
                    </label>
                    <textarea name="interviewers" class="form-control form-control-sm" rows="3" placeholder="Enter interviewer names, one per line"></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Recommended By</label>
                    <input type="text" name="recommended_by" class="form-control form-control-sm" value="MARIA BEATRIZ G. VILLANUEVA, MD" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Approved By</label>
                    <input type="text" name="approved_by" class="form-control form-control-sm" value="ENGR. JOSE MARIA S. BATINO" required>
                </div>
            </div>

            <div class="mt-4 text-center">
                <button type="submit" class="btn btn-primary fw-semibold text-white px-5 py-2" style="border-radius: 8px; font-size: 0.95rem;">
                    <i class="fas fa-file-pdf me-2"></i>Generate Recommendation Form
                </button>
            </div>
        </form>

        {{-- Payment actions removed from Evaluator view --}}
    </div>
</div>
@endif

@if($isVerifier)
<div class="ai-card mb-4" style="border-left: 4px solid #1A4A8A; background-color: #f7f9fc;">
    <div class="ai-card-header">
        <i class="bi bi-shield-check fs-5 text-dark"></i>
        <h5 class="fw-bold text-dark mb-0">Verifier Action: Signed Recommendation & Payment Verification</h5>
    </div>
    <div class="x_content p-3 mt-2">
        <p class="text-muted small">This application is awaiting final verification. As a Verifier, you must upload the signed recommendation letter (signed offline by OED/Division Chief) and evaluate the payment requirements uploaded by the applicant.</p>

        <form id="evaluate-payment-form" action="{{ route('admin.hcd.applications.evaluate_payment', $application->id) }}" method="POST" enctype="multipart/form-data">
            @csrf

            <div class="row g-3">
                {{-- Signed recommendation letter upload --}}
                <div class="col-md-6">
                    <div class="p-3 border rounded mb-3 bg-white" style="border-color: #d0ddf7 !important; min-height: 250px;">
                        <h6 class="fw-bold" style="color: #1A3A6A;"><i class="fas fa-file-signature me-1"></i> Signed Recommendation Letter (PDF) <span class="text-danger">*</span></h6>
                        <div class="mt-2">
                            <input type="file" name="signed_recommendation_letter" class="form-control" accept=".pdf" {{ !($application->payment && $application->payment->signed_recommendation_letter) ? 'required' : '' }}>
                            @if($application->payment && $application->payment->signed_recommendation_letter)
                            <div class="mt-3">
                                <div class="text-success fw-semibold small mb-1">
                                    <i class="fas fa-check-circle me-1"></i>Already uploaded
                                </div>
                                <div class="text-muted small mb-2" style="font-size: 0.72rem; word-break: break-all;">
                                    {{ basename($application->payment->signed_recommendation_letter) }}
                                </div>
                                {{-- ?v= busts the browser cache so re-uploading a corrected letter
                                     shows the new PDF instead of the previously viewed one. --}}
                                <a href="{{ route('admin.hcd.payments.view', ['payment' => $application->payment->id, 'fileType' => 'signed_recommendation_letter']) }}?v={{ $application->payment->updated_at?->timestamp ?? time() }}"
                                   data-file-modal
                                   data-file-title="Signed Recommendation Letter"
                                   class="btn btn-outline-success btn-sm fw-semibold px-3">
                                    <i class="fas fa-eye me-1"></i> View Signed Letter
                                </a>
                            </div>
                            @else
                            <div class="mt-2 text-danger small"><i class="fas fa-exclamation-circle"></i> Missing: Please upload the signed recommendation letter to finalize accreditation.</div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Payment Requirements evaluation list --}}
                @php
                $payment = $application->payment;
                $requirements = [
                'proof_of_payment' => 'Proof of Payment',
                ];
                @endphp

                @foreach($requirements as $key => $label)
                @php
                $filePath = $payment ? $payment->$key : null;
                $status = $payment ? $payment->{"{$key}_status"} : 'pending';
                $remarks = $payment ? $payment->{"{$key}_remarks"} : '';
                @endphp
                <div class="col-md-6">
                    <div class="p-3 border rounded bg-white shadow-sm" style="border-color: #dee2e6; min-height: 250px;">
                        <h6 class="fw-bold text-dark mb-2">{{ $label }}</h6>
                        <div class="mt-2 mb-2 text-center" style="min-height: 50px;">
                            @if($filePath && $status !== 'rejected')
                            <a href="{{ route('admin.hcd.payments.view', ['payment' => $payment->id, 'fileType' => $key]) }}" data-file-modal data-file-title="{{ $label }}" class="btn btn-outline-primary btn-xs mt-2 px-3 py-1 fw-semibold">
                                <i class="fas fa-eye me-1"></i> View {{ $label }}
                            </a>
                            <div class="text-muted small mt-2" style="font-size: 0.72rem; word-break: break-all;">
                                {{ basename($filePath) }}
                            </div>
                            @elseif($status === 'rejected')
                            <div class="alert alert-warning mt-3 mb-0 small text-start">
                                <i class="fas fa-exclamation-triangle me-1"></i>
                                <strong>Rejected.</strong> Waiting for applicant to resubmit.
                            </div>
                            <input type="hidden" name="{{ $key }}_status" value="rejected">
                            @else
                            <span class="badge bg-secondary mt-3">Not Uploaded Yet</span>
                            @endif
                        </div>

                        @if($filePath && $status !== 'rejected')
                            <div class="mt-3 pt-3 border-top">
                                <label class="form-label small fw-semibold d-block mb-2">Status</label>
                                <div class="d-flex gap-2">
                                    <input type="radio" class="btn-check" name="{{ $key }}_status" id="{{ $key }}_app" value="approved" {{ $status === 'approved' ? 'checked' : '' }} required autocomplete="off" onclick="document.getElementById('div-rem-{{ $key }}').style.display='none';">
                                    <label class="btn btn-outline-success fw-bold flex-fill py-2" for="{{ $key }}_app">
                                        <i class="bi bi-check-circle-fill me-1"></i> Approve
                                    </label>

                                    <input type="radio" class="btn-check" name="{{ $key }}_status" id="{{ $key }}_rej" value="rejected" {{ $status === 'rejected' ? 'checked' : '' }} required autocomplete="off" onclick="document.getElementById('div-rem-{{ $key }}').style.display='block';">
                                    <label class="btn btn-outline-danger fw-bold flex-fill py-2" for="{{ $key }}_rej">
                                        <i class="bi bi-x-circle-fill me-1"></i> Reject
                                    </label>
                                </div>

                                <div class="mt-2" id="div-rem-{{ $key }}" style="{{ $status === 'rejected' ? '' : 'display:none;' }}">
                                    <label class="form-label small text-muted">Rejection Remarks</label>
                                    <textarea name="{{ $key }}_remarks" class="form-control form-control-sm" rows="2" placeholder="State reason for rejection...">{{ $remarks }}</textarea>
                                </div>
                            </div>
                        @elseif(!$filePath)
                        <input type="hidden" name="{{ $key }}_status" value="pending">
                        @endif
                    </div>
                </div>
                @endforeach
            </div>

            <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top">
                @php
                    $hasSignedLetter = $payment && $payment->signed_recommendation_letter;
                    $hasProofOfPayment = $payment && $payment->proof_of_payment && $payment->proof_of_payment_status !== 'rejected';
                    $hideSubmit = $hasSignedLetter && !$hasProofOfPayment;
                @endphp

                @if(!$hideSubmit)
                <button type="submit" class="btn btn-primary fw-semibold px-4">
                    <span class="btn-text"><i class="fas fa-save me-1"></i> Submit Evaluation</span>
                    <span class="btn-spinner d-none">
                        <span class="spinner-border spinner-border-sm me-2" role="status"></span> Submitting...
                    </span>
                </button>
                @else
                <div class="alert alert-info py-2 px-3 mb-0 small">
                    <i class="fas fa-info-circle me-1"></i> Waiting for the applicant to upload or resubmit Proof of Payment.
                </div>
                @endif
        </form>

        <button type="button" class="btn btn-danger fw-semibold px-4 ms-auto" data-bs-toggle="modal" data-bs-target="#archivePaymentModal">
            <i class="fas fa-archive me-1"></i> Archive Application
        </button>
    </div>
</div>
@endif
@endif

{{-- ══ Certificate Issuance Panel (Step 8) ══ --}}
@if($isAccredited)
    <div class="ai-card mb-4 mt-4" style="border-left: 4px solid #16a34a; background-color: #f0fdf4;">
        <div class="ai-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-file-earmark-check fs-5 text-dark"></i>
                <h5 class="fw-bold text-dark mb-0">Certificate Issuance</h5>
            </div>
            @if($isVerifier && !$application->accreditation->scanned_certificate)
            <button type="button" class="btn btn-sm btn-warning btn-pulse-highlight fw-bold shadow-sm" onclick="window.scrollTo({top: 0, behavior: 'smooth'})">
                <i class="bi bi-arrow-up-circle me-1"></i> Go to View Certificate PDF
            </button>
            @endif
        </div>
        <div class="x_content p-3 mt-2">
            <p class="text-muted small">
                This application has been approved and accredited. 
                @if($isVerifier)
                    As a Verifier, you must upload the scanned certificate to complete Step 8 (Certificate Issuance) and notify the applicant that it is ready for pickup.
                @else
                    The Verifier will upload the scanned certificate to notify the applicant that it is ready for pickup.
                @endif
            </p>

            @if($application->accreditation->scanned_certificate)
                <div class="p-3 border rounded bg-white shadow-sm" style="border-color: #bbf7d0 !important;">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-file-earmark-pdf-fill text-danger fs-4"></i>
                            <div>
                                <div class="fw-bold text-success" style="font-size: 0.95rem;">
                                    <i class="fas fa-check-circle"></i> Scanned Certificate Uploaded
                                </div>
                                <small class="text-muted">
                                    File: {{ basename($application->accreditation->scanned_certificate) }}
                                </small>
                            </div>
                        </div>
                        <div>
                            <a href="{{ route('admin.hcd.accreditations.view_scanned', $application->accreditation->id) }}?v={{ $application->accreditation->updated_at?->timestamp }}" data-file-modal data-file-title="Scanned Accreditation Certificate" class="btn btn-outline-success btn-sm fw-semibold px-3">
                                <i class="fas fa-eye me-1"></i> View Scanned Certificate
                            </a>
                        </div>
                    </div>

                    @if($isVerifier)
                        {{-- Replace: the old file is deleted once the new one is saved; the applicant is not emailed again. --}}
                        <form id="upload-scanned-certificate-form" action="{{ route('admin.hcd.accreditations.upload_scanned', $application->accreditation->id) }}" method="POST" enctype="multipart/form-data" class="mt-3 pt-3 border-top">
                            @csrf
                            <label class="form-label small text-muted mb-1" for="replace-scanned-certificate">
                                Replace file (PDF) — the current file is deleted once the new one is saved
                            </label>
                            <div class="d-flex gap-2 flex-wrap align-items-start">
                                <input type="file" name="scanned_certificate" id="replace-scanned-certificate" class="form-control form-control-sm w-auto flex-grow-1" accept=".pdf" required>
                                <button type="submit" class="btn btn-outline-primary btn-sm fw-semibold px-3 m-0">
                                    <span class="btn-text"><i class="fas fa-sync-alt me-1"></i> Replace</span>
                                    <span class="btn-spinner d-none">
                                        <span class="spinner-border spinner-border-sm me-2" role="status"></span> Replacing...
                                    </span>
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            @else
                @if($isVerifier)
                    <form id="upload-scanned-certificate-form" action="{{ route('admin.hcd.accreditations.upload_scanned', $application->accreditation->id) }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="p-3 border rounded bg-white shadow-sm" style="border-color: #d0ddf7 !important;">
                            <div>
                                <h6 class="fw-bold mb-1" style="color: #1A3A6A; font-size: 0.95rem;">
                                    <i class="fas fa-upload me-1"></i> Upload Scanned Certificate (PDF) <span class="text-danger">*</span>
                                </h6>
                                <p class="text-muted small mb-3">Upload proof that the certificate is ready for pickup (signed & scanned certificate).</p>
                                <input type="file" name="scanned_certificate" class="form-control form-control-sm" style="max-width: 400px;" accept=".pdf" required>
                            </div>
                        </div>
                        <div class="mt-3">
                            <button type="submit" class="btn btn-primary fw-semibold px-4">
                                <span class="btn-text"><i class="fas fa-save me-1"></i> Upload Scanned Certificate</span>
                                <span class="btn-spinner d-none">
                                    <span class="spinner-border spinner-border-sm me-2" role="status"></span> Uploading...
                                </span>
                            </button>
                        </div>
                    </form>
                @else
                    <div class="alert alert-secondary py-2 px-3 border-0 rounded text-center small mb-0">
                        <i class="fas fa-info-circle me-1"></i> Awaiting Scanned Certificate Upload by Verifier.
                    </div>
                @endif
            @endif
        </div>
    </div>
@endif

{{-- ══ Archive Payment Modal ══ --}}
<div class="modal fade" id="archivePaymentModal" tabindex="-1" aria-labelledby="archivePaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:12px; overflow:hidden;">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold" id="archivePaymentModalLabel"><i class="fas fa-exclamation-triangle me-1"></i> Confirm Archive Application</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-start">
                <p>Are you sure you want to archive/reject this application? This action is <strong>permanent</strong> and will notify the applicant that they did not pass the requirements.</p>
                <ul class="mb-0">
                    <li><strong>Tracking Number:</strong> {{ $application->tracking_number }}</li>
                    <li><strong>FATPro Name:</strong>
                        @if($isOrg)
                        {{ $org->name ?? 'N/A' }}
                        @else
                        {{ ($ind->first_name ?? '') . ' ' . ($ind->last_name ?? '') }}
                        @endif
                    </li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <form action="{{ route('admin.hcd.applications.archive_payment', $application->id) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm px-3 fw-bold">Archive Application</button>
                </form>
            </div>
        </div>
    </div>
</div>


{{-- ══ Schedule Interview Modal ══ --}}
<div class="modal fade" id="scheduleInterviewModal" tabindex="-1"
    aria-labelledby="scheduleInterviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius:16px; overflow:hidden; border:none; box-shadow:0 20px 60px rgba(0,0,0,.18);">

            {{-- Modal Header --}}
            <div class="modal-header"
                style="background:linear-gradient(135deg,#1A4A8A,#0D2B55); border:none; padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;
                                display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-calendar-check-fill text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="scheduleInterviewModalLabel">
                            {{ $interview ? 'Update Interview Schedule' : 'Schedule Interview' }}
                        </h5>
                        <small class="text-white-50">{{ $application->tracking_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            {{-- Modal Body --}}
            <div class="modal-body p-4" style="background:#f8fafc;">
                <form id="schedule-interview-form"
                    action="{{ route('admin.hcd.applications.schedule_interview', $application->id) }}"
                    method="POST">
                    @csrf

                    {{-- Notice --}}
                    <div class="mb-3 p-2 d-flex align-items-center gap-2"
                        style="background:#eef5ff;border-radius:8px;border-left:4px solid #1A4A8A;">
                        <i class="bi bi-info-circle-fill text-primary mt-1"></i>
                        <small class="text-muted">
                            An email notification with the interview schedule will be sent to the applicant upon saving.
                        </small>
                    </div>

                    <div class="row g-3">
                        {{-- Date --}}
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="color:#2A3F54;font-size:.85rem;">
                                <i class="bi bi-calendar3 me-1"></i>Interview Date
                            </label>
                            <input type="date" name="interview_date" id="interview-date" class="form-control"
                                value="{{ $interview?->interview_date?->format('Y-m-d') }}"
                                min="{{ now()->format('Y-m-d') }}" required
                                style="border-radius:8px;border-color:#d0d8e8;">
                        </div>

                        {{-- Time --}}
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="color:#2A3F54;font-size:.85rem;">
                                <i class="bi bi-clock me-1"></i>Interview Time
                            </label>
                            <input type="time" name="interview_time" id="interview-time" class="form-control"
                                value="{{ $interview ? \Carbon\Carbon::parse($interview->interview_time)->format('H:i') : '' }}" required
                                style="border-radius:8px;border-color:#d0d8e8;">
                        </div>

                        {{-- Mode --}}
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="color:#2A3F54;font-size:.85rem;">
                                <i class="bi bi-display me-1"></i>Interview Mode
                            </label>
                            <select name="mode" id="interview-mode" class="form-select" required
                                style="border-radius:8px;border-color:#d0d8e8;">
                                <option value="">— Select Mode —</option>
                                <option value="online" {{ ($interview?->mode === 'online') ? 'selected' : '' }}>Online</option>
                                <option value="f2f" {{ ($interview?->mode === 'f2f')    ? 'selected' : '' }}>Face-to-Face (F2F)</option>
                            </select>
                        </div>

                        {{-- Venue --}}
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="color:#2A3F54;font-size:.85rem;" id="interview-venue-label">
                                <i class="bi bi-geo-alt me-1"></i>Venue / Online Link
                                <span class="text-muted fw-normal fst-italic" id="venue-note"></span>
                            </label>
                            <input type="text" name="venue" id="interview-venue" class="form-control"
                                placeholder="Select a mode first"
                                value="{{ $interview?->venue }}"
                                style="border-radius:8px;border-color:#d0d8e8;"
                                {{ $interview ? '' : 'disabled' }} required>
                        </div>

                        {{-- Online Notice --}}
                        <div class="col-12">
                            <div class="form-text mt-2 d-none" id="online-notice" style="font-size:0.75rem; color:#0d4f9e; padding:6px 10px; background:rgba(13,79,158,.08); border-radius:6px; border-left:3px solid #0d4f9e;">
                                <i class="bi bi-info-circle-fill me-1"></i> The meeting link entered above will be included directly in the confirmation email.
                            </div>
                        </div>

                        {{-- Slot Conflict Warning (hidden by default) --}}
                        <div class="col-12">
                            <div id="slot-conflict-warning" class="d-none mt-2 p-2 d-flex align-items-center gap-2"
                                style="background:#fee2e2;border-radius:8px;border-left:4px solid #dc2626;font-size:0.82rem;color:#991b1b;">
                                <i class="bi bi-exclamation-triangle-fill"></i>
                                <span id="slot-conflict-msg">This slot is already taken.</span>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            {{-- Modal Footer --}}
            <div class="modal-footer" style="background:#f8fafc;border-top:1px solid #e4eaf2;padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                    <i class="bi bi-x me-1"></i>Cancel
                </button>
                <button type="submit" form="schedule-interview-form"
                    id="submit-schedule-btn"
                    class="btn btn-primary fw-bold px-5"
                    style="border-radius:8px; background:linear-gradient(135deg,#1A4A8A,#0D2B55); border:none;">
                    <span id="submit-schedule-text">
                        <i class="bi bi-calendar-check me-2"></i>
                        {{ $interview ? 'Update Schedule' : 'Save Schedule' }}
                    </span>
                    <span id="submit-schedule-spinner" class="d-none">
                        <span class="spinner-border spinner-border-sm me-2" role="status"></span> Saving...
                    </span>
                </button>
            </div>

        </div>
    </div>
</div>

{{-- ══ Rejection Confirmation Modal ══ --}}
<div class="modal fade" id="rejectionConfirmModal" tabindex="-1"
    aria-labelledby="rejectionConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content" style="border-radius:16px; overflow:hidden; border:none; box-shadow:0 20px 60px rgba(0,0,0,.2);">

            {{-- Header --}}
            <div class="modal-header border-0 pb-2"
                style="background:linear-gradient(135deg,#c0392b,#922b21); padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;
                                display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-envelope-exclamation-fill text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="rejectionConfirmModalLabel">
                            Send Rejection Email
                        </h5>
                        <small class="text-white-50">{{ $application->tracking_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            {{-- Body --}}
            <div class="modal-body p-4" style="background:#fafafa;">

                {{-- Applicant info --}}
                <div class="d-flex align-items-center gap-3 mb-3 p-3"
                    style="background:#fff;border-radius:10px;border:1px solid #e4eaf2;">
                    <i class="bi bi-person-circle fs-2 text-danger"></i>
                    <div>
                        <div class="fw-bold" style="color:#2A3F54;font-size:.95rem;">
                            {{ $org?->name ?? ($ind?->full_name ?? 'N/A') }}
                        </div>
                        <small class="text-muted">{{ $org?->email ?? $user->email }}</small>
                    </div>
                </div>

                {{-- Warning notice --}}
                <div class="d-flex align-items-start gap-2 mb-3 p-3"
                    style="background:#fff3cd;border-radius:8px;border-left:4px solid #ffc107;">
                    <i class="bi bi-exclamation-triangle-fill text-warning mt-1"></i>
                    <small class="text-dark">
                        An email will be sent to the applicant listing the rejected documents and remarks. The application status will change to <strong>For Update</strong>.
                    </small>
                </div>

                {{-- Rejected documents list (populated by JS) --}}
                <h6 class="fw-bold mb-2" style="color:#922b21; font-size:.85rem; text-transform:uppercase; letter-spacing:.4px;">
                    <i class="bi bi-x-circle-fill me-1"></i>Rejected Documents
                </h6>
                <div id="rejection-doc-list" class="d-flex flex-column gap-2">
                    {{-- JS fills this dynamically --}}
                </div>
            </div>

            {{-- Footer --}}
            <div class="modal-footer border-0 pt-2" style="background:#fafafa; padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                    Go Back
                </button>
                <button type="button" id="btn-confirm-rejection"
                    class="btn btn-danger fw-bold px-5"
                    style="border-radius:8px;">
                    <i class="bi bi-send-fill me-2"></i>Confirm & Send Email
                </button>
            </div>

        </div>
    </div>
</div>

{{-- ══ Instructor Rejection Confirmation Modal ══ --}}
<div class="modal fade" id="instRejectionModal" tabindex="-1" aria-labelledby="instRejectionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content" style="border-radius:16px; overflow:hidden; border:none; box-shadow:0 20px 60px rgba(0,0,0,.2); font-family:'Inter',sans-serif;">
            <div class="modal-header border-0 pb-2" style="background:linear-gradient(135deg,#c0392b,#922b21); padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-envelope-exclamation-fill text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="instRejectionModalLabel">
                            Send Instructor Revision Notice
                        </h5>
                        <small class="text-white-50" id="instRejectionModalSub">Tracking #{{ $application->tracking_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" style="background:#fafafa;">
                <div class="d-flex align-items-center gap-3 mb-3 p-3" style="background:#fff;border-radius:10px;border:1px solid #e4eaf2;">
                    <i class="bi bi-person-badge-fill fs-2 text-danger"></i>
                    <div>
                        <div class="fw-bold" id="instRejectionModalInstName" style="color:#2A3F54;font-size:.95rem;">Instructor Name</div>
                        <small class="text-muted">{{ $org?->email ?? $user->email }}</small>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2 mb-3 p-3" style="background:#fff3cd;border-radius:8px;border-left:4px solid #ffc107;">
                    <i class="bi bi-exclamation-triangle-fill text-warning mt-1"></i>
                    <small class="text-dark">
                        An email notification will be sent to the applicant specifying which instructor credential(s) require revision along with your remarks.
                    </small>
                </div>
            </div>
            <div class="modal-footer border-0" style="background:#fafafa;padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger fw-bold text-white px-4" id="btn-confirm-inst-rejection" style="border-radius:8px;">
                    <i class="bi bi-send me-1"></i> Confirm &amp; Send Rejection Email
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ══ Instructor Approval Finalize Confirmation Modal ══ --}}
<div class="modal fade" id="instApprovalModal" tabindex="-1" aria-labelledby="instApprovalModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content" style="border-radius:16px; overflow:hidden; border:none; box-shadow:0 20px 60px rgba(0,0,0,.2); font-family:'Inter',sans-serif;">
            <div class="modal-header border-0 pb-2" style="background:linear-gradient(135deg,#15803d,#166534); padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-check-circle-fill text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="instApprovalModalLabel">
                            Finalize &amp; Approve Credentials
                        </h5>
                        <small class="text-white-50" id="instApprovalModalSub">Tracking #{{ $application->tracking_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" style="background:#fafafa;">
                <div class="d-flex align-items-center gap-3 mb-3 p-3" style="background:#fff;border-radius:10px;border:1px solid #e4eaf2;">
                    <i class="bi bi-person-badge-fill fs-2 text-success"></i>
                    <div>
                        <div class="fw-bold" id="instApprovalModalInstName" style="color:#2A3F54;font-size:.95rem;">Instructor Name</div>
                        <small class="text-muted">{{ $org?->email ?? $user->email }}</small>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2 mb-3 p-3" style="background:#ecfdf5;border-radius:8px;border-left:4px solid #10b981;">
                    <i class="bi bi-info-circle-fill text-success mt-1"></i>
                    <small class="text-dark">
                        All credentials for this instructor have been accepted. Finalizing will mark this request as <strong>Update Completed</strong> and send an approval notification email to the applicant.
                    </small>
                </div>
            </div>
            <div class="modal-footer border-0" style="background:#fafafa;padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success fw-bold text-white px-4" id="btn-confirm-inst-approval" style="border-radius:8px;">
                    <i class="bi bi-send-check me-1"></i> Confirm &amp; Finalize Approval
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ══ Shared variables for modal applicant details partial ══ --}}
@php
$modalInstructors = $applicationInstructors;
$applicantName = $isOrg ? ($org->name ?? 'N/A') : ($user->name ?? 'N/A');
$applicantEmail = $isOrg ? ($org->email ?? $user->email) : $user->email;
$accTypeName = $application->accreditationType->name ?? '—';
@endphp

{{-- ══ Stop Interview Confirmation Modal ══ --}}
<div class="modal fade" id="stopInterviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.2);">
            <div class="modal-header border-0" style="background:linear-gradient(135deg,#c0392b,#922b21);padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px; display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-stop-circle-fill text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold">Stop Interview</h5>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="mb-0 fw-semibold">Are you sure you want to stop the interview?</p>
                <small class="text-muted">The PCT timer for the interview will be completed, and you will be able to record the evaluation result.</small>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" action="{{ route('admin.hcd.applications.stop_interview', $application->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-danger fw-bold"><i class="bi bi-stop-fill me-1"></i> Confirm Stop</button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- ══ Passed Confirmation Modal ══ --}}
<div class="modal fade" id="passedConfirmModal" tabindex="-1"
    aria-labelledby="passedConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.18);">

            <div class="modal-header border-0"
                style="background:linear-gradient(135deg,#1a7a4a,#145c38);padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;
                                display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-patch-check-fill text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="passedConfirmModalLabel">Confirm: Interview Passed</h5>
                        <small class="text-white-50">{{ $application->tracking_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-4" style="background:#f9fdf9; max-height:65vh; overflow-y:auto;">
                @include('admin.hcd.partials.modal_applicant_details', ['accentColor' => 'text-success'])

                {{-- Action Notice --}}
                <div class="d-flex align-items-start gap-2 p-3"
                    style="background:#d4edda;border-radius:8px;border-left:4px solid #28a745;">
                    <i class="bi bi-check-circle-fill text-success mt-1"></i>
                    <small class="text-dark">
                        The application will be marked as having <strong>Passed the Interview</strong>. The status will be updated to <strong>Awaiting Payment</strong>, allowing the Evaluator to generate the recommendation form and request payment from the applicant.
                    </small>
                </div>
            </div>

            <div class="modal-footer border-0" style="background:#f9fdf9;padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                    Cancel
                </button>
                <form id="confirm-approval-form" method="POST" action="{{ route('admin.hcd.applications.interview_result', $application->id) }}">
                    @csrf
                    <input type="hidden" name="result" value="passed">
                    <button type="submit" class="btn btn-success fw-bold px-5" style="border-radius:8px;">
                        <span class="btn-text"><i class="bi bi-check-circle-fill me-2"></i>Confirm Passed</span>
                        <span class="btn-spinner d-none">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span> Updating...
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- ══ Not Passed Confirmation Modal ══ --}}
<div class="modal fade" id="notPassedConfirmModal" tabindex="-1"
    aria-labelledby="notPassedConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.2);">

            <div class="modal-header border-0"
                style="background:linear-gradient(135deg,#c0392b,#922b21);padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;
                                display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-x-octagon-fill text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="notPassedConfirmModalLabel">Confirm: Application Rejected</h5>
                        <small class="text-white-50">{{ $application->tracking_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-4" style="background:#fafafa; max-height:65vh; overflow-y:auto;">
                @include('admin.hcd.partials.modal_applicant_details', ['accentColor' => 'text-danger'])

                {{-- Warning Notice --}}
                <div class="d-flex align-items-start gap-2 p-3"
                    style="background:#f8d7da;border-radius:8px;border-left:4px solid #dc3545;">
                    <i class="bi bi-exclamation-triangle-fill text-danger mt-1"></i>
                    <small class="text-dark">
                        <strong>Warning — this action is permanent and cannot be undone.</strong><br>
                        The application status will be changed to <strong>Rejected</strong> and it will be moved to the <strong>Archived Applications</strong> directory. The applicant will be notified by email.
                    </small>
                </div>
            </div>

            <div class="modal-footer border-0" style="background:#fafafa;padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                    Cancel
                </button>
                <form id="confirm-reject-form" method="POST" action="{{ route('admin.hcd.applications.interview_result', $application->id) }}">
                    @csrf
                    <input type="hidden" name="result" value="not_passed">
                    <button type="submit" class="btn btn-danger fw-bold px-5" style="border-radius:8px;">
                        <span class="btn-text"><i class="bi bi-archive-fill me-2"></i>Confirm & Archive</span>
                        <span class="btn-spinner d-none">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span> Archiving...
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- ══ Revoke Accreditation Confirmation Modal ══ --}}
@if($isAccredited && $application->accreditation->status === 'active')
<div class="modal fade" id="revokeAccreditationModal" tabindex="-1"
    aria-labelledby="revokeAccreditationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.2);">

            <div class="modal-header border-0"
                style="background:linear-gradient(135deg,#c0392b,#922b21);padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;
                                display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-shield-x text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="revokeAccreditationModalLabel">Revoke Accreditation</h5>
                        <small class="text-white-50">{{ $application->accreditation->accreditation_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-4" style="background:#fafafa;">
                <div class="d-flex align-items-center gap-3 mb-3 p-3"
                    style="background:#fff;border-radius:10px;border:1px solid #e4eaf2;">
                    <i class="bi bi-person-circle fs-2 text-danger"></i>
                    <div>
                        <div class="fw-bold" style="color:#2A3F54;font-size:.95rem;">
                            {{ $org?->name ?? ($ind?->full_name ?? 'N/A') }}
                        </div>
                        <small class="text-muted">{{ $org?->email ?? $user->email }}</small>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2 p-3 mb-1"
                    style="background:#f8d7da;border-radius:8px;border-left:4px solid #dc3545;">
                    <i class="bi bi-exclamation-triangle-fill text-danger mt-1"></i>
                    <small class="text-dark">
                        <strong>Warning — this action will revoke the FATPro's active accreditation.</strong><br>
                        The accreditation status will be changed to <strong>Revoked</strong>. The FATPro will no longer
                        appear in the active directory. This action can only be reversed by issuing a new accreditation.
                    </small>
                </div>
            </div>

            <div class="modal-footer border-0" style="background:#fafafa;padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                    Cancel
                </button>
                <form id="revoke-accreditation-form" method="POST" action="{{ route('admin.hcd.accreditations.revoke', $application->accreditation->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-danger fw-bold px-5" style="border-radius:8px;">
                        <span class="btn-text"><i class="bi bi-shield-x me-2"></i>Confirm Revoke</span>
                        <span class="btn-spinner d-none">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span> Revoking...
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

{{-- ══ Archive Accreditation Confirmation Modal ══ --}}
@if($application->accreditation)
<div class="modal fade" id="archiveAccreditationModal" tabindex="-1"
    aria-labelledby="archiveAccreditationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.2);">

            <div class="modal-header border-0"
                style="background:linear-gradient(135deg,#d97706,#b45309);padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;
                                display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-archive text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="archiveAccreditationModalLabel">Move to Archived List</h5>
                        <small class="text-white-50">{{ $application->accreditation->accreditation_number ?? $application->tracking_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-4" style="background:#fafafa;">
                <div class="d-flex align-items-center gap-3 mb-3 p-3"
                    style="background:#fff;border-radius:10px;border:1px solid #e4eaf2;">
                    <i class="bi bi-person-circle fs-2 text-warning"></i>
                    <div>
                        <div class="fw-bold" style="color:#2A3F54;font-size:.95rem;">
                            {{ $org?->name ?? ($ind?->full_name ?? 'N/A') }}
                        </div>
                        <small class="text-muted">{{ $org?->email ?? $user->email }}</small>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2 p-3 mb-1"
                    style="background:#fffbe6;border-radius:8px;border-left:4px solid #f59e0b;">
                    <i class="bi bi-exclamation-triangle-fill text-warning mt-1"></i>
                    <small class="text-dark">
                        <strong>Are you sure you want to move this FATPro accreditation to the Archived list?</strong><br>
                        This will update the accreditation status to <strong>Archived</strong>. The application record will remain marked as <strong>Approved</strong> (passed evaluation).
                    </small>
                </div>
            </div>

            <div class="modal-footer border-0" style="background:#fafafa;padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                    Cancel
                </button>
                <form id="archive-accreditation-form" method="POST" action="{{ route('admin.hcd.accreditations.archive', $application->accreditation->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-warning fw-bold text-dark px-5" style="border-radius:8px;">
                        <span class="btn-text"><i class="bi bi-archive me-2"></i>Confirm Archive</span>
                        <span class="btn-spinner d-none">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span> Archiving...
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

{{-- ══ Unarchive Accreditation Confirmation Modal ══ --}}
@if($application->accreditation)
<div class="modal fade" id="unarchiveAccreditationModal" tabindex="-1"
    aria-labelledby="unarchiveAccreditationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.2);">

            <div class="modal-header border-0"
                style="background:linear-gradient(135deg,#059669,#047857);padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;
                                display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-arrow-counterclockwise text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="unarchiveAccreditationModalLabel">Unarchive Accreditation</h5>
                        <small class="text-white-50">{{ $application->accreditation->accreditation_number ?? $application->tracking_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-4" style="background:#fafafa;">
                <div class="d-flex align-items-center gap-3 mb-3 p-3"
                    style="background:#fff;border-radius:10px;border:1px solid #e4eaf2;">
                    <i class="bi bi-person-circle fs-2 text-success"></i>
                    <div>
                        <div class="fw-bold" style="color:#2A3F54;font-size:.95rem;">
                            {{ $org?->name ?? ($ind?->full_name ?? 'N/A') }}
                        </div>
                        <small class="text-muted">{{ $org?->email ?? $user->email }}</small>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2 p-3 mb-1"
                    style="background:#ecfdf5;border-radius:8px;border-left:4px solid #10b981;">
                    <i class="bi bi-info-circle-fill text-success mt-1"></i>
                    <small class="text-dark">
                        <strong>Are you sure you want to unarchive this FATPro accreditation?</strong><br>
                        This will restore the accreditation status to <strong>Active</strong> (or <strong>Expired</strong> if past validity date) and return it to the active directory.
                    </small>
                </div>
            </div>

            <div class="modal-footer border-0" style="background:#fafafa;padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                    Cancel
                </button>
                <form id="unarchive-accreditation-form" method="POST" action="{{ route('admin.hcd.accreditations.unarchive', $application->accreditation->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-success fw-bold text-white px-5" style="border-radius:8px;">
                        <span class="btn-text"><i class="bi bi-arrow-counterclockwise me-2"></i>Confirm Unarchive</span>
                        <span class="btn-spinner d-none">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span> Unarchiving...
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

{{-- ══ Unarchive Application Confirmation Modal ══ --}}
@if($application)
<div class="modal fade" id="unarchiveApplicationModal" tabindex="-1"
    aria-labelledby="unarchiveApplicationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.2);">

            <div class="modal-header border-0"
                style="background:linear-gradient(135deg,#059669,#047857);padding:22px 28px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:44px;height:44px;background:rgba(255,255,255,.18);border-radius:10px;
                                display:flex;align-items:center;justify-content:center;">
                        <i class="bi bi-arrow-counterclockwise text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title text-white mb-0 fw-bold" id="unarchiveApplicationModalLabel">Unarchive Application</h5>
                        <small class="text-white-50">{{ $application->tracking_number }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-4" style="background:#fafafa;">
                <div class="d-flex align-items-center gap-3 mb-3 p-3"
                    style="background:#fff;border-radius:10px;border:1px solid #e4eaf2;">
                    <i class="bi bi-person-circle fs-2 text-success"></i>
                    <div>
                        <div class="fw-bold" style="color:#2A3F54;font-size:.95rem;">
                            {{ $org?->name ?? ($ind?->full_name ?? 'N/A') }}
                        </div>
                        <small class="text-muted">{{ $org?->email ?? $user->email }}</small>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-2 p-3 mb-1"
                    style="background:#ecfdf5;border-radius:8px;border-left:4px solid #10b981;">
                    <i class="bi bi-info-circle-fill text-success mt-1"></i>
                    <small class="text-dark">
                        <strong>Are you sure you want to unarchive this application?</strong><br>
                        This will restore the application to its previous processing status before it was archived.
                    </small>
                </div>
            </div>

            <div class="modal-footer border-0" style="background:#fafafa;padding:16px 28px;">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                    Cancel
                </button>
                <form id="unarchive-application-form" method="POST" action="{{ route('admin.hcd.applications.unarchive', $application->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-success fw-bold text-white px-5" style="border-radius:8px;">
                        <span class="btn-text"><i class="bi bi-arrow-counterclockwise me-2"></i>Confirm Unarchive</span>
                        <span class="btn-spinner d-none">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span> Unarchiving...
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

{{-- ══ Request Update Modals (outside main form to avoid nesting issues) ══ --}}
@if($applicationInstructors)
@foreach($applicationInstructors as $instructor)
@if($isAccredited && in_array($instructor->update_request_status, ['none', 'completed']))
<div class="modal fade" id="reqModal-inst-{{ $instructor->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="{{ route('admin.hcd.instructors.request_update', $instructor->id) }}" method="POST" class="modal-content text-start" style="border-radius:12px;overflow:hidden;font-family:'Inter',sans-serif;">
            @csrf
            <div class="modal-header py-2 px-3" style="background:linear-gradient(135deg,#0b3d91,#091e3e);border:none;">
                <div>
                    <h6 class="modal-title text-white mb-0 fw-bold" style="font-size:.88rem;">Request Update</h6>
                    <small class="text-white-50" style="font-size:.75rem;">{{ $instructor->first_name }} {{ $instructor->last_name }}</small>
                </div>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3" style="background:#f8fafc;">
                <label class="form-label fw-semibold mb-2" style="font-size:.82rem;color:#2A3F54;">
                    Select Documents &amp; Provide Reason Per Item <span class="text-danger">*</span>
                </label>
                <div class="px-2 py-2" style="background:#fff;border:1px solid #d0d8e8;border-radius:6px;">

                    {{-- Service Agreement --}}
                    <div class="mb-3 border-bottom pb-3">
                        <div class="form-check mb-1">
                            <input class="form-check-input req-chk" type="checkbox"
                                name="fields[service_agreement][requested]" value="1"
                                id="chk-sa-{{ $instructor->id }}"
                                data-target="reason-sa-{{ $instructor->id }}">
                            <label class="form-check-label fw-semibold" for="chk-sa-{{ $instructor->id }}" style="font-size:.85rem;">Service Agreement</label>
                        </div>
                        <div id="reason-sa-{{ $instructor->id }}" class="req-reason-box ps-4" style="display:none;">
                            <input type="text" name="fields[service_agreement][reason]"
                                class="form-control form-control-sm mt-1"
                                placeholder="Reason for this document..."
                                style="font-size:.8rem;border-radius:5px;">
                        </div>
                    </div>

                    {{-- Credentials --}}
                    @foreach($instructor->credentials as $cred)
                    <div class="{{ $loop->last ? '' : 'mb-3 border-bottom pb-3' }}">
                        <div class="form-check mb-1">
                            <input class="form-check-input req-chk" type="checkbox"
                                name="fields[{{ $cred->type }}][requested]" value="1"
                                id="chk-{{ $instructor->id }}-{{ $cred->type }}"
                                data-target="reason-{{ $instructor->id }}-{{ $cred->type }}">
                            <label class="form-check-label fw-semibold" for="chk-{{ $instructor->id }}-{{ $cred->type }}" style="font-size:.85rem;">
                                @if($cred->type === 'EMS') TESDA EMS NC II/III
                                @elseif($cred->type === 'TM1') TESDA TM1
                                @elseif($cred->type === 'NTTC') TESDA NTTC
                                @else {{ $cred->type }}
                                @endif
                            </label>
                        </div>
                        <div id="reason-{{ $instructor->id }}-{{ $cred->type }}" class="req-reason-box ps-4" style="display:none;">
                            <input type="text" name="fields[{{ $cred->type }}][reason]"
                                class="form-control form-control-sm mt-1"
                                placeholder="Reason for this document..."
                                style="font-size:.8rem;border-radius:5px;">
                        </div>
                    </div>
                    @endforeach

                </div>
            </div>
            <div class="modal-footer py-2 px-3" style="background:#f8fafc;border-top:1px solid #e4eaf2;">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-bold" style="background-color:#0b3d91; border-color:#0b3d91;"><i class="bi bi-send me-1"></i>Send Request</button>
            </div>
        </form>
    </div>
</div>
@endif
@endforeach
@endif

{{-- ── Certificate Executive Director Name Modal ── --}}
<div class="modal fade" id="certDirectorModal" tabindex="-1" aria-labelledby="certDirectorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content" style="border-radius:14px;overflow:hidden;border:0;box-shadow:0 8px 30px rgba(0,0,0,.15);">
            <div class="modal-header py-3 px-4" style="background:linear-gradient(135deg,#15803d,#166534);border:0;">
                <h6 class="modal-title text-white fw-bold mb-0" id="certDirectorModalLabel">
                    <i class="bi bi-file-earmark-pdf me-2"></i>Generate Certificate
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 py-4">
                <small class="text-muted d-block mb-2" style="font-size:.75rem;">Name of signatory on the certificate.</small>
                <input type="text" class="form-control" id="cert-director-name"
                       value="JOSE MARIA S. BATINO"
                       placeholder="Enter Executive Director name"
                       style="border-radius:8px;font-size:.9rem;border:1px solid #ccc;">
                <div class="invalid-feedback">Please enter the Executive Director name.</div>
                <label for="cert-director-name" class="form-label fw-semibold mt-2 mb-0 d-block text-center" style="font-size:.85rem;color:#333;">
                    Executive Director Name
                </label>

                {{-- The back page's two signatories: typed here, or left blank to write by hand --}}
                <small class="text-muted d-block mt-4 mb-2">Signatories of the certification on the back. Leave blank to write the name by hand.</small>
                <input type="text" class="form-control" id="cert-hcd-supervisor" placeholder="Enter name" autocomplete="off">
                <label for="cert-hcd-supervisor" class="form-label fw-semibold mt-2 mb-0 d-block text-center small">Supervising Occupational Health Officer</label>
                <input type="text" class="form-control mt-3" id="cert-hcd-chief" placeholder="Enter name" autocomplete="off">
                <label for="cert-hcd-chief" class="form-label fw-semibold mt-2 mb-0 d-block text-center small">Chief, Health Control Division</label>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-0 d-flex flex-column gap-2">
                <button type="button" class="btn btn-success w-100 fw-semibold" id="cert-generate-btn" style="border-radius:8px;background:#15803d;border-color:#166534;" onclick="generateCert()">
                    <i class="bi bi-file-earmark-arrow-down me-1"></i> Generate PDF
                </button>
                <button type="button" class="btn btn-light w-100" data-bs-dismiss="modal" style="border-radius:8px;">Cancel</button>
            </div>
        </div>
    </div>
</div>


@endsection

@push('scripts')
<script>
    window.ARMS = window.ARMS || {};
    window.ARMS.csrfToken = '{{ csrf_token() }}';
    window.ARMS.isScheduled = {{ $isScheduled ? 'true' : 'false' }};
    window.ARMS.skipsInterview = {{ $skipsInterview ? 'true' : 'false' }};
    window.ARMS.hasInterviewRecord = {{ $interview ? 'true' : 'false' }};
    window.ARMS.allApproved = {{ $allApproved ? 'true' : 'false' }};
    window.ARMS.isApproved = {{ $isApproved ? 'true' : 'false' }};
    window.ARMS.isAccredited = {{ $isAccredited ? 'true' : 'false' }};
    window.ARMS.hasPendingUpdate = {{ $hasPendingUpdate ? 'true' : 'false' }};
    window.ARMS.canUpdateSchedule = {{ (!$interview || ($activeStep === 5 && $pctStatus === 'paused')) ? 'true' : 'false' }};
    window.ARMS.checkSlotUrl = '{{ route("admin.hcd.interviews.check_slot") }}';
    window.ARMS.evaluateItemUrl = '{{ route("admin.hcd.applications.evaluate_item", $application->id) }}';
    window.ARMS.applicationStatus = '{{ $currentStatus }}';
    window.ARMS.applicationId = {{ $application->id }};
    window.ARMS.serverTime = {{ now()->timestamp * 1000 }};
    window.ARMS.activeStep = {{ $activeStep }};
    window.ARMS.pctStatus = '{{ $pctStatus }}';
    window.ARMS.interviewTimestampMs = {{ $interview ? \Carbon\Carbon::parse($interview->interview_date->format('Y-m-d') . ' ' . $interview->interview_time, 'Asia/Manila')->timestamp * 1000 : 'null' }};
    window.ARMS.interviewMode = '{{ $interview?->mode ?? "" }}';
    window.ARMS.interviewVenue = {!! json_encode($interview?->venue ?? '') !!};
    @if($pctSummary['has_entries'])
    window.ARMS.holidays = {!! json_encode(\App\Services\PctService::getHolidays(now()->year - 1, now()->year + 1)) !!};
    @endif
</script>
{{-- DataTables Core & Export Extensions --}}
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
<script src="{{ \App\Support\AssetVersion::url('js/table-component.js') }}"></script>
<script>
    $(document).on('shown.bs.collapse', '.collapse', function() {
        if (typeof $.fn.dataTable !== 'undefined') {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }
    });
</script>
<script src="{{ asset('js/evaluation.js') }}?v={{ filemtime(public_path('js/evaluation.js')) }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        setTimeout(function () {
            document.querySelectorAll('.auto-dismiss-5s').forEach(function (el) {
                el.style.opacity = '0';
                setTimeout(function () {
                    el.style.display = 'none';
                }, 600);
            });
        }, 5000);
    });
</script>
@endpush