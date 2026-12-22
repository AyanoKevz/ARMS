@extends('layouts.landing')

@section('title', 'Track Application | ARMS')

@section('content')
<section class="section-py bg-light" style="min-height: 70vh; padding-top: 120px;">
    <div class="container pb-5 mb-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">

                {{-- Status Messages --}}
                @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                @endif
                @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                @endif
                @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                @endif

                {{-- Track Search Box --}}
                <div class="card shadow-sm border-0 mt-5 mb-4">
                    <div class="card-body p-5 text-center">
                        <i class="bi bi-search" style="font-size: 3rem; color: #f5b041;"></i>
                        <h2 class="mt-3 mb-4">Track Your Application</h2>
                        <p class="text-muted mb-4">Enter your application tracking number below to check the current status of your accreditation.</p>

                        <form id="trackSearchForm" action="{{ route('track') }}" method="GET" novalidate>
                            <div class="input-group input-group-lg mb-3">
                                <span class="input-group-text bg-white"><i class="bi bi-hash fw-bold" style="color: #0b3d91;"></i></span>
                                <input type="text" class="form-control" name="tracking_number" placeholder="Enter Tracking Number (e.g. ARMS2026-AA0123)" value="{{ request('tracking_number') }}" required>
                                <button class="btn btn-primary px-4 fw-semibold" type="submit" id="trackSearchBtn" style="background-color: #0b3d91; border-color: #0b3d91;">
                                    <span id="trackSearchText">Track Status</span>
                                    <span id="trackSearchSpinner" class="d-none">
                                        <span class="spinner-border spinner-border-sm me-1" role="status"></span> Loading...
                                    </span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Track Results --}}
                @if(request()->has('tracking_number'))
                @if($application)
                @php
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
                @endphp
                <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; overflow: hidden;">
                    <div class="card-header bg-white border-bottom-0 pt-4 pb-0 px-4">
                        <h4 class="mb-0" style="color: #0b3d91; font-weight: 700;">Application Details</h4>
                    </div>
                    <div class="card-body p-4">
                        <div class="row mb-4">
                            <div class="col-md-6 mb-3 mb-md-0">
                                <p class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.8rem; letter-spacing: 0.5px;">Tracking Number</p>
                                <p class="h5 text-dark fw-bold">{{ $application->tracking_number }}</p>
                            </div>
                            <div class="col-md-6 text-md-end">
                                <p class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.8rem; letter-spacing: 0.5px;">Current Status</p>
                                @php
                                    $displayStatus = $application->latestStatus?->status?->name ?? 'Submitted';
                                    if ($displayStatus === 'Scheduled for Interview' && !$application->interview) {
                                        $displayStatus = 'Pending for Interview';
                                    }
                                @endphp
                                <span class="badge rounded-pill bg-info text-dark px-3 py-2 fs-6" style="background-color: #e0f2fe !important; color: #0369a1 !important;">
                                    {{ $displayStatus }}
                                </span>
                            </div>
                        </div>

                        {{-- ── Re-upload deadline / archived (Practitioner / Consultant) ── --}}
                        @if(\App\Support\AdminAccess::isAccreditationDivisionType($application->accreditation_type_id))
                            @include('landing.partials.division_notice', ['application' => $application])
                        @endif

                        @include('landing.partials.payment_stage', ['application' => $application])

                        {{-- ── Choose an interview slot (Practitioner / Consultant) ── --}}
                        @if(\App\Support\AdminAccess::isAccreditationDivisionType($application->accreditation_type_id)
                            && $application->latestStatus?->status?->name === 'Scheduled for Interview'
                            && ! $application->interview)
                            @include('landing.partials.interview_slot_picker', ['application' => $application, 'slotsByDate' => $interviewSlots ?? collect()])
                        @endif

                        @include('landing.partials.interview_banner', ['application' => $application])

                        @php
                        $isForUpdate = optional($application->latestStatus?->status)->name === 'For Update';

                        // Pre-compute rejected items for resubmission form
                        $rejectedDocs = $application->documents->filter(
                            fn($d) => in_array($d->status, ['rejected','returned'])
                        );
                        $rejectedInstructors = $application->user ? $application->user->instructors->filter(fn($i) => in_array($i->status, ['rejected','returned'])) : collect();
                        $rejectedCredentials = collect();
                        if ($application->user) {
                            foreach ($application->user->instructors as $inst) {
                                foreach ($inst->credentials as $cred) {
                                    if (in_array($cred->status, ['rejected','returned'])) {
                                        $rejectedCredentials->push($cred);
                                    }
                                }
                            }
                        }
                        // The CV carries its own status, separate from the service agreement.
                        $rejectedCvs = $application->user
                            ? $application->user->instructors->filter(fn($i) => $i->cv_path && in_array($i->cv_status, ['rejected','returned']))
                            : collect();
                        $totalRejected = $rejectedDocs->count() + $rejectedInstructors->count() + $rejectedCredentials->count() + $rejectedCvs->count();
                        @endphp

                        {{-- ── Batch Resubmission Form (shown only when there are rejected file docs) ── --}}
                        @if($totalRejected > 0 && optional($application->latestStatus->status)->name === 'For Update')
                        @if($application->application_type === 'new')
                        <div class="mt-2 mb-4 p-4 border rounded-3" style="background:#fff8f8; border-color:#f5c6cb !important;">
                            <h6 class="fw-bold mb-3" style="color:#842029;">
                                <i class="bi bi-arrow-repeat me-2"></i>Resubmit Rejected Documents
                            </h6>

                            <form action="{{ route('track.resubmit.all') }}" method="POST" enctype="multipart/form-data" id="batch-resubmit-form">
                                @csrf
                                <input type="hidden" name="tracking_number" value="{{ $application->tracking_number }}">

                                <div class="d-flex flex-column gap-4">
                                    {{-- FATPro Documents Section --}}
                                    @if($rejectedDocs->count() > 0)
                                    @php
                                    $groupedRejected = $rejectedDocs
                                        ->sortBy(function ($doc) {
                                            $typeId = $doc->documentField?->documentType?->id ?? 999999;
                                            $fieldId = $doc->documentField?->id ?? 999999;
                                            return sprintf('%08d-%08d', $typeId, $fieldId);
                                        })
                                        ->groupBy(fn($doc) => optional($doc->documentField?->documentType)->id);
                                    $resubmitCounter = 1;
                                    @endphp
                                    <div>
                                        <div class="mb-2 fw-bold text-muted small text-uppercase" style="letter-spacing: 0.5px;">
                                            <i class="bi bi-file-earmark-text me-1"></i> {{ $application->isConsultant() ? 'Consultant Documents' : ($application->isPractitioner() ? 'Practitioner Documents' : 'FATPro Documents') }}
                                        </div>
                                        <div class="d-flex flex-column gap-4">
                                            @foreach($groupedRejected as $typeId => $docs)
                                            @php
                                            $sectionName = optional($docs->first()?->documentField?->documentType)->name ?? 'General Requirements';
                                            @endphp
                                            <div class="border rounded-3 p-3" style="background:#fcfcfc;">
                                                <h6 class="fw-bold mb-3" style="color:#0b3d91;">
                                                    <i class="bi bi-folder2-open me-2"></i>{{ $resubmitCounter }}. {{ $sectionName }}
                                                </h6>
                                                <div class="d-flex flex-column gap-3">
                                                    @foreach($docs as $rdoc)
                                                    @if($pracValues && \App\Services\PractitionerApplicationService::isApplicationFormCode($rdoc->documentField?->code))
                                                    {{-- The practitioner's application form is corrected here, not re-uploaded. --}}
                                                    @include('landing.partials.practitioner.correction', ['document' => $rdoc])
                                                    @continue
                                                    @endif
                                                    <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center gap-3 p-3 bg-white rounded-2 border shadow-sm">
                                                        <div class="flex-grow-1">
                                                            <div class="fw-semibold" style="font-size:.9rem; color:#1a2e5a;">
                                                                @if($rdoc->documentField?->input_type === 'file')
                                                                <i class="bi bi-file-earmark-pdf text-danger me-1"></i>
                                                                @else
                                                                <i class="bi bi-input-cursor-text text-danger me-1"></i>
                                                                @endif
                                                                {{ $rdoc->documentField?->name ?? 'Document' }}
                                                            </div>
                                                            @if($rdoc->remarks)
                                                            <div class="text-muted small mt-1">
                                                                <i class="bi bi-chat-left-text me-1"></i>{{ $rdoc->remarks }}
                                                            </div>
                                                            @endif
                                                        </div>
                                                        <div style="min-width:260px;">
                                                            @if($rdoc->documentField?->input_type === 'file')
                                                            <label class="form-label small fw-semibold mb-1" style="color:#842029;">
                                                                Upload Replacement (PDF) <span class="text-danger">*</span>
                                                            </label>
                                                            <div class="file-upload-wrapper mt-1">
                                                                <input type="file" name="files[{{ $rdoc->id }}]" id="doc_{{ $rdoc->id }}" class="real-file-input batch-file-input visually-hidden" accept=".pdf" required>
                                                                <div class="d-flex align-items-center gap-2">
                                                                    <label for="doc_{{ $rdoc->id }}" class="btn btn-outline-danger btn-sm mb-0 px-3 fw-semibold custom-file-btn" style="border-color:#842029; color:#842029;">
                                                                        <i class="bi bi-cloud-upload me-1"></i> Choose File
                                                                    </label>
                                                                    <span class="file-name-text text-muted text-truncate" style="font-size: .8rem; max-width: 200px;">No file chosen</span>
                                                                </div>
                                                                <div class="invalid-feedback file-invalid-feedback" style="font-size: 0.8rem; margin-top: 4px;">Please select a valid PDF file.</div>
                                                            </div>
                                                            <div class="text-muted" style="font-size:.72rem; margin-top:6px;">Max 15MB · PDF only</div>
                                                            @else
                                                            <label class="form-label small fw-semibold mb-1" style="color:#842029;">
                                                                Update Value <span class="text-danger">*</span>
                                                            </label>
                                                            @php $rdocOptions = $rdoc->documentField->selectOptions(); @endphp
                                                            @if($rdocOptions)
                                                            {{-- Fixed choices (e.g. registering authority): match the new-application
                                                                 form and let the applicant pick rather than retype. --}}
                                                            <select name="values[{{ $rdoc->id }}]"
                                                                id="doc_{{ $rdoc->id }}"
                                                                class="form-select form-select-sm"
                                                                required>
                                                                <option value="" @if(!$rdoc->userDocument?->value) selected @endif disabled>Select an option</option>
                                                                @foreach($rdocOptions as $optValue => $optLabel)
                                                                <option value="{{ $optValue }}" @selected($rdoc->userDocument?->value === $optValue)>{{ $optLabel }}</option>
                                                                @endforeach
                                                            </select>
                                                            @if($rdoc->documentField?->code === 'LEGAL_02_TYPE')
                                                            {{-- SEC-only: Articles of Incorporation. The applicant may be switching away from
                                                                 DTI/CDA, in which case this document was never uploaded and no rejected row
                                                                 exists for it — so the field is rendered here rather than in the loop above. --}}
                                                            @php
                                                                $legal03Existing = $application->documents->first(fn($d) => $d->documentField?->code === 'LEGAL_03' && $d->userDocument?->file_path);
                                                                $legal03NeededNow = ($rdoc->userDocument?->value === 'SEC');
                                                            @endphp
                                                            <div class="mt-3 pt-3 border-top" id="resubmitLegal03Container" @unless($legal03NeededNow) hidden @endunless>
                                                                <label class="form-label small fw-semibold mb-1" style="color:#842029;">
                                                                    Articles of Incorporation (PDF) @unless($legal03Existing)<span class="text-danger">*</span>@endunless
                                                                </label>
                                                                <div class="text-muted mb-2" style="font-size:.75rem;">
                                                                    Articles of Incorporation with By-Laws — required when registered with the SEC.
                                                                </div>
                                                                @if($legal03Existing)
                                                                <div class="text-success small mb-2" style="font-size:.75rem;">
                                                                    <i class="bi bi-check-circle-fill me-1"></i>Already on file. Upload only if you need to replace it.
                                                                </div>
                                                                @endif
                                                                <div class="file-upload-wrapper mt-1">
                                                                    <input type="file" name="legal03_file" id="resubmit_doc_LEGAL_03" class="real-file-input batch-file-input visually-hidden" accept=".pdf" @unless($legal03Existing) data-legal03-required="1" @endunless>
                                                                    <div class="d-flex align-items-center gap-2">
                                                                        <label for="resubmit_doc_LEGAL_03" class="btn btn-outline-danger btn-sm mb-0 px-3 fw-semibold custom-file-btn" style="border-color:#842029; color:#842029;">
                                                                            <i class="bi bi-cloud-upload me-1"></i> Choose File
                                                                        </label>
                                                                        <span class="file-name-text text-muted text-truncate" style="font-size: .8rem; max-width: 200px;">No file chosen</span>
                                                                    </div>
                                                                    <div class="invalid-feedback file-invalid-feedback" style="font-size: 0.8rem; margin-top: 4px;">Please select a valid PDF file.</div>
                                                                </div>
                                                                <div class="text-muted" style="font-size:.72rem; margin-top:6px;">Max 15MB · PDF only</div>
                                                            </div>
                                                            @endif
                                                            @else
                                                            <input type="{{ $rdoc->documentField->input_type === 'date' ? 'date' : 'text' }}"
                                                                name="values[{{ $rdoc->id }}]"
                                                                id="doc_{{ $rdoc->id }}"
                                                                class="form-control form-control-sm"
                                                                value="{{ $rdoc->userDocument?->value }}"
                                                                required>
                                                            @endif
                                                            @endif
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                            @php $resubmitCounter++; @endphp
                                            @endforeach
                                        </div>
                                    </div>
                                    @endif

                                    {{-- Instructor Credentials Section --}}
                                    @if($rejectedInstructors->count() > 0 || $rejectedCredentials->count() > 0 || $rejectedCvs->count() > 0)
                                    <div>
                                        <div class="mb-2 fw-bold text-muted small text-uppercase" style="letter-spacing: 0.5px;">
                                            <i class="bi bi-person-badge me-1"></i> Instructor Credentials
                                        </div>
                                        <div class="d-flex flex-column gap-3">
                                            {{-- Instructor Service Agreements --}}
                                            @foreach($rejectedInstructors as $rInst)
                                            <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center gap-3 p-3 bg-white rounded-2 border shadow-sm">
                                                <div class="flex-grow-1">
                                                    <div class="fw-semibold" style="font-size:.9rem; color:#1a2e5a;">
                                                        <i class="bi bi-file-earmark-pdf text-danger me-1"></i>
                                                        Service Agreement - {{ $rInst->first_name }} {{ $rInst->last_name }}
                                                    </div>
                                                    @if($rInst->remarks)
                                                    <div class="text-muted small mt-1">
                                                        <i class="bi bi-chat-left-text me-1"></i>{{ $rInst->remarks }}
                                                    </div>
                                                    @endif
                                                </div>
                                                <div style="min-width:260px;">
                                                    <label class="form-label small fw-semibold mb-1" style="color:#842029;">
                                                        Upload Replacement (PDF) <span class="text-danger">*</span>
                                                    </label>
                                                    <div class="file-upload-wrapper mt-1">
                                                        <input type="file" name="instructor_files[{{ $rInst->id }}]" id="inst_{{ $rInst->id }}" class="real-file-input batch-file-input visually-hidden" accept=".pdf" required>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <label for="inst_{{ $rInst->id }}" class="btn btn-outline-danger btn-sm mb-0 px-3 fw-semibold custom-file-btn" style="border-color:#842029; color:#842029;">
                                                                <i class="bi bi-cloud-upload me-1"></i> Choose File
                                                            </label>
                                                            <span class="file-name-text text-muted text-truncate" style="font-size: .8rem; max-width: 200px;">No file chosen</span>
                                                        </div>
                                                        <div class="invalid-feedback file-invalid-feedback" style="font-size: 0.8rem; margin-top: 4px;">Please select a valid PDF file.</div>
                                                    </div>
                                                    <div class="text-muted" style="font-size:.72rem; margin-top:6px;">Max 15MB · PDF only</div>
                                                </div>
                                            </div>
                                            @endforeach

                                            {{-- Instructor CVs --}}
                                            @foreach($rejectedCvs as $rCv)
                                            <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center gap-3 p-3 bg-white rounded-2 border shadow-sm">
                                                <div class="flex-grow-1">
                                                    <div class="fw-semibold" style="font-size:.9rem; color:#1a2e5a;">
                                                        <i class="bi bi-file-earmark-person text-danger me-1"></i>
                                                        CV / Resume - {{ $rCv->first_name }} {{ $rCv->last_name }}
                                                    </div>
                                                    @if($rCv->cv_remarks)
                                                    <div class="text-muted small mt-1">
                                                        <i class="bi bi-chat-left-text me-1"></i>{{ $rCv->cv_remarks }}
                                                    </div>
                                                    @endif
                                                </div>
                                                <div style="min-width:260px;">
                                                    <label class="form-label small fw-semibold mb-1" style="color:#842029;">
                                                        Upload Replacement (PDF) <span class="text-danger">*</span>
                                                    </label>
                                                    <div class="file-upload-wrapper mt-1">
                                                        <input type="file" name="cv_files[{{ $rCv->id }}]" id="cv_{{ $rCv->id }}" class="real-file-input batch-file-input visually-hidden" accept=".pdf" required>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <label for="cv_{{ $rCv->id }}" class="btn btn-outline-danger btn-sm mb-0 px-3 fw-semibold custom-file-btn" style="border-color:#842029; color:#842029;">
                                                                <i class="bi bi-cloud-upload me-1"></i> Choose File
                                                            </label>
                                                            <span class="file-name-text text-muted text-truncate" style="font-size: .8rem; max-width: 200px;">No file chosen</span>
                                                        </div>
                                                        <div class="invalid-feedback file-invalid-feedback" style="font-size: 0.8rem; margin-top: 4px;">Please select a valid PDF file.</div>
                                                    </div>
                                                    <div class="text-muted" style="font-size:.72rem; margin-top:6px;">Max 15MB · PDF only</div>
                                                </div>
                                            </div>
                                            @endforeach

                                            {{-- Instructor Credentials --}}
                                            @foreach($rejectedCredentials as $rCred)
                                            <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center gap-3 p-3 bg-white rounded-2 border shadow-sm">
                                                <div class="flex-grow-1">
                                                    <div class="fw-semibold" style="font-size:.9rem; color:#1a2e5a;">
                                                        <i class="bi bi-file-earmark-pdf text-danger me-1"></i>
                                                        {{ $rCred->type }} Credential - {{ $rCred->instructor->first_name }} {{ $rCred->instructor->last_name }}
                                                    </div>
                                                    @if($rCred->remarks)
                                                    <div class="text-muted small mt-1">
                                                        <i class="bi bi-chat-left-text me-1"></i>{{ $rCred->remarks }}
                                                    </div>
                                                    @endif
                                                </div>
                                                <div style="min-width:260px;">
                                                    <label class="form-label small fw-semibold mb-1" style="color:#842029;">
                                                        Upload Replacement (PDF) <span class="text-danger">*</span>
                                                    </label>
                                                    <div class="file-upload-wrapper mt-1">
                                                        <input type="file" name="credential_files[{{ $rCred->id }}]" id="cred_{{ $rCred->id }}" class="real-file-input batch-file-input visually-hidden" accept=".pdf" required>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <label for="cred_{{ $rCred->id }}" class="btn btn-outline-danger btn-sm mb-0 px-3 fw-semibold custom-file-btn" style="border-color:#842029; color:#842029;">
                                                                <i class="bi bi-cloud-upload me-1"></i> Choose File
                                                            </label>
                                                            <span class="file-name-text text-muted text-truncate" style="font-size: .8rem; max-width: 200px;">No file chosen</span>
                                                        </div>
                                                        <div class="invalid-feedback file-invalid-feedback" style="font-size: 0.8rem; margin-top: 4px;">Please select a valid PDF file.</div>
                                                    </div>
                                                    <div class="text-muted" style="font-size:.72rem; margin-top:6px;">Max 15MB · PDF only</div>
                                                </div>
                                            </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    @endif
                                </div>

                                <div class="mt-4 text-end">
                                    <button type="submit" class="btn btn-danger fw-bold px-5" id="btn-resubmit-all">
                                        <i class="bi bi-send-fill me-2"></i>
                                        Resubmit All Documents ({{ $totalRejected }})
                                    </button>
                                </div>
                            </form>
                        </div>
                        @else
                        <div class="mt-2 mb-4 p-4 border rounded-3 text-center" style="background:#fff8f8; border-color:#f5c6cb !important;">
                            <h6 class="fw-bold mb-2" style="color:#842029;">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i>Action Required: Document Resubmission
                            </h6>
                            <p class="text-muted mb-3" style="font-size: 0.95rem;">
                                Some of your submitted documents require revisions. Since this is a <strong>{{ ucfirst($application->application_type) }}</strong> application, you must log in to your Applicant Portal to upload the replacements.
                            </p>
                            <a href="{{ route('login') }}" class="btn btn-danger fw-bold px-4 rounded-pill shadow-sm">
                                Log in to Applicant Portal
                            </a>
                        </div>
                        @endif
                        @endif

                        <hr class="my-4" style="border-color: #e9ecef;">
                        <h5 class="mb-3 fw-bold" style="color: #1a2e5a;">Submitted Documents</h5>

                        @php
                        // Group documents by their document type (section)
                        $grouped = $application->documents
                            ->sortBy(function ($doc) {
                                $typeId = $doc->documentField?->documentType?->id ?? 999999;
                                $fieldId = $doc->documentField?->id ?? 999999;
                                return sprintf('%08d-%08d', $typeId, $fieldId);
                            })
                            ->groupBy(fn($doc) => optional($doc->documentField?->documentType)->id);

                        $sectionCounter = 1;
                        @endphp

                        <div class="d-flex flex-column gap-4">
                            @foreach($grouped as $typeId => $docs)
                            @php
                            $sectionName = optional($docs->first()?->documentField?->documentType)->name ?? 'Other Documents';
                            @endphp

                            {{-- Section / Type Label --}}
                            <div class="border rounded-3 overflow-hidden">
                                <div class="px-3 py-2 fw-bold" style="background:#f0f4ff; color:#0b3d91; font-size:.85rem; letter-spacing:.3px;">
                                    <i class="bi bi-folder2-open me-2"></i>{{ $sectionCounter }}. {{ $sectionName }}
                                </div>

                                <div class="list-group list-group-flush">
                                    @foreach($docs as $doc)
                                    <div class="list-group-item px-3 py-3 d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-2">
                                        <div class="flex-grow-1">
                                            {{-- Field name --}}
                                            <h6 class="mb-1 fw-semibold" style="font-size:.9rem;">
                                                {{ $doc->documentField?->name ?? 'Document' }}
                                            </h6>

                                            {{-- Status badge + file icon --}}
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                @if($doc->status === 'approved')
                                                <span class="badge" style="background:#dcfce7; color:#166534;"><i class="bi bi-check-circle me-1"></i>Approved</span>
                                                @elseif(in_array($doc->status, ['returned','rejected']))
                                                <span class="badge" style="background:#fee2e2; color:#991b1b;"><i class="bi bi-x-circle me-1"></i>{{ $isForUpdate ? 'Requires Resubmission' : 'Rejected' }}</span>
                                                @else
                                                <span class="badge" style="background:#fef9c3; color:#854d0e;"><i class="bi bi-clock me-1"></i>Pending Review</span>
                                                @endif

                                                @if($doc->documentField?->input_type === 'file')
                                                <span class="text-muted small"><i class="bi bi-file-earmark-pdf"></i> Uploaded file</span>
                                                @elseif($doc->documentField?->input_type === 'date')
                                                <span class="text-muted small"><i class="bi bi-calendar"></i> {{ $doc->userDocument?->value ?? '—' }}</span>
                                                @else
                                                <span class="text-muted small"><i class="bi bi-chat-square-text"></i> {{ $doc->documentField?->displayValue($doc->userDocument?->value) ?? $doc->userDocument?->value ?? '—' }}</span>
                                                @endif
                                            </div>

                                            {{-- Evaluator remarks (only shown after notification is sent) --}}
                                            @if($isForUpdate && in_array($doc->status, ['returned','rejected']) && $doc->remarks)
                                            <div class="alert py-2 px-3 border-0 rounded mt-2 mb-0" style="background:#fee2e2; color:#7f1d1d; font-size:.85rem;">
                                                <strong><i class="bi bi-chat-left-text-fill me-1"></i>Evaluator Remarks:</strong>
                                                <p class="mb-0 mt-1">{{ $doc->remarks }}</p>
                                            </div>
                                            @endif
                                        </div>

                                        {{-- Resubmission file picker lives in the batch form below --}}
                                        @if($isForUpdate && in_array($doc->status, ['returned','rejected']) && $doc->documentField?->input_type === 'file')
                                        <div class="mt-1">
                                            <span class="badge" style="background:#fff3cd; color:#856404; font-size:.75rem;">
                                                <i class="bi bi-arrow-up-circle me-1"></i>Attach replacement below
                                            </span>
                                        </div>
                                        @endif
                                    </div>
                                    @endforeach
                                </div>
                            </div>
                            @php $sectionCounter++; @endphp
                            @endforeach
                        </div>

                        {{-- Instructor Credentials Tracking --}}
                        @if($application->user && $application->user->instructors->count() > 0)
                        <div class="border rounded-3 overflow-hidden mt-4">
                            <div class="px-3 py-2 fw-bold" style="background:#f0f4ff; color:#0b3d91; font-size:.85rem; letter-spacing:.3px;">
                                <i class="bi bi-person-badge me-2"></i>Instructor Credentials
                            </div>

                            <div class="list-group list-group-flush">
                                @foreach($application->user->instructors as $instructor)
                                {{-- Instructor Service Agreement --}}
                                <div class="list-group-item px-3 py-3 d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-2" style="background-color: #fafbfe;">
                                    <div class="flex-grow-1">
                                        <h6 class="mb-1 fw-semibold" style="font-size:.9rem; color:#1e3a5f;">
                                            {{ $instructor->first_name }} {{ $instructor->last_name }} &mdash; Service Agreement
                                        </h6>
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            @if($instructor->status === 'approved')
                                            <span class="badge" style="background:#dcfce7; color:#166534;"><i class="bi bi-check-circle me-1"></i>Approved</span>
                                            @elseif(in_array($instructor->status, ['returned','rejected']))
                                            <span class="badge" style="background:#fee2e2; color:#991b1b;"><i class="bi bi-x-circle me-1"></i>{{ $isForUpdate ? 'Requires Resubmission' : 'Rejected' }}</span>
                                            @else
                                            <span class="badge" style="background:#fef9c3; color:#854d0e;"><i class="bi bi-clock me-1"></i>Pending Review</span>
                                            @endif
                                            <span class="text-muted small"><i class="bi bi-file-earmark-pdf"></i> Uploaded PDF</span>
                                        </div>
                                        @if($isForUpdate && in_array($instructor->status, ['returned','rejected']) && $instructor->remarks)
                                        <div class="alert py-2 px-3 border-0 rounded mt-2 mb-0" style="background:#fee2e2; color:#7f1d1d; font-size:.85rem;">
                                            <strong><i class="bi bi-chat-left-text-fill me-1"></i>Evaluator Remarks:</strong>
                                            <p class="mb-0 mt-1">{{ $instructor->remarks }}</p>
                                        </div>
                                        @endif
                                    </div>
                                    @if($isForUpdate && in_array($instructor->status, ['returned','rejected']))
                                    <div class="mt-1">
                                        <span class="badge" style="background:#fff3cd; color:#856404; font-size:.75rem;">
                                            <i class="bi bi-arrow-down-circle me-1"></i>Attach replacement below
                                        </span>
                                    </div>
                                    @endif
                                </div>

                                {{-- Instructor Credentials --}}
                                @foreach($instructor->credentials as $cred)
                                <div class="list-group-item px-3 py-3 d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-2 ps-4">
                                    <div class="flex-grow-1">
                                        <h6 class="mb-1 fw-semibold" style="font-size:.9rem; color:#495057;">
                                            <span class="badge bg-secondary me-2" style="font-size:.7rem;">{{ $cred->type }}</span>{{ $cred->certificate_number }}
                                        </h6>
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            @if($cred->status === 'approved')
                                            <span class="badge" style="background:#dcfce7; color:#166534;"><i class="bi bi-check-circle me-1"></i>Approved</span>
                                            @elseif(in_array($cred->status, ['returned','rejected']))
                                            <span class="badge" style="background:#fee2e2; color:#991b1b;"><i class="bi bi-x-circle me-1"></i>{{ $isForUpdate ? 'Requires Resubmission' : 'Rejected' }}</span>
                                            @else
                                            <span class="badge" style="background:#fef9c3; color:#854d0e;"><i class="bi bi-clock me-1"></i>Pending Review</span>
                                            @endif
                                            <span class="text-muted small"><i class="bi bi-file-earmark-pdf"></i> Uploaded PDF</span>
                                        </div>
                                        @if($isForUpdate && in_array($cred->status, ['returned','rejected']) && $cred->remarks)
                                        <div class="alert py-2 px-3 border-0 rounded mt-2 mb-0" style="background:#fee2e2; color:#7f1d1d; font-size:.85rem;">
                                            <strong><i class="bi bi-chat-left-text-fill me-1"></i>Evaluator Remarks:</strong>
                                            <p class="mb-0 mt-1">{{ $cred->remarks }}</p>
                                        </div>
                                        @endif
                                    </div>
                                    @if($isForUpdate && in_array($cred->status, ['returned','rejected']))
                                    <div class="mt-1">
                                        <span class="badge" style="background:#fff3cd; color:#856404; font-size:.75rem;">
                                            <i class="bi bi-arrow-down-circle me-1"></i>Attach replacement below
                                        </span>
                                    </div>
                                    @endif
                                </div>
                                @endforeach
                                @endforeach
                            </div>
                        </div>
                        @endif


                    </div>
                </div>
                @else
                <div class="alert alert-warning text-center border-0 shadow-sm p-4 rounded-3" style="background-color: #fff8e6;">
                    <div class="mb-3">
                        <i class="bi bi-exclamation-circle text-warning" style="font-size: 3rem;"></i>
                    </div>
                    <h4 class="alert-heading fw-bold" style="color: #856404;">No Application Found</h4>
                    <p class="mb-0 text-dark">We couldn't find any application matching the tracking number <strong>{{ request('tracking_number') }}</strong>.</p>
                    <p class="small text-muted mt-2">Please double-check the tracking number from your email and try again.</p>
                </div>
                @endif
                @endif

                <div class="text-center mt-4 mb-5">
                    <a href="{{ url('/') }}" class="text-decoration-none fw-semibold" style="color: #0b3d91;">
                        Back to Home
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Server-side limit is max:15360 (kilobytes) for these uploads. Read the
        // ceiling the server publishes (App\Support\UploadLimits) instead of a
        // literal, so the browser guard can never sit above what PHP accepts; the
        // fallback mirrors TrackingController's resubmitAll()/submitPaymentPublic()
        // validation rules.
        const MAX_FILE_BYTES = (window.ARMS && window.ARMS.limits && window.ARMS.limits.maxFileBytes)
            || (15360 * 1024);
        const MAX_FILE_MB = (MAX_FILE_BYTES / (1024 * 1024)).toFixed(0);

        // Upload problems belong next to the field the applicant is looking at, not
        // in a banner at the top of a long tracking page — same bottom-right toast
        // the renewal/reinstatement form uses.
        function notifyFileProblem(html, plainText) {
            if (window.ARMS && window.ARMS.showToast) {
                window.ARMS.showToast(html, 'warning');
            } else {
                alert(plainText);
            }
        }

        // Show filename next to each file input after selection
        document.querySelectorAll('.batch-file-input, .payment-file-input').forEach(function(input) {
            input.addEventListener('change', function() {
                const wrapper = this.closest('div.file-upload-wrapper');
                const hint = wrapper.querySelector('.file-name-text');
                const btn = wrapper.querySelector('.custom-file-btn');
                const feedback = wrapper.querySelector('.file-invalid-feedback');
                const sectionLabel = wrapper.parentElement.querySelector('label.form-label');
                const isPayment = this.classList.contains('payment-file-input');
                const defaultOutlineClass = isPayment ? 'btn-outline-warning' : 'btn-outline-danger';
                const defaultColor = isPayment ? '#d97706' : '#842029';
                const defaultFeedbackText = feedback ? feedback.textContent : '';

                if (this.files.length > 0 && this.files[0].size > MAX_FILE_BYTES) {
                    // Oversized file — reject it immediately, don't let it reach the form
                    const sizeMb = (this.files[0].size / (1024 * 1024)).toFixed(1);
                    const rejectedName = this.files[0].name; // read before clearing the input
                    this.value = '';
                    this.classList.add('is-invalid');
                    if (feedback) {
                        feedback.textContent = `File is ${sizeMb}MB — the maximum allowed size is ${MAX_FILE_MB}MB. Please choose a smaller PDF.`;
                    }
                    notifyFileProblem(
                        `<strong>${rejectedName}</strong> is ${sizeMb} MB, over the ${MAX_FILE_MB} MB per-file limit.`,
                        `${rejectedName} is ${sizeMb} MB. Maximum file size is ${MAX_FILE_MB} MB.`
                    );
                    if (hint) {
                        hint.textContent = 'No file chosen';
                        hint.classList.add('text-muted');
                        hint.classList.remove('text-success', 'fw-bold');
                    }
                    if (btn) {
                        btn.classList.add(defaultOutlineClass);
                        btn.classList.remove('btn-success');
                        btn.style.cssText = `border-color:${defaultColor}; color:${defaultColor}; background-color: transparent;`;
                        btn.innerHTML = '<i class="bi bi-cloud-upload me-1"></i> Choose File';
                    }
                    if (sectionLabel) {
                        sectionLabel.innerHTML = 'Upload Replacement (PDF) <span class="text-danger">*</span>';
                        sectionLabel.style.cssText = `color: ${defaultColor} !important;`;
                    }
                    return;
                }

                this.classList.remove('is-invalid');
                if (feedback) {
                    feedback.textContent = defaultFeedbackText;
                }

                if (this.files.length > 0) {
                    if (hint) {
                        hint.innerHTML = '<span class="text-dark fw-normal">File:</span> ' + this.files[0].name;
                        hint.classList.remove('text-muted');
                        hint.classList.add('text-success', 'fw-bold');
                    }
                    if (btn) {
                        btn.classList.remove(defaultOutlineClass);
                        btn.classList.add('btn-success');
                        btn.style.cssText = 'border-color: #198754 !important; background-color: #198754 !important; color: white !important;';
                        btn.innerHTML = '<i class="bi bi-check-circle me-1"></i> File Selected';
                    }
                    if (sectionLabel) {
                        sectionLabel.innerHTML = 'Ready for Resubmission <i class="bi bi-check2-circle"></i>';
                        sectionLabel.style.cssText = 'color: #198754 !important;';
                    }
                } else {
                    if (hint) {
                        hint.textContent = 'No file chosen';
                        hint.classList.add('text-muted');
                        hint.classList.remove('text-success', 'fw-bold');
                    }
                    if (btn) {
                        btn.classList.add(defaultOutlineClass);
                        btn.classList.remove('btn-success');
                        btn.style.cssText = `border-color:${defaultColor}; color:${defaultColor}; background-color: transparent;`;
                        btn.innerHTML = '<i class="bi bi-cloud-upload me-1"></i> Choose File';
                    }
                    if (sectionLabel) {
                        sectionLabel.innerHTML = 'Upload Replacement (PDF) <span class="text-danger">*</span>';
                        sectionLabel.style.cssText = `color: ${defaultColor} !important;`;
                    }
                }
            });
        });

        function hasOversizedFile(formEl) {
            return Array.from(formEl.querySelectorAll('.batch-file-input, .payment-file-input'))
                .some(inp => inp.files.length > 0 && inp.files[0].size > MAX_FILE_BYTES);
        }

        // Prevent double-submit
        const form = document.getElementById('batch-resubmit-form');
        const btn = document.getElementById('btn-resubmit-all');
        if (form && btn) {
            form.addEventListener('submit', function(e) {
                if (hasOversizedFile(form)) {
                    e.preventDefault();
                    notifyFileProblem(
                        `One or more selected files exceed the <strong>${MAX_FILE_MB} MB</strong> per-file limit. Please choose smaller PDFs before resubmitting.`,
                        `One or more selected files exceed the ${MAX_FILE_MB} MB limit. Please choose smaller PDFs before resubmitting.`
                    );
                    return;
                }
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Submitting…';
            });
        }

        // Prevent double-submit on payment upload form
        const paymentForm = document.getElementById('payment-submit-form');
        const paymentBtn = document.getElementById('btn-payment-submit');
        if (paymentForm && paymentBtn) {
            paymentForm.addEventListener('submit', function(e) {
                if (hasOversizedFile(paymentForm)) {
                    e.preventDefault();
                    notifyFileProblem(
                        `The selected file exceeds the <strong>${MAX_FILE_MB} MB</strong> limit. Please choose a smaller file before uploading.`,
                        `The selected file exceeds the ${MAX_FILE_MB} MB limit. Please choose a smaller file before uploading.`
                    );
                    return;
                }
                paymentBtn.disabled = true;
                paymentBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Uploading…';
            });
        }

        // Loading state for track search
        const trackForm = document.getElementById('trackSearchForm');
        if (trackForm) {
            trackForm.addEventListener('submit', function(e) {
                if (!this.checkValidity()) {
                    e.preventDefault();
                    e.stopPropagation();
                    this.classList.add('was-validated');
                } else {
                    this.classList.add('was-validated');
                    const tBtn = document.getElementById('trackSearchBtn');
                    const tText = document.getElementById('trackSearchText');
                    const tSpinner = document.getElementById('trackSearchSpinner');
                    if (tBtn) tBtn.disabled = true;
                    if (tText) tText.classList.add('d-none');
                    if (tSpinner) tSpinner.classList.remove('d-none');
                }
            });
        }
    });
</script>

<style>
    .file-upload-wrapper .custom-file-btn {
        transition: all 0.2s ease;
        cursor: pointer;
    }

    .was-validated .real-file-input:invalid~.file-invalid-feedback,
    .real-file-input.is-invalid~.file-invalid-feedback {
        display: block !important;
    }

    .was-validated .real-file-input:invalid~div .custom-file-btn,
    .real-file-input.is-invalid~div .custom-file-btn {
        border-color: var(--bs-danger) !important;
        color: var(--bs-danger) !important;
        background-color: transparent !important;
    }

    .real-file-input:valid~div .custom-file-btn {
        background-color: #198754 !important;
        border-color: #198754 !important;
        color: white !important;
    }
</style>
<script>
    /**
     * Resubmit form: Articles of Incorporation is only required when the applicant
     * sets the registering authority to SEC. Mirrors the rule on the new-application
     * form. Clearing the input on the way out stops a hidden field smuggling a file
     * into the submission.
     */
    (function () {
        const box = document.getElementById('resubmitLegal03Container');
        if (!box) return;

        const form = box.closest('form');
        const select = form ? form.querySelector('select[name^="values["]') : null;
        const input = document.getElementById('resubmit_doc_LEGAL_03');
        if (!select || !input) return;

        const mustUpload = input.hasAttribute('data-legal03-required');

        function sync() {
            const needsArticles = select.value === 'SEC';
            box.hidden = !needsArticles;
            input.required = needsArticles && mustUpload;

            if (!needsArticles && input.value) {
                input.value = '';
                input.classList.remove('is-invalid');
                const nameText = box.querySelector('.file-name-text');
                if (nameText) {
                    nameText.textContent = 'No file chosen';
                    nameText.classList.add('text-muted');
                }
            }
        }

        select.addEventListener('change', sync);
        sync();
    })();
</script>

@endsection