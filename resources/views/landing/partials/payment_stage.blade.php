{{--
    Tracking page: the payment stage of an application — the notice once a
    proof of payment is in (or rejected), and while it is awaited the
    payment instructions with the upload form, posted to $paymentUrl
    (default: the tracking page's TrackingController::submitPaymentPublic;
    the practitioner portal's renewal posts to its own).

    Expects $application.
--}}
{{-- ── Payment Verification Notice (after payment submitted) ── --}}
@php
    $payment = $application->payment;
@endphp
@if($application->latestStatus?->status?->name === 'Payment Verification')
@if($payment && $payment->proof_of_payment_status === 'rejected')
<div class="rounded-3 border mb-4 overflow-hidden" style="border-color:#dc3545 !important; border-width: 1px !important;">
    <div class="px-4 py-2 fw-bold d-flex align-items-center gap-2"
        style="background:#dc3545; color:#fff; font-size:.9rem;">
        <i class="bi bi-x-circle-fill"></i> Payment Rejected — Revisions Required
    </div>
    <div class="px-4 py-3" style="background:#fff8f8;">
        <p class="mb-0 text-danger fw-bold" style="font-size:.92rem;">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            Your proof of payment was rejected. Please review the remarks below and upload the corrected file.
        </p>
    </div>
</div>
@else
<div class="rounded-3 border mb-4 overflow-hidden" style="border-color:#22c55e !important; border-width: 1px !important;">
    <div class="px-4 py-2 fw-bold d-flex align-items-center gap-2"
        style="background:#16a34a; color:#fff; font-size:.9rem;">
        <i class="bi bi-check-circle-fill"></i> Payment Received — Under Verification
    </div>
    <div class="px-4 py-3" style="background:#f0fdf4;">
        <p class="mb-0 text-success fw-semibold" style="font-size:.92rem;">
            <i class="bi bi-hourglass-split me-2"></i>
            Your proof of payment has been submitted and is currently being reviewed by our verifiers. We will notify you once it has been processed.
        </p>
    </div>
</div>
@endif
@endif

{{-- ── Payment Requirements Upload Section ── --}}
@if($application->latestStatus?->status?->name === 'Awaiting Payment' || ($application->latestStatus?->status?->name === 'Payment Verification' && $payment && $payment->proof_of_payment_status === 'rejected'))
<div class="rounded-3 border mb-4 overflow-hidden" style="border-color:#fbbf24 !important; border-width: 1px !important;">
    <div class="px-4 py-2 fw-bold d-flex align-items-center gap-2"
        style="background:#f59e0b; color:#fff; font-size:.9rem;">
        <i class="bi bi-credit-card-2-back-fill"></i> {{ $application->skipsInterview() ? 'Recommendation Approved!' : 'Interview Passed!' }} Submit Proof of Payment
    </div>
    <div class="px-4 py-3" style="background:#fffbeb;">
        <div class="alert alert-warning border border-warning-subtle d-flex align-items-start gap-3 p-3 mb-3 bg-white" style="border-radius: 10px; color: #856404;">
            <i class="bi bi-info-circle-fill fs-5 mt-1 text-warning"></i>
            <div class="w-100">
                <h6 class="fw-bold mb-2" style="color: #856404; font-size: 1rem;">Payment Instructions & Steps</h6>
                <p class="mb-3 small text-dark">Congratulations on your accreditation as {{ $application->isPractitioner() ? 'an' : 'a' }} {{ $application->accreditationTitle() }}! We would like to inform you that your accreditation as {{ $application->accreditationTitle() }} is approved by the Office of the Executive Director.</p>
                
                <div class="mb-3">
                    <strong class="small d-block text-dark mb-1">1. Payment Details:</strong>
                    <ul class="mb-0 small text-muted pl-3" style="list-style-type: disc;">
                        <li>Account Name: <strong>Occupational Safety and Health Center</strong></li>
                        <li>Account Number: <strong>0711-0536-03</strong></li>
                        <li>Amount: <strong>{{ $application->paymentAmount() }} Pesos</strong></li>
                    </ul>
                </div>

                <div class="mb-3">
                    <strong class="small d-block text-dark mb-1">2. Mode of Payment:</strong>
                    <p class="mb-0 small text-muted" style="line-height: 1.4;">
                        Payments through GCash, Pay Maya, and other online banking methods are not advisable. Please use Landbank Mobile Banking or Landbank-Over-The-Counter only. You may also pay in Cash through our Finance and Admin Division.
                    </p>
                </div>

                <div>
                    <strong class="small d-block text-dark mb-1">3. Proof of Payment:</strong>
                    <ul class="mb-0 small text-muted pl-3" style="list-style-type: disc;">
                        <li>Ensure that the Branch of Account and Bank Teller’s machine validation are visibly printed on your receipt.</li>
                        <li>After making your payment, provide a scanned copy of the deposit slip or a screenshot of the Proof of Payment, with the name of the payor, via email, or upload it below.</li>
                    </ul>
                </div>
            </div>
        </div>
        <p class="small text-muted mb-3">
            We will update you as soon as they are ready for release. Please submit your Proof of Payment below to proceed.
        </p>

        @php
        $payment = $application->payment;
        $reqs = [
        'proof_of_payment' => ['label' => 'Proof of Payment', 'desc' => 'Attach clear copy of your payment receipt or deposit slip (PDF/JPG/PNG)', 'accept' => '.pdf,.jpg,.jpeg,.png'],
        ];
        $needsUpload = false;
        @endphp

        <form action="{{ $paymentUrl ?? route('track.submit_payment') }}" method="POST" enctype="multipart/form-data" id="payment-submit-form" class="mt-2">
            @csrf
            <input type="hidden" name="tracking_number" value="{{ $application->tracking_number }}">

            <div class="d-flex flex-column gap-3">
                @foreach($reqs as $key => $info)
                @php
                $filePath = $payment ? $payment->$key : null;
                $status = $payment ? $payment->{"{$key}_status"} : 'missing';
                if (!$filePath) {
                    $status = 'missing';
                }
                $remarks = $payment ? $payment->{"{$key}_remarks"} : '';
                @endphp
                <div class="p-3 bg-white border rounded shadow-sm" style="border-color: #f1f3f5 !important;">
                    <div class="d-flex flex-column gap-2">
                        <div>
                            <h6 class="mb-1 fw-bold text-dark" style="font-size: .92rem;">{{ $info['label'] }}</h6>
                            <small class="text-muted d-block" style="font-size: .8rem;">{{ $info['desc'] }}</small>

                            <div class="mt-2 d-flex align-items-center gap-2">
                                @if($status === 'approved')
                                <span class="badge text-success bg-success-subtle border border-success-subtle px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i>Approved</span>
                                @elseif($status === 'rejected')
                                <span class="badge text-danger bg-danger-subtle border border-danger-subtle px-2 py-1"><i class="bi bi-x-circle-fill me-1"></i>Requires Revision</span>
                                @elseif($status === 'pending')
                                <span class="badge text-warning bg-warning-subtle border border-warning-subtle px-2 py-1"><i class="bi bi-hourglass-split me-1"></i>Pending Review</span>
                                @else
                                <span class="badge text-secondary bg-secondary-subtle border border-secondary-subtle px-2 py-1"><i class="bi bi-file-earmark-arrow-up me-1"></i>Not Uploaded</span>
                                @endif

                                @if($filePath)
                                <span class="text-muted small" style="font-size: .78rem;"><i class="bi bi-file-earmark-check-fill"></i> {{ basename($filePath) }}</span>
                                @endif
                            </div>

                            @if($status === 'rejected' && $remarks)
                            <div class="alert alert-danger py-1 px-2 border-0 rounded mt-2 mb-0" style="font-size:.8rem;">
                                <strong>Verifier Remarks:</strong> {{ $remarks }}
                            </div>
                            @endif
                        </div>

                        @if($status === 'missing' || $status === 'rejected')
                        @php $needsUpload = true; @endphp
                        <div class="mt-2">
                            <div class="file-upload-wrapper">
                                <input type="file" name="{{ $key }}" id="input-{{ $key }}" class="real-file-input payment-file-input visually-hidden" accept="{{ $info['accept'] }}" required>
                                <div class="d-flex align-items-center gap-2">
                                    <label for="input-{{ $key }}" class="btn btn-outline-warning btn-sm mb-0 px-3 fw-semibold custom-file-btn" style="border-color:#d97706; color:#d97706;">
                                        <i class="bi bi-cloud-upload me-1"></i> Choose File
                                    </label>
                                    <span class="file-name-text text-muted text-truncate" style="font-size: .8rem; max-width: 300px;">No file chosen</span>
                                </div>
                                <div class="invalid-feedback file-invalid-feedback" style="font-size: 0.8rem; margin-top: 4px;">Please select a valid file.</div>
                            </div>
                        </div>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>

            @if($needsUpload)
            <div class="mt-3 text-end">
                <button type="submit" id="btn-payment-submit" class="btn btn-warning fw-bold px-4" style="background:#d97706; border-color:#d97706; color:#fff; border-radius: 8px;">
                    <i class="bi bi-cloud-arrow-up-fill me-1"></i> Upload Proof of Payment
                </button>
            </div>
            @else
            <div class="alert alert-success mt-3 mb-0 small text-center fw-semibold">
                <i class="bi bi-check-circle-fill me-1"></i> Proof of Payment has been uploaded. Awaiting accreditation team to verify the payment.
            </div>
            @endif
        </form>
    </div>
</div>
@endif
