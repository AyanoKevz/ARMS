<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <!-- Meta, title, CSS, favicons, etc. -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Upload ceilings derived from PHP config (App\Support\UploadLimits) so the
         client-side guards always track the server rather than a hardcoded number. --}}
    <meta name="arms-max-upload-bytes" content="{{ $armsMaxUploadBytes ?? 0 }}">
    <meta name="arms-max-file-bytes" content="{{ $armsMaxFileBytes ?? 0 }}">
    <meta name="arms-max-file-count" content="{{ $armsMaxFileCount ?? 0 }}">

    <title>@yield('title', 'ARMS') | Portal</title>
    <link rel="icon" href="{{ asset('images/oshc-icon.ico') }}" type="image/x-icon">

    <!-- DNS preconnect so the browser starts handshakes with CDN hosts immediately -->
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Gentelella CSS Base -->
    <link rel="stylesheet" href="{{ asset('gentelella/assets/init-Cvid-qA8.css') }}">

    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <!-- Portal UI Overrides -->
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('css/portal.css') }}">

    @stack('styles')
</head>

<body class="nav-md">
    @include('partials.preloader')
    <div class="container body">
        <div class="main_container">
            <!-- Sidebar Navigation -->
            <div class="col-md-3 left_col" aria-label="Sidebar navigation">
                <div class="left_col scroll-view">
                    <div class="navbar nav_title border-0">
                        <a href="{{ url('/') }}" class="site_title" style="display:flex;align-items:center;gap:.6rem;text-decoration:none;">
                            <img src="{{ asset('images/oshc-logo.png') }}" alt="OSHC" style="height:34px;width:auto;flex-shrink:0;">
                            <span style="font-family:'Poppins',sans-serif;font-size:.9rem;font-weight:700;color:#fff;line-height:1.1;">
                                OSHC-ARMS
                                <span style="color:#D4AC4B;font-weight:500;font-size:.7rem;display:block;letter-spacing:.1em;text-transform:uppercase;">
                                    @yield('sidebar_subheading')
                                </span>
                            </span>
                        </a>
                    </div>

                    <div class="clearfix"></div>

                    <!-- menu profile quick info -->
                    <div class="profile clearfix">
                        <div class="profile_pic">
                            <img src="{{ asset(Auth::user()->user_photo ?? 'images/profile_picture/default_photo.jpg') }}" alt="..." class="img-circle profile_img" loading="lazy" onerror="this.src='https://ui-avatars.com/api/?name=User&background=random';">
                        </div>
                        <div class="profile_info">
                            <span>Welcome,</span>
                            <h2>{{ Auth::user()->name ?? 'User' }}</h2>
                        </div>
                    </div>
                    <!-- /menu profile quick info -->

                    <br />

                    <!-- sidebar menu -->
                    <div id="sidebar-menu" class="main_menu_side hidden-print main_menu">
                        <div class="menu_section">
                            <h3>General</h3>
                            <ul class="nav side-menu">
                                @yield('sidebar')
                            </ul>
                        </div>
                    </div>
                    <!-- /sidebar menu -->

                    <!-- /menu footer buttons -->
                    <div class="sidebar-footer hidden-small d-flex flex-column align-items-center justify-content-center" style="background: #091e3e; border-top: 1px solid var(--portal-gold); position: relative; padding: 6px 0;">
                        <div id="real-time-date" style="font-size: 0.65rem; font-weight: 500; color: var(--portal-gold); text-transform: uppercase; letter-spacing: 0.05em; line-height: 1;"></div>
                        <div id="real-time-clock" style="font-size: 0.8rem; font-weight: 700; color: #fff; line-height: 1.2;"></div>
                    </div>
                    <!-- /menu footer buttons -->
                </div>
            </div>

            <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                @csrf
            </form>

            <script>
                function updateClock() {
                    const now = new Date();
                    const optionsDate = { month: 'short', day: '2-digit', year: 'numeric' };
                    const optionsTime = { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true };
                    
                    document.getElementById('real-time-date').innerText = now.toLocaleDateString('en-US', optionsDate);
                    document.getElementById('real-time-clock').innerText = now.toLocaleTimeString('en-US', optionsTime);
                }
                setInterval(updateClock, 1000);
                updateClock(); // Initial call
            </script>

            <!-- top navigation -->
            <div class="top_nav">
                <div class="nav_menu d-flex align-items-center justify-content-between">
                    <div class="nav toggle">
                        <a id="menu_toggle"><i class="fas fa-bars"></i></a>
                    </div>
                    <nav class="nav navbar-nav ms-auto">
                        <ul class="navbar-right d-flex align-items-center gap-3 pe-3">
                            @php
                                // Admins and applicants read the same bell but
                                // through different route groups: the admin
                                // notification routes sit behind the 'admin'
                                // allow-list an applicant cannot pass.
                                $notificationBase = auth()->user()->adminProfile ? 'admin' : 'applicant';

                                // This layout wraps every authenticated page, so the bell
                                // is the most-run query in the system. Counting in SQL and
                                // limiting to the five that are shown keeps it two small
                                // reads, rather than hydrating every unread row a long-lived
                                // account has accumulated just to show a number and a list.
                                $unreadCount  = auth()->user()->unreadNotifications()->count();
                                $recentUnread = $unreadCount > 0
                                    ? auth()->user()->unreadNotifications()->latest()->limit(5)->get()
                                    : collect();
                            @endphp
                            <li class="nav-item dropdown">
                                <a href="#" class="dropdown-toggle info-number" id="navbarDropdown1" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="fas fa-bell"></i>
                                    @if($unreadCount > 0)
                                        <span class="badge bg-danger rounded-pill" style="position: absolute; top: 0px; right: 0px; font-size: 0.6rem;">
                                            {{ $unreadCount }}
                                        </span>
                                    @endif
                                </a>
                                <ul class="dropdown-menu list-unstyled msg_list dropdown-menu-end shadow" role="menu" aria-labelledby="navbarDropdown1" style="min-width: 300px; padding: 0;">
                                    <li class="p-2 border-bottom bg-light">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="fw-bold ms-2">Notifications</span>
                                            <form action="{{ url($notificationBase . '/notifications/mark-all-read') }}" method="POST" class="m-0 p-0">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-link text-decoration-none m-0 p-0 me-2" style="font-size: 0.8rem;">Mark all as read</button>
                                            </form>
                                        </div>
                                    </li>
                                    @forelse($recentUnread as $notification)
                                        <li class="border-bottom p-2" style="background: transparent;">
                                            <a class="dropdown-item d-flex flex-column text-wrap" href="{{ url($notificationBase . '/notifications/' . $notification->id . '/read') }}" style="white-space: normal; line-height: 1.4; padding: 6px 12px; background: transparent;">
                                                <span class="text-muted" style="font-size: 0.72rem; display: block; margin-bottom: 3px; font-weight: normal;">{{ $notification->created_at->diffForHumans() }}</span>
                                                <span class="text-dark" style="font-size: 0.84rem; display: block; font-weight: 500; white-space: normal;">
                                                    {{ $notification->data['message'] ?? 'You have a new notification.' }}
                                                </span>
                                            </a>
                                        </li>
                                    @empty
                                        <li class="p-3 text-center text-muted small">
                                            No new notifications
                                        </li>
                                    @endforelse
                                </ul>
                            </li>
                            <li class="nav-item dropdown">
                                <a href="#" role="button" class="user-profile dropdown-toggle" aria-haspopup="true" id="navbarDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                    <img src="{{ asset(Auth::user()->user_photo ?? 'images/profile_picture/default_photo.jpg') }}" alt="" loading="lazy" onerror="this.src='https://ui-avatars.com/api/?name=User&background=random';">{{ Auth::user()->name ?? 'User' }}
                                </a>
                                <div class="dropdown-menu dropdown-menu-end dropdown-usermenu dropdown-menu-sm" aria-labelledby="navbarDropdown">
                                    <a class="dropdown-item" href="{{ route('profile.index') }}" style="color: #222 !important;"> Profile</a>
                                    <a class="dropdown-item" href="#" style="color: #222 !important;" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                                        <i class="fas fa-sign-out-alt float-end" style="color: #222 !important;"></i> Log Out
                                    </a>
                                </div>
                            </li>
                        </ul>
                    </nav>
                </div>
            </div>
            <!-- /top navigation -->

            <!-- page content -->
            <main class="right_col" role="main" aria-label="Main content">
                @yield('content')
            </main>
            <!-- /page content -->

            <!-- footer content -->
            <footer>
                <div class="pull-right">
                 Copyright &copy; {{ date('Y') }} Occupational Safety and Health Center. All rights reserved.
                </div>
                <div class="clearfix"></div>
            </footer>
            <!-- /footer content -->
        </div>
    </div>

    <!-- Gentelella Base JS (Core dependencies and initialization) -->
    <!-- type="module" scripts are deferred by the browser spec (non-blocking) -->
    <script type="module" src="{{ asset('gentelella/js/vendor-core-BT4uIdWA.js') }}"></script>
    <script type="module" src="{{ asset('gentelella/js/vendor-forms-35DJolKh.js') }}"></script>
    <script type="module" src="{{ asset('gentelella/js/purify.es-BRHCahJ2.js') }}"></script>
    <script type="module" src="{{ asset('gentelella/js/security-ChJmw7QZ.js') }}"></script>
    <script type="module" src="{{ asset('gentelella/js/init-CkBYjM5e.js') }}"></script>
    <script type="module" src="{{ asset('gentelella/js/main-minimal-Ba_GM_Ws.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Prevent Gentelella's JS height calculation from stretching the page.
            // We disconnect the observer before mutating and reconnect after to avoid
            // triggering the observer on our own changes (infinite loop prevention).
            const rightCol = document.querySelector('.right_col');
            if (rightCol) {
                let rightColObserverActive = true;
                const rightColObserver = new MutationObserver(() => {
                    if (!rightColObserverActive) return;
                    if (rightCol.style.minHeight && rightCol.style.minHeight !== 'auto') {
                        rightColObserverActive = false;
                        rightCol.style.minHeight = 'auto';
                        // Re-enable on next frame so our own write doesn't recurse
                        requestAnimationFrame(() => { rightColObserverActive = true; });
                    }
                });
                rightColObserver.observe(rightCol, { attributes: true, attributeFilter: ['style'] });
                rightCol.style.minHeight = 'auto';
            }

            // Prevent Gentelella from overriding the fixed sidebar height
            const leftCol = document.querySelector('.col-md-3.left_col');
            if (leftCol) {
                leftCol.style.height = '100vh';
                leftCol.style.minHeight = '100vh';
                const scrollView = leftCol.querySelector('.left_col.scroll-view');
                if (scrollView) {
                    scrollView.style.height = '100%';
                    scrollView.style.minHeight = '0';
                }
                // Use a flag to avoid the observer firing on its own writes
                let sidebarObserverActive = true;
                const sidebarObserver = new MutationObserver(() => {
                    if (!sidebarObserverActive) return;
                    sidebarObserverActive = false;
                    leftCol.style.height = '100vh';
                    leftCol.style.minHeight = '100vh';
                    leftCol.style.position = 'fixed';
                    if (scrollView) {
                        scrollView.style.height = '100%';
                        scrollView.style.minHeight = '0';
                    }
                    requestAnimationFrame(() => { sidebarObserverActive = true; });
                });
                sidebarObserver.observe(leftCol, { attributes: true, attributeFilter: ['style'] });
            }


            // Close sidebar on click outside (mobile)
            document.addEventListener('click', function(e) {
                if (window.innerWidth <= 991) {
                    const body = document.body;
                    const leftCol = document.querySelector('.col-md-3.left_col');
                    const menuToggle = document.getElementById('menu_toggle');
                    
                    if (body.classList.contains('nav-md')) {
                        // If click is outside sidebar and not on toggle button or its children
                        if (leftCol && !leftCol.contains(e.target) && menuToggle && !menuToggle.contains(e.target)) {
                            menuToggle.click();
                        }
                    }
                }
            });

            // Prevent collapsed sidebar clicks from triggering inline sub-menu slideToggle (which messes up flyout)
            const sidebarMenu = document.getElementById('sidebar-menu');
            if (sidebarMenu) {
                sidebarMenu.addEventListener('click', function(e) {
                    if (document.body.classList.contains('nav-sm')) {
                        const a = e.target.closest('a');
                        if (a && a.nextElementSibling && a.nextElementSibling.classList.contains('child_menu')) {
                            e.preventDefault();
                            e.stopPropagation();
                        }
                    }
                }, true); // Use capture phase to intercept BEFORE Gentelella event handler

                // Reposition flyout submenu when scrolling minimized sidebar
                sidebarMenu.addEventListener('scroll', function() {
                    if (!document.body.classList.contains('nav-sm')) return;
                    const activeHoverLi = sidebarMenu.querySelector('.nav.side-menu > li:hover');
                    if (activeHoverLi) {
                        const menu = activeHoverLi.querySelector('ul.child_menu');
                        if (menu) {
                            const rect = activeHoverLi.getBoundingClientRect();
                            menu.style.top = rect.top + 'px';
                        }
                    }
                });
            }

            // Mobile Menu Toggle Handler
            const menuToggle = document.getElementById('menu_toggle');
            if (menuToggle) {
                menuToggle.addEventListener('click', function(e) {
                    if (window.innerWidth < 992) {
                        e.preventDefault();
                        e.stopPropagation();
                        document.body.classList.toggle('mobile-menu-open');
                    }
                });
            }

            // Close mobile menu when clicking backdrop outside sidebar on mobile
            document.addEventListener('click', function(e) {
                if (window.innerWidth < 992 && document.body.classList.contains('mobile-menu-open')) {
                    const sidebar = document.querySelector('.col-md-3.left_col');
                    const toggle = document.getElementById('menu_toggle');
                    if (sidebar && !sidebar.contains(e.target) && toggle && !toggle.contains(e.target)) {
                        document.body.classList.remove('mobile-menu-open');
                    }
                }
            });

            // Collapsed sidebar flyout positioning to prevent clipping with scrollbar
            document.addEventListener('mouseover', function(e) {
                if (!document.body.classList.contains('nav-sm')) return;
                const li = e.target.closest('body.nav-sm .nav.side-menu > li');
                if (li) {
                    const menu = li.querySelector('ul.child_menu');
                    if (menu) {
                        const rect = li.getBoundingClientRect();
                        menu.style.top = rect.top + 'px';
                    }
                }
            });
        });
    </script>
    <!-- ══ File Viewer Modal ══ -->
    <div class="modal fade" id="fileViewerModal" tabindex="-1" aria-labelledby="fileViewerModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width:92vw; width:92vw; height:90vh; margin:auto;">
            <div class="modal-content" style="height:100%; border:none; border-radius:12px; overflow:hidden;">
                <!-- Header -->
                <div class="modal-header py-2 px-3" style="background:linear-gradient(135deg,#0D2B55,#1A4A8A); border-bottom:2px solid var(--portal-gold); flex-shrink:0;">
                    <div class="d-flex align-items-center gap-2 overflow-hidden">
                        <i class="fas fa-file-alt" style="color:var(--portal-gold); font-size:1rem; flex-shrink:0;"></i>
                        <span id="fileViewerModalLabel" class="fw-semibold text-white text-truncate" style="font-size:0.9rem; max-width:55vw;"></span>
                    </div>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <a id="fileViewerDownload" href="#" target="_blank" class="btn btn-sm px-3 fw-semibold"
                           style="background:var(--portal-gold); color:#0D2B55; border:none; font-size:0.78rem; border-radius:6px;">
                            <i class="fas fa-external-link-alt me-1"></i> Open in Tab
                        </a>
                        <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <!-- Body: iframe/img fills all remaining height -->
                <div class="modal-body p-0" style="flex:1 1 auto; overflow:hidden; display:flex; align-items:center; justify-content:center; background:#121824;">
                    <iframe id="fileViewerFrame"
                            src="about:blank"
                            style="width:100%; height:100%; border:none; display:block;"
                            allowfullscreen>
                    </iframe>
                    <img id="fileViewerImage"
                         src=""
                         style="max-width:100%; max-height:100%; object-fit:contain; display:none;"
                         alt="Image Preview">
                </div>
            </div>
        </div>
    </div>
    <!-- ══ /File Viewer Modal ══ -->

    <!-- Shared toast notifications (window.ARMS.showToast) -->
    <script src="{{ \App\Support\AssetVersion::url('js/toast.js') }}" defer></script>
    <!-- ARMS Portal JS (tour logic + any shared portal JS) -->
    <script src="{{ \App\Support\AssetVersion::url('js/portal.js') }}" defer></script>
    @auth
    <!-- Idle-session warning (self-initialising; reads its config from the partial) -->
    @include('partials.session_timeout')
    <script src="{{ \App\Support\AssetVersion::url('js/session-timeout.js') }}" defer></script>
    @endauth
    @stack('scripts')
</body>
</html>
