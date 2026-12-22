{{--
    Tracking page: the booked interview's date, time, mode and venue while
    the application is Scheduled for Interview. Expects $application.
--}}
{{-- ── Interview Schedule Banner ── --}}
@php $interview = $application->interview; @endphp
@if($interview && $application->latestStatus?->status?->name === 'Scheduled for Interview')
<div class="rounded-3 border mb-4 overflow-hidden" style="border-color:#bfdbfe !important;">
    <div class="px-4 py-2 fw-bold d-flex align-items-center gap-2"
        style="background:#1d4ed8; color:#fff; font-size:.9rem;">
        <i class="bi bi-camera-video-fill"></i> Your Interview Has Been Scheduled
    </div>
    <div class="px-4 py-3" style="background:#eff6ff;">
        <div class="row g-3">
            <div class="col-6 col-md-3">
                <p class="text-uppercase text-muted fw-bold mb-1" style="font-size:.72rem; letter-spacing:.4px;">Date</p>
                <p class="mb-0 fw-bold" style="color:#1e3a5f; font-size:.95rem;">
                    <i class="bi bi-calendar-event me-1 text-primary"></i>
                    {{ $interview->interview_date->format('F d, Y') }}
                </p>
            </div>
            <div class="col-6 col-md-3">
                <p class="text-uppercase text-muted fw-bold mb-1" style="font-size:.72rem; letter-spacing:.4px;">Time</p>
                <p class="mb-0 fw-bold" style="color:#1e3a5f; font-size:.95rem;">
                    <i class="bi bi-clock me-1 text-primary"></i>
                    {{ \Carbon\Carbon::parse($interview->interview_time)->format('h:i A') }}
                </p>
            </div>
            <div class="col-6 col-md-3">
                <p class="text-uppercase text-muted fw-bold mb-1" style="font-size:.72rem; letter-spacing:.4px;">Mode</p>
                <p class="mb-0 fw-bold" style="color:#1e3a5f; font-size:.95rem;">
                    @if($interview->mode === 'online')
                    <i class="bi bi-camera-video me-1 text-primary"></i> Online
                    @else
                    <i class="bi bi-people me-1 text-primary"></i> Face-to-Face
                    @endif
                </p>
            </div>
            @if($interview->venue)
            <div class="col-6 col-md-3">
                <p class="text-uppercase text-muted fw-bold mb-1" style="font-size:.72rem; letter-spacing:.4px;">Venue</p>
                <p class="mb-0 fw-bold" style="color:#1e3a5f; font-size:.95rem;">
                    <i class="bi bi-geo-alt me-1 text-primary"></i>
                    {{ $interview->venue }}
                </p>
            </div>
            @endif
        </div>
        <p class="mb-0 mt-3 small text-muted">
            <i class="bi bi-info-circle me-1"></i>
            Please be ready on the scheduled date and time. Contact our office if you need to reschedule.
        </p>
    </div>
</div>
@endif
