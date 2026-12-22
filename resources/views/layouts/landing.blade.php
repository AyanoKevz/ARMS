<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">
    <title>@yield('title', 'ARMS – Accreditation Reporting and Monitoring System')</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Upload ceilings derived from PHP config (App\Support\UploadLimits) so the
         client-side guards always track the server rather than a hardcoded number. --}}
    <meta name="arms-max-upload-bytes" content="{{ $armsMaxUploadBytes ?? 0 }}">
    <meta name="arms-max-file-bytes" content="{{ $armsMaxFileBytes ?? 0 }}">
    <meta name="arms-max-file-count" content="{{ $armsMaxFileCount ?? 0 }}">
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/landing.css') }}">
    <link rel="icon" href="{{ asset('images/oshc-icon.ico') }}" type="image/x-icon">
    @stack('styles')
</head>

<body>
    @include('partials.preloader')

    {{-- ══ NAVBAR — lives outside smooth-wrapper so position:fixed works ══ --}}
    <nav class="navbar navbar-arms {{ request()->is('/') ? '' : 'navbar-solid' }} navbar-expand-lg">
        <div class="container">
            <a class="navbar-brand" href="{{ url('/') }}">
                <img src="{{ asset('images/oshc-logo.png') }}" class="brand-logo" alt="OSHC Logo">
                <div class="brand-text">
                    <span class="brand-title">OSHC – ARMS</span>
                    <span class="brand-sub">Accreditation Reporting and Monitoring System</span>
                </div>
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMain"
                aria-controls="navMain" aria-expanded="false" aria-label="Toggle navigation">
                <i class="bi bi-list text-white fs-4"></i>
            </button>

            <div class="collapse navbar-collapse" id="navMain">
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item">
                        <a class="nav-link" href="{{ url('/') }}">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="https://oshc.dole.gov.ph/about-us/" target="_blank">About OSHC</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link btn-nav-ext" href="{{ route('login') }}">
                            <i class="bi bi-box-arrow-in-right me-1"></i> Login
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    {{-- ══ SMOOTH SCROLL WRAPPER ══ --}}
    <div id="smooth-wrapper">
        <div id="smooth-content">

            {{-- ══ MAIN CONTENT ══ --}}
            <main>
                @yield('content')
            </main>

            {{-- ══ FOOTER ══ --}}
            <footer class="footer">
                <div class="footer-top">
                    <div class="container">
                        <div class="row g-5">

                            <div class="col-lg-4">
                                <div class="footer-logo">
                                    <img src="{{ asset('images/oshc-logo.png') }}" alt="OSHC Logo" loading="lazy">
                                </div>
                                <p class="footer-brand-name">Occupational Safety and Health Center</p>
                                <address>
                                    North Avenue corner Sen. Miriam P. Defensor-Santiago Avenue,<br>
                                    Diliman, Quezon City, Philippines 1105
                                </address>
                                <div class="mt-3">
                                    <div class="footer-contact-item">
                                        <i class="bi bi-telephone-fill"></i>
                                        <span>(02) 8-929-6036</span>
                                    </div>
                                    <div class="footer-contact-item">
                                        <i class="bi bi-envelope-fill"></i>
                                        <a href="mailto:oed@oshc.dole.gov.ph"
                                            style="color:rgba(255,255,255,.55);text-decoration:none;">oed@oshc.dole.gov.ph</a>
                                    </div>
                                </div>
                            </div>

                            <div class="col-sm-6 col-lg-2 offset-lg-1">
                                <p class="footer-heading">Mandate</p>
                                <ul class="footer-links">
                                    <li><a href="#">Training</a></li>
                                    <li><a href="#">Research</a></li>
                                    <li><a href="#">Technical Services</a></li>
                                    <li><a href="#">Information Campaign</a></li>
                                </ul>
                            </div>

                            <div class="col-sm-6 col-lg-2">
                                <p class="footer-heading">Events</p>
                                <ul class="footer-links">
                                    <li><a href="#">Gawad Kaligtasan at Kalusugan (GKK)</a></li>
                                    <li><a href="#">National OSH Congress</a></li>
                                    <li><a href="#">Occupational Medicine Week</a></li>
                                </ul>
                            </div>

                            <div class="col-sm-6 col-lg-3">
                                <p class="footer-heading">Portals</p>
                                <ul class="footer-links">
                                    <li><a href="{{ route('login') }}">Login</a></li>
                                    <li><a href="{{ route('register') }}">Register</a></li>
                                </ul>
                            </div>

                        </div>
                    </div>
                </div>
                <div class="footer-bottom">
                    <div class="container">
                        <span>Copyright &copy; {{ date('Y') }} Occupational Safety and Health Center. All rights reserved.</span>
                    </div>
                </div>
            </footer>

        </div>{{-- /#smooth-content --}}
    </div>{{-- /#smooth-wrapper --}}

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    {{-- GSAP core + plugins (cdnjs 3.13.0) --}}
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.13.0/gsap.min.js" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.13.0/ScrollTrigger.min.js" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.13.0/ScrollToPlugin.min.js" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.13.0/ScrollSmoother.min.js" defer></script>
    @stack('scripts')
    {{-- Must load before landing.js, which delegates to window.ARMS.showToast.
         Both are deferred, so execution follows document order. --}}
    <script src="{{ \App\Support\AssetVersion::url('js/toast.js') }}" defer></script>
    <script src="{{ \App\Support\AssetVersion::url('js/landing.js') }}" defer></script>

</body>

</html>