@extends('emails.layout')

@section('title', 'Interview Passed — ARMS')

@section('css')
        .icon-circle.passed {
            background: linear-gradient(135deg, #e8f5e9, #c8e6c9);
        }
@endsection

@section('content')

    {{-- Also sent, reworded, when a renewal with no change of employer or
         position has every document approved: it skips the interview. --}}
    @php $noInterview = $application->skipsInterview(); @endphp

    <div class="icon-circle passed">🎉</div>
    <h2>{{ $noInterview ? 'Your Renewal Documents Are Approved' : 'Congratulations! You Passed the Interview' }}</h2>
    <p>
        Dear <strong>{{ $application->user->name ?? $application->user->email }}</strong>,
    </p>
    <p>
        @if($noInterview)
            Every document of your renewal of accreditation as an {{ $application->accreditationTitle() }} has been
            approved. With no change of employer or position, no interview is needed.
        @else
            Congratulations on passing the evaluation and panel interview for your accreditation as
            an {{ $application->accreditationTitle() }}!
        @endif
    </p>
    <p>
        Your {{ $noInterview ? 'renewal' : 'application' }} is now being recommended for approval to the Office of the Executive Director.
    </p>

    <div class="tracking-card">
        <p class="label">Tracking Number</p>
        <p class="value">{{ $application->tracking_number }}</p>
        <p class="label">Application Status</p>
        <p class="value-status">✅ {{ $noInterview ? 'Documents Approved' : 'Passed' }} — For Recommendation</p>
    </div>

    <p class="info-box blue">
        <strong>Next Step:</strong> Once your recommendation is approved, we will email you the payment
        instructions for the accreditation fee of <strong>{{ $application->paymentAmount() }} Pesos</strong>.
        No action is needed from you yet.
    </p>

    <div class="btn-wrap">
        <a href="{{ $application->applicantTrackingUrl() }}" class="btn-primary">
            Track My Application
        </a>
    </div>

    <p>
        Thank you, and we look forward to your cooperation.
    </p>

@endsection
