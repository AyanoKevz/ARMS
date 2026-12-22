{{-- The renewal pages' flash messages (submitted, booked, resubmitted, paid, refused). --}}
@foreach(['success' => ['alert-success', 'bi-check-circle-fill'], 'error' => ['alert-danger', 'bi-exclamation-triangle-fill']] as $key => [$tone, $icon])
    @if(session($key))
        <div class="alert {{ $tone }} alert-dismissible fade show" role="alert">
            <i class="bi {{ $icon }} me-2"></i>{{ session($key) }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
@endforeach

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Please correct the following:</div>
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
