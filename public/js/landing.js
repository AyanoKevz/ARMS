(function () {
    'use strict';

    /* ─────────────────────────────────────────────────────────
     * Register plugins – guard against missing ScrollSmoother
     * (cdnjs may not carry the club-tier plugin)
     * ───────────────────────────────────────────────────────── */
    const corePlugins = [ScrollTrigger, ScrollToPlugin];

    if (typeof ScrollSmoother !== 'undefined') {
        corePlugins.push(ScrollSmoother);
    }

    gsap.registerPlugin(...corePlugins);

    /* ─────────────────────────────────────────────────────────
     * ScrollSmoother – with full fallback to native scroll
     * ───────────────────────────────────────────────────────── */
    let smoother = null;

    function restoreNativeScroll() {
        /* Undo the CSS-lock so the page can scroll normally */
        document.documentElement.classList.add('no-smoother');
        document.body.style.overflow = '';

        const wrapper = document.getElementById('smooth-wrapper');
        const content = document.getElementById('smooth-content');

        if (wrapper) {
            wrapper.style.cssText =
                'position:relative;overflow:visible;height:auto;width:100%;';
        }
        if (content) {
            content.style.cssText = 'overflow:visible;width:100%;';
        }
    }

    if (typeof ScrollSmoother !== 'undefined') {
        try {
            smoother = ScrollSmoother.create({
                wrapper:     '#smooth-wrapper',
                content:     '#smooth-content',
                smooth:      2,        /* higher = more lag / silkier */
                effects:     true,       /* enables data-speed / data-lag attrs */
                smoothTouch: 0.1,        /* subtle on mobile */
                normalizeScroll: true,   /* prevent browser-native jank */
            });
        } catch (err) {
            console.warn('[ARMS] ScrollSmoother init failed – native scroll restored.', err);
            restoreNativeScroll();
        }
    } else {
        console.warn('[ARMS] ScrollSmoother not loaded – native scroll restored.');
        restoreNativeScroll();
    }

    /* ─────────────────────────────────────────────────────────
     * 1. NAVBAR — transparent → solid on scroll
     * ───────────────────────────────────────────────────────── */
    const navbar = document.querySelector('.navbar-arms');

    if (navbar) {
        ScrollTrigger.create({
            start:       'top -60',
            onEnter:     () => navbar.classList.add('scrolled'),
            onLeaveBack: () => navbar.classList.remove('scrolled'),
        });
    }

    /* ─────────────────────────────────────────────────────────
     * 2. SMOOTH HASH-LINK SCROLLING
     *    Uses smoother.scrollTo() when active, gsap.to() fallback
     * ───────────────────────────────────────────────────────── */
    document.querySelectorAll('a[href^="#"]').forEach(link => {
        link.addEventListener('click', function (e) {
            const target = document.querySelector(this.getAttribute('href'));
            if (!target) return;
            e.preventDefault();

            const offset = navbar ? navbar.offsetHeight : 0;

            if (smoother) {
                smoother.scrollTo(target, true, 'top ' + offset + 'px');
            } else {
                const top = target.getBoundingClientRect().top + window.scrollY - offset;
                gsap.to(window, { scrollTo: { y: top }, duration: 1.1, ease: 'power3.inOut' });
            }
        });
    });

    /* ─────────────────────────────────────────────────────────
     * 3. HERO — entrance animation (home page only)
     * ───────────────────────────────────────────────────────── */
    if (document.querySelector('.hero-eyebrow')) {
        const heroTl = gsap.timeline({ defaults: { ease: 'power3.out' } });
        heroTl
            .from('.hero-eyebrow',  { opacity: 0, y: 28, duration: .7, delay: .2 })
            .from('.hero-title',    { opacity: 0, y: 40, duration: .8 }, '-=.4')
            .from('.hero-lead',     { opacity: 0, y: 28, duration: .7 }, '-=.5')
            .from('.hero-btns > *', { opacity: 0, y: 22, duration: .6, stagger: .15 }, '-=.4');
    }

    /* ─────────────────────────────────────────────────────────
     * 4. STATS band — count-up feel (home page only)
     * ───────────────────────────────────────────────────────── */
    if (document.querySelector('.stats-band')) {
        gsap.from('.stat-item', {
            scrollTrigger: { trigger: '.stats-band', start: 'top 85%' },
            opacity: 0, y: 30, duration: .6, stagger: .1, ease: 'power2.out',
        });
    }

    /* ─────────────────────────────────────────────────────────
     * 5. PORTAL cards — cascade in (home page only)
     * ───────────────────────────────────────────────────────── */
    if (document.querySelector('#portals')) {
        gsap.from('.portal-card', {
            scrollTrigger: { trigger: '#portals', start: 'top 80%' },
            opacity: 0, y: 50, duration: .75, stagger: .18, ease: 'power3.out',
        });
    }

    /* ─────────────────────────────────────────────────────────
     * 6. CTA band — slide in from sides (home page only)
     * ───────────────────────────────────────────────────────── */
    if (document.querySelector('.cta-band')) {
        gsap.from('.cta-band .col-lg-7', {
            scrollTrigger: { trigger: '.cta-band', start: 'top 80%' },
            opacity: 0, x: -50, duration: .8, ease: 'power3.out',
        });
        gsap.from('.cta-band .col-lg-5', {
            scrollTrigger: { trigger: '.cta-band', start: 'top 80%' },
            opacity: 0, x: 50, duration: .8, ease: 'power3.out',
        });
    }

})();

/* ═══════════════════════════════════════════════════════════
   LOGIN FORM — only activates on /login
═══════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    const loginForm = document.getElementById('loginForm');
    if (!loginForm) return; /* not on login page — bail out */

    /* ── Password toggle ── */
    const toggleBtn  = document.getElementById('toggleLoginPass');
    const toggleIcon = document.getElementById('toggleLoginPassIcon');
    const pwInput    = document.getElementById('login_password');

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function () {
            const isText = pwInput.type === 'text';
            pwInput.type          = isText ? 'password' : 'text';
            toggleIcon.className  = isText ? 'bi bi-eye' : 'bi bi-eye-slash';
        });
    }

    /* ── Bootstrap validation ── */
    loginForm.addEventListener('submit', function (e) {
        if (!this.checkValidity()) {
            e.preventDefault();
            e.stopPropagation();
            this.classList.add('was-validated');
            const first = this.querySelector(':invalid');
            if (first) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); first.focus(); }
            return;
        }

        this.classList.add('was-validated');
        // Let normal submission proceed
        const submitBtn = document.getElementById('loginSubmitBtn');
        const submitText = document.getElementById('loginSubmitText');
        const submitSpinner = document.getElementById('loginSubmitSpinner');
        if (submitBtn) submitBtn.disabled = true;
        if (submitText) submitText.classList.add('d-none');
        if (submitSpinner) submitSpinner.classList.remove('d-none');
    });

})();

/* ═══════════════════════════════════════════════════════════
    REGISTER FORM — only activates on /register
═══════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    const registerForm = document.getElementById('registerForm');
    if (!registerForm) return; /* not on register page — bail out */

    /* Accreditation type IDs that map to Individual */
    const INDIVIDUAL_IDS = [1, 2]; /* 1 = Practitioners, 2 = Consultant */

    const selectType   = document.getElementById('accreditation_type');
    const hiddenPType  = document.getElementById('profile_type');
    const badge        = document.getElementById('profileTypeBadge');
    const formSections = document.getElementById('formSections');
    const indFields    = document.getElementById('individualFields');
    const orgFields    = document.getElementById('organizationFields');

    const IND_REQUIRED = ['first_name', 'last_name', 'sex', 'birthday', 'region_ind', 'city_ind', 'address_ind'];
    const ORG_REQUIRED = ['org_name', 'org_address', 'head_name', 'designation', 'head_sex', 'org_email',
                          'rep_name', 'rep_position', 'rep_sex', 'rep_contact', 'rep_email'];

    function setRequired(ids, state) {
        ids.forEach(id => {
            const el = document.getElementById(id);
            if (el) el.required = state;
        });
    }

    /* ── Accreditation type change → show right section ── */
    selectType.addEventListener('change', function () {
        const val          = parseInt(this.value);
        const isIndividual = INDIVIDUAL_IDS.includes(val);

        hiddenPType.value = isIndividual ? 'Individual' : 'Organization';

        /* badge was removed from the UI — guard against null */
        if (badge) {
            badge.innerHTML = isIndividual
                ? '<span class="profile-type-badge badge-individual"><i class="bi bi-person me-1"></i>Individual</span>'
                : '<span class="profile-type-badge badge-organization"><i class="bi bi-building me-1"></i>Organization</span>';
        }

        formSections.classList.remove('d-none');

        if (isIndividual) {
            indFields.classList.remove('d-none');
            orgFields.classList.add('d-none');
            setRequired(IND_REQUIRED, true);
            setRequired(ORG_REQUIRED, false);
        } else {
            orgFields.classList.remove('d-none');
            indFields.classList.add('d-none');
            setRequired(ORG_REQUIRED, true);
            setRequired(IND_REQUIRED, false);
        }
    });

    /* ── Register password toggle ── */
    const regToggle     = document.getElementById('toggleRegPass');
    const regToggleIcon = document.getElementById('toggleRegPassIcon');
    const regPwInput    = document.getElementById('password');

    if (regToggle) {
        regToggle.addEventListener('click', function () {
            const isText       = regPwInput.type === 'text';
            regPwInput.type    = isText ? 'password' : 'text';
            regToggleIcon.className = isText ? 'bi bi-eye' : 'bi bi-eye-slash';
        });
    }

    /* ── Real-time password strength ── */
    if (regPwInput) {
        regPwInput.addEventListener('input', function () {
            const val = this.value;
            const hasLen = val.length >= 8;
            const hasLetter = /[A-Za-z]/.test(val);
            const hasNumber = /\d/.test(val);
            
            const rLen = document.getElementById('rule-length');
            const rLet = document.getElementById('rule-letter');
            const rNum = document.getElementById('rule-number');
            
            if (rLen) {
                rLen.className = hasLen ? 'text-success' : 'text-secondary';
                rLen.querySelector('i').className = hasLen ? 'bi bi-check-circle-fill me-2' : 'bi bi-circle me-2';
            }
            if (rLet) {
                rLet.className = hasLetter ? 'text-success' : 'text-secondary';
                rLet.querySelector('i').className = hasLetter ? 'bi bi-check-circle-fill me-2' : 'bi bi-circle me-2';
            }
            if (rNum) {
                rNum.className = hasNumber ? 'text-success' : 'text-secondary';
                rNum.querySelector('i').className = hasNumber ? 'bi bi-check-circle-fill me-2' : 'bi bi-circle me-2';
            }
            
            this.setCustomValidity((hasLen && hasLetter && hasNumber) ? '' : 'Password must contain at least 8 characters, including letters and numbers.');
            
            // Re-trigger confirm match
            const mainConf = document.getElementById('password_confirmation');
            if (mainConf && mainConf.value) {
                const matches = mainConf.value === val;
                mainConf.setCustomValidity(matches ? '' : 'Passwords do not match.');
                if (matches) {
                    mainConf.classList.remove('is-invalid');
                    mainConf.classList.add('is-valid');
                } else {
                    mainConf.classList.remove('is-valid');
                    mainConf.classList.add('is-invalid');
                }
            }
        });
    }

    /* ── Register confirm password toggle ── */
    const regConfirmToggle     = document.getElementById('toggleRegPassConfirm');
    const regConfirmToggleIcon = document.getElementById('toggleRegPassConfirmIcon');
    const regPwConfirmInput    = document.getElementById('password_confirmation');

    if (regConfirmToggle) {
        regConfirmToggle.addEventListener('click', function () {
            const isText       = regPwConfirmInput.type === 'text';
            regPwConfirmInput.type    = isText ? 'password' : 'text';
            regConfirmToggleIcon.className = isText ? 'bi bi-eye' : 'bi bi-eye-slash';
        });
    }

    /* ── Real-time confirm-password match ── */
    const pwConfirm = document.getElementById('password_confirmation');
    if (pwConfirm) {
        pwConfirm.addEventListener('input', function () {
            const main = document.getElementById('password');
            if (this.value) {
                const matches = this.value === main.value;
                this.setCustomValidity(matches ? '' : 'Passwords do not match.');
                if (matches) {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                } else {
                    this.classList.remove('is-valid');
                    this.classList.add('is-invalid');
                }
            } else {
                this.setCustomValidity('');
                this.classList.remove('is-invalid', 'is-valid');
            }
        });
    }

    /* ── Live Validation for Telephone, Fax, and Rep Contact ── */
    const telInput = document.getElementById('telephone');
    const faxInput = document.getElementById('fax');
    const repContactInput = document.getElementById('rep_contact');

    function validateLandline(input, typeName) {
        let val = input.value.replace(/[^0-9]/g, '');
        input.value = val;
        
        if (val.length === 10) {
            input.classList.remove('is-invalid');
            input.classList.add('is-valid');
            input.setCustomValidity('');
        } else if (val.length === 0) {
            input.classList.remove('is-invalid', 'is-valid');
            input.setCustomValidity('');
        } else {
            input.classList.remove('is-valid');
            input.classList.add('is-invalid');
            input.setCustomValidity(`Enter a valid 10-digit ${typeName} number`);
        }
    }

    function validateRepContact(input) {
        let val = input.value.replace(/[^\d+]/g, '');
        if (val.startsWith('+')) {
            val = '+' + val.slice(1).replace(/\+/g, '');
        } else {
            val = val.replace(/\+/g, '');
        }
        input.value = val;

        const pattern = /^(09|\+639)\d{9}$/;
        if (val.length === 0) {
            if (input.hasAttribute('required')) {
                input.classList.remove('is-valid');
                input.classList.add('is-invalid');
                input.setCustomValidity('Contact number is required.');
            } else {
                input.classList.remove('is-invalid', 'is-valid');
                input.setCustomValidity('');
            }
        } else {
            if (pattern.test(val)) {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
                input.setCustomValidity('');
            } else {
                input.classList.remove('is-valid');
                input.classList.add('is-invalid');
                input.setCustomValidity('Enter a valid PH mobile number (e.g. 09171234567).');
            }
        }
    }

    if (telInput) {
        telInput.addEventListener('input', function() {
            validateLandline(this, 'telephone');
        });
    }

    if (faxInput) {
        faxInput.addEventListener('input', function() {
            validateLandline(this, 'facsimile');
        });
    }

    if (repContactInput) {
        repContactInput.addEventListener('input', function() {
            validateRepContact(this);
        });
    }

    // ── Fetch submission & Review Step ──
    const submitBtn     = document.getElementById('submitBtn');
    const submitText    = document.getElementById('submitBtnText');
    const submitSpinner = document.getElementById('submitBtnSpinner');
    const emailPanel    = document.getElementById('emailSentPanel');
    const sentToEmail   = document.getElementById('sentToEmail');
    const tryAgainLink  = document.getElementById('tryAgainLink');

    const reviewBtn     = document.getElementById('reviewBtn');
    const backBtn       = document.getElementById('backBtn');
    const reviewSec     = document.getElementById('reviewSection');
    const reviewCont    = document.getElementById('reviewContent');

    function toggleReviewMode(isReview) {
        const allSteps = document.getElementById('allFormSteps');
        if (allSteps) {
            allSteps.classList.toggle('d-none', isReview);
        }
        
        if (reviewSec) reviewSec.classList.toggle('d-none', !isReview);
        if (reviewBtn) reviewBtn.classList.toggle('d-none', isReview);
        if (backBtn) backBtn.classList.toggle('d-none', !isReview);
        if (submitBtn) {
            if(isReview) submitBtn.classList.remove('d-none');
            else submitBtn.classList.add('d-none');
        }
        
        // Scroll to top
        window.scrollTo({top: 0, behavior: 'smooth'});
    }

    if (reviewBtn) {
        reviewBtn.addEventListener('click', function() {
            const privacyCheck = document.getElementById('data_privacy_agreement');
            if (privacyCheck) privacyCheck.required = false;

            const missingBox = document.getElementById('missingFieldsNotice');

            if (!registerForm.checkValidity()) {
                registerForm.classList.add('was-validated');
                if (privacyCheck) privacyCheck.required = true;

                // List every field still to fill in right here, each a link to
                // it (missing-fields.js), rather than scrolling the applicant
                // away to the first one and leaving them to find the rest. The
                // privacy consent belongs to the review step, not this list.
                const listed = window.ARMS && window.ARMS.showMissingFields
                    ? window.ARMS.showMissingFields(registerForm, missingBox, { ignore: '#data_privacy_agreement' })
                    : 0;

                if (listed) {
                    missingBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    return;
                }

                // Without the list: focus the first invalid element, as before.
                const firstInvalid = registerForm.querySelector(':invalid');
                if(firstInvalid) {
                    firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstInvalid.focus();
                }
                return;
            }

            if (privacyCheck) privacyCheck.required = true;
            if (window.ARMS && window.ARMS.hideMissingFields) window.ARMS.hideMissingFields(missingBox);

            // OSH Practitioner reviews the AF-PCN-A1 application form itself,
            // rendered by the server — practitioner-form.js owns that.
            if (window.ARMS && window.ARMS.isPractitionerActive && window.ARMS.isPractitionerActive()) {
                reviewBtn.disabled = true;
                window.ARMS.renderPractitionerReview(reviewCont)
                    .then(function () { toggleReviewMode(true); })
                    .catch(function () {
                        if (window.ARMS.showToast) {
                            window.ARMS.showToast('Your application form could not be prepared. Please try again.', 'error', 6000);
                        }
                    })
                    .finally(function () { reviewBtn.disabled = false; });
                return;
            }

            // Build summary HTML
            let summaryHtml = '<ul class="list-group list-group-flush">';
            const pType = hiddenPType.value;
            const typeText = selectType.options[selectType.selectedIndex].text;
            summaryHtml += `<li class="list-group-item px-0"><strong>Accreditation Type:</strong> ${typeText}</li>`;
            summaryHtml += `<li class="list-group-item px-0"><strong>Email:</strong> ${document.getElementById('email').value} (Email Account)</li>`;
            
            if (pType === 'Organization') {
                summaryHtml += `<li class="list-group-item px-0"><strong>FatPro Name:</strong> ${document.getElementById('org_name').value}</li>`;
                summaryHtml += `<li class="list-group-item px-0"><strong>Address:</strong> ${document.getElementById('org_address').value}</li>`;
                summaryHtml += `<li class="list-group-item px-0"><strong>Head / Director:</strong> ${document.getElementById('head_name').value} (${document.getElementById('designation').value})</li>`;
                summaryHtml += `<li class="list-group-item px-0"><strong>Representative Name and Contact:</strong> ${document.getElementById('rep_name').value} (${document.getElementById('rep_contact').value})</li>`;
            } else {
                const suffix = document.getElementById('suffix').value.trim();
                summaryHtml += `<li class="list-group-item px-0"><strong>Name:</strong> ${document.getElementById('first_name').value} ${document.getElementById('middle_name').value} ${document.getElementById('last_name').value}${suffix ? ', ' + suffix : ''}</li>`;
                summaryHtml += `<li class="list-group-item px-0"><strong>Sex:</strong> ${document.getElementById('sex').value}</li>`;
                summaryHtml += `<li class="list-group-item px-0"><strong>Address:</strong> ${document.getElementById('address_ind').value}, ${document.getElementById('city_ind').value}, ${document.getElementById('region_ind').value}</li>`;
            }
            summaryHtml += '</ul>';

            // Gather instructors from the DOM — organizations only. Practitioner
            // applications keep the instructor container in the DOM but disabled.
            const instructorCardsContainer = pType === 'Organization'
                ? document.getElementById('instructorCardsContainer')
                : null;
            if (instructorCardsContainer) {
                const instructorCards = instructorCardsContainer.querySelectorAll('.instructor-card');
                if (instructorCards.length > 0) {
                    summaryHtml += `<div class="mt-4 pt-3 border-top">`;
                    summaryHtml += `<h5 class="fw-bold text-primary mb-3" style="font-size: 1.1rem;"><i class="bi bi-people-fill me-2"></i>Instructors &amp; Credentials Summary</h5>`;
                    
                    instructorCards.forEach((card, i) => {
                        const firstName = card.querySelector('input[name$="[first_name]"]')?.value || '';
                        const middleName = card.querySelector('input[name$="[middle_name]"]')?.value || '';
                        const lastName = card.querySelector('input[name$="[last_name]"]')?.value || '';
                        const fullName = `${firstName} ${middleName} ${lastName}`.trim().replace(/\s+/g, ' ');
                        
                        // Service Agreement
                        const saInput = card.querySelector('input[name$="[service_agreement]"]');
                        const saFileName = saInput && saInput.files && saInput.files.length > 0 ? saInput.files[0].name : '';

                        // CV / Resume
                        const cvInput = card.querySelector('input[name$="[cv]"]');
                        const cvFileName = cvInput && cvInput.files && cvInput.files.length > 0 ? cvInput.files[0].name : '';

                        summaryHtml += `<div class="instructor-summary-card mb-3 p-3 border rounded bg-white shadow-sm" style="border-left: 4px solid #0b3d91 !important;">`;
                        summaryHtml += `<div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">`;
                        summaryHtml += `<span class="fw-bold text-dark" style="font-size: 0.95rem;"><i class="bi bi-person-badge-fill text-primary me-2"></i>Instructor #${i + 1}: ${fullName}</span>`;
                        
                        if (saFileName) {
                            summaryHtml += `<span class="badge bg-success-subtle text-success border border-success-subtle py-1 px-2" style="font-size: 0.75rem;"><i class="bi bi-file-earmark-check-fill me-1"></i>Agreement Attached</span>`;
                        } else {
                            summaryHtml += `<span class="badge bg-danger-subtle text-danger border border-danger-subtle py-1 px-2" style="font-size: 0.75rem;"><i class="bi bi-file-earmark-x-fill me-1"></i>No Agreement</span>`;
                        }
                        summaryHtml += `</div>`;
                        
                        if (saFileName) {
                            summaryHtml += `<div class="mb-1 small text-muted"><i class="bi bi-paperclip me-1"></i>Service Agreement PDF: <strong>${saFileName}</strong></div>`;
                        }

                        if (cvFileName) {
                            summaryHtml += `<div class="mb-3 small text-muted"><i class="bi bi-paperclip me-1"></i>CV / Resume PDF: <strong>${cvFileName}</strong></div>`;
                        } else {
                            summaryHtml += `<div class="mb-3 small text-danger"><i class="bi bi-exclamation-triangle me-1"></i>No CV / Resume attached</div>`;
                        }

                        // Grid for credentials
                        summaryHtml += `<div class="row g-2">`;
                        let hasCreds = false;
                        
                        ['EMS', 'TM1', 'NTTC'].forEach(type => {
                            const number = card.querySelector(`input[name$="[credentials][${type}][number]"]`)?.value || '';
                            const issuedDate = card.querySelector(`input[name$="[credentials][${type}][issued_date]"]`)?.value || '';
                            const validityDate = card.querySelector(`input[name$="[credentials][${type}][validity_date]"]`)?.value || '';
                            const pdfInput = card.querySelector(`input[name$="[credentials][${type}][pdf]`);
                            const pdfName = pdfInput && pdfInput.files && pdfInput.files.length > 0 ? pdfInput.files[0].name : '';

                            if (number || issuedDate || validityDate || pdfName) {
                                hasCreds = true;
                                summaryHtml += `<div class="col-md-6">`;
                                summaryHtml += `<div class="card h-100 border-0 shadow-none bg-light p-2 rounded-2" style="border-left: 3px solid #6c757d !important;">`;
                                summaryHtml += `<div class="fw-bold mb-1 text-dark" style="font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.03em;">${type === 'EMS' ? 'TESDA EMS NC II/III' : type === 'TM1' ? 'TESDA TM1' : 'TESDA NTTC'}</div>`;
                                
                                summaryHtml += `<table class="table table-sm table-borderless mb-0" style="font-size: 0.78rem; line-height: 1.3; background: transparent;">`;
                                if (number) {
                                    summaryHtml += `<tr><td class="text-muted p-0 py-0.5" style="width: 40%; background: transparent;">Number:</td><td class="fw-semibold text-dark p-0 py-0.5" style="background: transparent;">${number}</td></tr>`;
                                }
                                if (issuedDate) {
                                    summaryHtml += `<tr><td class="text-muted p-0 py-0.5" style="width: 40%; background: transparent;">Issued:</td><td class="text-dark p-0 py-0.5" style="background: transparent;">${issuedDate}</td></tr>`;
                                }
                                if (validityDate) {
                                    summaryHtml += `<tr><td class="text-muted p-0 py-0.5" style="width: 40%; background: transparent;">Validity:</td><td class="text-dark p-0 py-0.5" style="background: transparent;">${validityDate}</td></tr>`;
                                }
                                if (pdfName) {
                                    summaryHtml += `<tr><td class="text-muted p-0 py-0.5" style="width: 40%; background: transparent;">PDF:</td><td class="text-primary fw-semibold p-0 py-0.5 text-truncate" style="max-width: 150px; background: transparent;" title="${pdfName}"><i class="bi bi-file-pdf me-1"></i>${pdfName}</td></tr>`;
                                }
                                summaryHtml += `</table>`;
                                summaryHtml += `</div>`;
                                summaryHtml += `</div>`;
                            }
                        });
                        
                        if (!hasCreds) {
                            summaryHtml += `<div class="col-12"><div class="text-muted small italic p-2 bg-light rounded border text-center">No credential details added.</div></div>`;
                        }
                        
                        summaryHtml += `</div>`; // end row g-2
                        summaryHtml += `</div>`; // end instructor-summary-card
                    });
                    summaryHtml += `</div>`;
                }
            }

            summaryHtml += '<p class="mt-3 text-muted" style="font-size:0.8rem;">Note: The uploaded PDF documents will be included in your final submission.</p>';
            
            if (reviewCont) reviewCont.innerHTML = summaryHtml;
            toggleReviewMode(true);
        });
    }

    if (backBtn) {
        backBtn.addEventListener('click', function() {
            toggleReviewMode(false);
        });
    }

    if (tryAgainLink) {
        tryAgainLink.addEventListener('click', function(e) {
            e.preventDefault();
            emailPanel.classList.add('d-none');
            registerForm.classList.remove('d-none');
            toggleReviewMode(false);
            submitBtn.disabled = false;
        });
    }

    function showTopAlert(message, type) {
        const alertEl  = document.getElementById('dynamicAlert');
        const alertMsg = document.getElementById('dynamicAlertMessage');
        if (!alertEl || !alertMsg) return;

        alertEl.className = `alert alert-${type} alert-dismissible fade show shadow`;
        alertMsg.innerHTML = message;
        alertEl.classList.remove('d-none');

        // Scroll to alert — use GSAP to avoid conflict with ScrollSmoother
        try {
            const top = alertEl.getBoundingClientRect().top + window.scrollY - 80;
            if (typeof gsap !== 'undefined') {
                gsap.to(window, { scrollTo: { y: top }, duration: 0.6, ease: 'power2.out' });
            } else {
                alertEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        } catch (scrollErr) { /* silent – scroll is non-critical */ }

        // Auto hide after 6 seconds
        setTimeout(() => { alertEl.classList.add('d-none'); }, 6000);
    }

    /* Toasts live in js/toast.js (window.ARMS.showToast), shared with the portal. */
    function showToast(message, type, duration) {
        if (window.ARMS && window.ARMS.showToast) {
            window.ARMS.showToast(message, type, duration);
        } else {
            // toast.js failed to load — fall back rather than losing the message.
            showTopAlert(message, type);
        }
    }

    const fieldMap = {
        accreditation_type_id: 'accreditation_type',
        email: 'email',
        password: 'password',
        password_confirmation: 'password_confirmation',
        org_name: 'org_name',
        org_address: 'org_address',
        head_name: 'head_name',
        designation: 'designation',
        telephone: 'telephone',
        fax: 'fax',
        org_email: 'org_email',
        rep_full_name: 'rep_name',
        rep_position: 'rep_position',
        rep_contact_number: 'rep_contact',
        rep_email: 'rep_email',
        first_name: 'first_name',
        middle_name: 'middle_name',
        last_name: 'last_name',
        suffix: 'suffix',
        sex: 'sex',
        birthday: 'birthday',
        region: 'region_ind',
        city: 'city_ind',
        address: 'address_ind',
    };

    function renderFieldErrors(errors) {
        let errorMessages = [];
        
        Object.entries(errors).forEach(([field, messages]) => {
            const inputId = fieldMap[field] || field;
            const input   = document.getElementById(inputId);
            
            if (input) {
                input.classList.add('is-invalid');
                const fb = input.closest('.col-12, .col-md-4, .col-md-6, .input-group')?.querySelector('.invalid-feedback') || 
                           input.parentElement?.querySelector('.invalid-feedback');
                if (fb) fb.textContent = messages[0];
                
                // Get human readable field label
                const labelEl = input.closest('.col-12, .col-md-4, .col-md-6')?.querySelector('label.form-label');
                const labelText = labelEl ? labelEl.textContent.replace('*', '').trim() : field;
                errorMessages.push(`<strong>${labelText}</strong>: ${messages[0]}`);
            } else {
                // Handle nested validation keys like instructors.0.first_name
                let niceField = field;
                const instMatch = field.match(/^instructors\.(\d+)\.(.+)$/);
                if (field === 'cf-turnstile-response') {
                    niceField = 'Security check';
                } else if (instMatch) {
                    const index = parseInt(instMatch[1]) + 1;
                    let subField = instMatch[2].replace(/\./g, ' ').replace(/_/g, ' ');
                    // Capitalize subfield words
                    subField = subField.split(' ').map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
                    niceField = `Instructor #${index} - ${subField}`;
                } else {
                    niceField = field.replace(/_/g, ' ').split(' ').map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
                }
                errorMessages.push(`<strong>${niceField}</strong>: ${messages[0]}`);
            }
        });

        if (errorMessages.length > 0) {
            let alertHtml = '<div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Please correct the following errors:</div>';
            alertHtml += '<ul class="mb-0 ps-3 mt-1 text-start">';
            errorMessages.forEach(msg => {
                alertHtml += `<li>${msg}</li>`;
            });
            alertHtml += '</ul>';
            showTopAlert(alertHtml, 'danger');
        }
    }

    function clearAllFieldErrors() {
        registerForm.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    }

    /** The "Verify you are human" token, once Cloudflare's check has passed. */
    function securityToken() {
        const field = registerForm.querySelector('[name="cf-turnstile-response"]');
        return field ? field.value : '';
    }

    /** Runs the check again, for a new token. One widget on this page. */
    function resetSecurityCheck() {
        if (!window.turnstile || !registerForm.querySelector('.cf-turnstile')) return;
        try {
            window.turnstile.reset();
        } catch (e) {
            console.warn('[ARMS] Could not reset the security check:', e);
        }
    }

    /**
     * POST a FormData with upload-progress reporting.
     *
     * XMLHttpRequest rather than fetch() purely for xhr.upload.onprogress —
     * fetch exposes no upload progress, and these submissions are large enough
     * that silence reads as a hang. Resolves for any HTTP status (the caller
     * inspects .status); rejects only on a genuine transport failure, matching
     * how the fetch version behaved.
     */
    function postFormWithProgress(url, formData, onProgress) {
        return new Promise(function (resolve, reject) {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', url, true);
            xhr.setRequestHeader('Accept', 'application/json');

            const csrf = document.querySelector('meta[name="csrf-token"]');
            if (csrf && csrf.content) {
                xhr.setRequestHeader('X-CSRF-TOKEN', csrf.content);
            }

            xhr.upload.addEventListener('progress', function (e) {
                // Not computable on some proxies; the card then just stays at 0%
                // rather than reporting a bogus figure.
                if (e.lengthComputable) onProgress(e.loaded, e.total);
            });

            xhr.addEventListener('load', function () {
                resolve({
                    ok: xhr.status >= 200 && xhr.status < 300,
                    status: xhr.status,
                    statusText: xhr.statusText,
                    text: xhr.responseText
                });
            });
            xhr.addEventListener('error',   function () { reject(new Error('Network error during upload')); });
            xhr.addEventListener('abort',   function () { reject(new Error('Upload aborted')); });
            xhr.addEventListener('timeout', function () { reject(new Error('Upload timed out')); });

            xhr.send(formData);
        });
    }

    /* ── File validation (PDF & 15MB) ── */
    function validateFile(input) {
        const files = input.files;
        if (!files || files.length === 0) return true;

        const file = files[0];
        // Server-published ceiling: the lower of the app's 15 MB rule and PHP's
        // upload_max_filesize, so the browser can never accept a file PHP rejects.
        const maxSize = (window.ARMS && window.ARMS.limits && window.ARMS.limits.maxFileBytes)
            || (15 * 1024 * 1024);
        const maxSizeMB = (maxSize / (1024 * 1024)).toFixed(0);
        // PDF everywhere except the practitioner's 2x2 ID photo, which opts into
        // image types with data-allowed-ext.
        const allowedExt = (input.dataset.allowedExt || 'pdf')
            .split(',').map(ext => ext.trim().toLowerCase()).filter(Boolean);
        const fileName = file.name;
        const fileExt = fileName.split('.').pop().toLowerCase();

        input.classList.remove('is-invalid');
        const fb = input.closest('.col-12, .col-md-4, .col-md-6, .input-group')?.querySelector('.invalid-feedback') || 
                    input.parentElement?.querySelector('.invalid-feedback');

        // Robust way to find the label text regardless of nesting
        const titleLabel = input.closest('.col-12, .col-md-4, .col-md-6')?.querySelector('label.form-label');
        const fieldName = titleLabel ? titleLabel.textContent.replace('*', '').trim() : 'File';

        if (!allowedExt.includes(fileExt)) {
            const allowedLabel = allowedExt.join(' / ').toUpperCase();
            input.classList.add('is-invalid');
            if (fb) fb.textContent = `Invalid file format. Please upload ${allowedLabel} only.`;
            showToast(`Field <strong>${fieldName}</strong>: only ${allowedLabel} files are allowed.`, 'warning');
            return false;
        }

        if (file.size > maxSize) {
            const fileMB = (file.size / (1024 * 1024)).toFixed(1);
            input.classList.add('is-invalid');
            if (fb) fb.textContent = `File is too large (${fileMB} MB). Maximum size is ${maxSizeMB} MB.`;
            showToast(`Field <strong>${fieldName}</strong>: file is ${fileMB} MB, over the ${maxSizeMB} MB per-file limit.`, 'warning');
            return false;
        }

        return true;
    }

    // Attach immediate validation to all file inputs
    registerForm.querySelectorAll('input[type="file"]').forEach(input => {
        input.addEventListener('change', function () {
            // Update file name display for custom file input
            const nameSpan = this.parentElement.querySelector('.file-name-text');
            const fileBtn = this.parentElement.querySelector('.custom-file-btn');
            
            if (nameSpan && fileBtn) {
                if (this.files && this.files.length > 0) {
                    nameSpan.textContent = this.files[0].name;
                    nameSpan.classList.remove('text-muted');
                    nameSpan.classList.add('text-primary', 'fw-semibold');
                    fileBtn.classList.remove('btn-outline-primary');
                    fileBtn.classList.add('btn-primary', 'text-white');
                } else {
                    nameSpan.textContent = 'No file chosen';
                    nameSpan.classList.add('text-muted');
                    nameSpan.classList.remove('text-primary', 'fw-semibold');
                    fileBtn.classList.add('btn-outline-primary');
                    fileBtn.classList.remove('btn-primary', 'text-white');
                }
            }
            validateFile(this);
        });
    });

    registerForm.addEventListener('submit', async function(e) {
        e.preventDefault();

        // ── Client-side Bootstrap validation ──
        if (!this.checkValidity()) {
            this.classList.add('was-validated');
            
            const firstInvalid = this.querySelector(':invalid');
            if (firstInvalid && firstInvalid.id === 'data_privacy_agreement') {
                showTopAlert('Please agree to the Data Privacy Act by checking the box below.', 'warning');
            } else if (firstInvalid) {
                showTopAlert('Some fields are missing or invalid. Please click "Edit Details" and check your inputs.', 'danger');
            }
            return;
        }

        // ── Client-side File validation ──
        let filesValid = true;
        let totalUploadBytes = 0;
        const fileInputs = this.querySelectorAll('input[type="file"]');
        for (const input of fileInputs) {
            if (!validateFile(input)) {
                // Deliberately no scrollIntoView/focus here: validateFile already
                // marks the field and raises a bottom-right toast, and yanking a
                // very long form to another step loses the applicant's place.
                // Unfold the section though — a marked field inside a collapsed
                // document group or instructor card is invisible feedback.
                if (window.ARMS && window.ARMS.expandSection) {
                    window.ARMS.expandSection(input);
                }
                filesValid = false;
                break;
            }
            if (input.files) {
                for (let i = 0; i < input.files.length; i++) {
                    totalUploadBytes += input.files[i].size;
                }
            }
        }
        if (!filesValid) return;

        // Total payload guard. The ceiling comes from the server's own post_max_size
        // (published as a meta tag) rather than a hardcoded number — a client limit
        // set ABOVE post_max_size is worse than none, because PHP then discards the
        // whole request body and the applicant gets a blank error after a long upload.
        const limits = (window.ARMS && window.ARMS.limits) || {};
        const maxTotalUploadBytes = limits.maxTotalUploadBytes || (6 * 1024 * 1024);

        if (totalUploadBytes > maxTotalUploadBytes) {
            const sizeMB = (totalUploadBytes / (1024 * 1024)).toFixed(1);
            const limitMB = (maxTotalUploadBytes / (1024 * 1024)).toFixed(1);
            showToast(
                `Your uploads total <strong>${sizeMB} MB</strong>, over the ${limitMB} MB limit for one submission. ` +
                `Please compress your PDFs or submit fewer files at a time.`,
                'danger',
                10000
            );
            return;
        }

        // PHP silently discards files past max_file_uploads, which would look like
        // "required document missing" rather than a size problem.
        const fileCount = Array.from(fileInputs)
            .reduce((n, input) => n + (input.files ? input.files.length : 0), 0);

        if (limits.maxFileCount && fileCount > limits.maxFileCount) {
            showToast(
                `You are uploading <strong>${fileCount} files</strong>, above the ${limits.maxFileCount} the server accepts in one submission. ` +
                `Please reduce the number of instructors or documents submitted at once.`,
                'danger',
                10000
            );
            return;
        }

        // Cloudflare's "Verify you are human" check (partials/turnstile): its
        // token arrives in the form a moment after the check passes.
        if (registerForm.querySelector('.cf-turnstile') && !securityToken()) {
            showTopAlert('Please wait for the "Verify you are human" check to finish, then submit again.', 'warning');
            return;
        }

        const alertEl = document.getElementById('dynamicAlert');
        if (alertEl) alertEl.classList.add('d-none');
        clearAllFieldErrors();

        // Use outer-scope variables (declared at lines ~298-303)
        if (submitBtn) submitBtn.disabled = true;
        if (submitText) submitText.classList.add('d-none');
        if (submitSpinner) submitSpinner.classList.remove('d-none');

        // Resolve action URL & prevent Mixed Content (HTTP vs HTTPS mismatch)
        let targetAction = this.getAttribute('action') || this.action || window.location.href;
        if (window.location.protocol === 'https:' && targetAction.startsWith('http:')) {
            targetAction = targetAction.replace(/^http:/, 'https:');
        }

        // A submission can run to hundreds of megabytes of PDFs. fetch() reports no
        // upload progress at all, so the applicant saw only a spinner and could not
        // tell a slow upload from a hung one — hence duplicate submissions.
        let uploadProgress = (window.ARMS && window.ARMS.showUploadProgress)
            ? window.ARMS.showUploadProgress('Uploading your documents…')
            : null;

        let submitted = false;

        try {
            const formData = new FormData(this);
            const response = await postFormWithProgress(targetAction, formData, function (loaded, total) {
                if (uploadProgress) uploadProgress.update(loaded, total);
            });

            // Bytes are all sent; the server is now writing files and rows, which
            // reports nothing back until it answers.
            if (uploadProgress) uploadProgress.processing();

            // ── Parse JSON separately ──────────────────────────────────────────────
            // If the server returns an HTML error page (PHP exception, timeout, etc.)
            // parsing will throw. We catch it here so the outer catch block
            // (which shows "Connection error") is reserved for real network failures.
            let data;
            try {
                data = JSON.parse(response.text);
            } catch (jsonErr) {
                console.error('[ARMS] Server returned non-JSON. HTTP', response.status, response.statusText);
                if (uploadProgress) uploadProgress.fail(`Server error (${response.status}).`);
                showTopAlert(`Server error (${response.status}). Please try again or contact support.`, 'danger');
                return; // finally still runs to re-enable the button
            }

            if (response.ok && data.status === 'pending') {
                // ── SUCCESS: hide form, show email-sent panel ──────────────────────
                submitted = true;
                if (sentToEmail) sentToEmail.textContent = data.email;
                this.classList.add('d-none');
                if (emailPanel) emailPanel.classList.remove('d-none');
                showTopAlert('Submitted! A verification link has been sent to your email.', 'success');

            } else if (response.status === 422 && data.errors) {
                renderFieldErrors(data.errors);
                this.classList.add('was-validated');
                toggleReviewMode(false);
            } else {
                showTopAlert(data.message || 'An unexpected error occurred. Please try again.', 'danger');
            }

        } catch (err) {
            // Only reaches here on a true network failure (no internet, server down, CORS, scheme mismatch)
            console.error('[ARMS] Upload/network error:', err);
            let userMsg = 'Connection error. Please check your internet connection and try again.';
            if (window.location.protocol === 'https:' && (this.action || '').startsWith('http:')) {
                userMsg = 'Security/protocol mismatch detected (HTTP vs HTTPS). Please reload the page or contact support.';
            }
            if (uploadProgress) uploadProgress.fail('Connection lost during upload.');
            showTopAlert(userMsg, 'danger');
        } finally {
            // done() is a no-op after fail(), which keeps its own message on screen
            // for a few seconds rather than having it wiped by this cleanup.
            if (uploadProgress) uploadProgress.done();
            if (window.hidePreloader) window.hidePreloader();
            // A token works once: any answer but success needs a fresh check.
            if (!submitted) resetSecurityCheck();
            if (submitBtn) submitBtn.disabled = false;
            if (submitText) submitText.classList.remove('d-none');
            if (submitSpinner) submitSpinner.classList.add('d-none');
        }
    });

    // Shared with the instructor-card IIFE below, which clones cards after this
    // block has already wired up the file inputs it can see.
    // NOTE: do not assign window.ARMS.showToast here — the local showToast is a
    // wrapper that delegates to it, so overwriting it would recurse forever.
    // The real implementation is installed by js/toast.js.
    window.ARMS = window.ARMS || {};
    window.ARMS.validateFile = validateFile;

})();

/* ═══════════════════════════════════════════════════════════
   INSTRUCTOR CARD MANAGER — only activates on /register
   (requires #instructorCardsContainer to be present)
═══════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    const container = document.getElementById('instructorCardsContainer');
    if (!container) return; /* not on register page — bail out */

    const template = document.getElementById('instructorTemplate');
    const addBtn   = document.getElementById('addInstructorBtn');
    let   cardCount = 0;

    /**
     * Replace every __IDX__ placeholder in an element's
     * name, id, and for attributes with the real numeric index.
     */
    function reindexElement(el, idx) {
        ['name', 'id', 'for'].forEach(attr => {
            if (el.hasAttribute(attr)) {
                el.setAttribute(attr, el.getAttribute(attr).replace(/__IDX__/g, idx));
            }
        });
        el.querySelectorAll('[name],[id],[for]').forEach(child => {
            ['name', 'id', 'for'].forEach(attr => {
                if (child.hasAttribute(attr)) {
                    child.setAttribute(attr, child.getAttribute(attr).replace(/__IDX__/g, idx));
                }
            });
        });
    }

    /** Relabel all visible cards (Instructor #1, #2, …) and toggle Remove btn */
    function relabelCards() {
        const cards = container.querySelectorAll('.instructor-card');
        cards.forEach((card, i) => {
            card.querySelector('.instructor-label').textContent = 'Instructor #' + (i + 1);
            const removeBtn = card.querySelector('.remove-instructor-btn');
            if (cards.length > 1) {
                removeBtn.classList.remove('d-none');
            } else {
                removeBtn.classList.add('d-none');
            }
        });
    }

    /** Wire file inputs inside a card to show the chosen filename */
    function bindFileInputs(card) {
        card.querySelectorAll('.real-file-input').forEach(input => {
            input.addEventListener('change', function () {
                const wrapper  = this.closest('.file-upload-wrapper');
                if (!wrapper) return;
                const nameSpan = wrapper.querySelector('.file-name-text');
                const fileBtn  = wrapper.querySelector('.custom-file-btn');

                // Instructor cards are cloned after the page-load pass that wires
                // validateFile onto file inputs, so without this call their service
                // agreements and credentials were the only uploads with no PDF/size
                // check until submit time.
                const validate = window.ARMS && window.ARMS.validateFile;
                if (this.files && this.files.length > 0 && validate && !validate(this)) {
                    this.value = '';
                    if (nameSpan) {
                        nameSpan.textContent = 'No file chosen';
                        nameSpan.classList.add('text-muted');
                        nameSpan.classList.remove('text-primary', 'fw-semibold');
                    }
                    if (fileBtn) {
                        fileBtn.classList.add('btn-outline-primary');
                        fileBtn.classList.remove('btn-primary', 'text-white');
                    }
                    return;
                }

                if (this.files && this.files.length > 0) {
                    if (nameSpan) {
                        nameSpan.textContent = this.files[0].name;
                        nameSpan.classList.remove('text-muted');
                        nameSpan.classList.add('text-primary', 'fw-semibold');
                    }
                    if (fileBtn) {
                        fileBtn.classList.remove('btn-outline-primary');
                        fileBtn.classList.add('btn-primary', 'text-white');
                    }
                } else {
                    if (nameSpan) {
                        nameSpan.textContent = 'No file chosen';
                        nameSpan.classList.add('text-muted');
                        nameSpan.classList.remove('text-primary', 'fw-semibold');
                    }
                    if (fileBtn) {
                        fileBtn.classList.add('btn-outline-primary');
                        fileBtn.classList.remove('btn-primary', 'text-white');
                    }
                }
            });
        });
    }

    /** Clone the hidden template and append a new instructor card */
    function addCard() {
        const idx   = cardCount++;
        const sourceNode = template.content ? template.content : template;
        const clone = sourceNode.querySelector('.instructor-card').cloneNode(true);

        reindexElement(clone, idx);

        clone.querySelector('.remove-instructor-btn').addEventListener('click', function () {
            clone.remove();
            relabelCards();
        });

        bindFileInputs(clone);

        // Animate in
        clone.style.opacity    = '0';
        clone.style.transform  = 'translateY(-8px)';
        clone.style.transition = 'opacity .25s ease, transform .25s ease';
        container.appendChild(clone);
        requestAnimationFrame(() => {
            clone.style.opacity   = '1';
            clone.style.transform = 'translateY(0)';
        });

        relabelCards();
    }

    // Initialise with one card and wire the Add button
    addCard();
    addBtn.addEventListener('click', addCard);
})();

/* ═══════════════════════════════════════════════════════════
   COLLAPSIBLE SECTIONS — only activates on /register

   The registration form shows six document groups and every
   instructor card fully expanded at once, which is a very long
   scroll. Each group and each instructor card gets a chevron at
   the top right that folds its body away, plus an "n/m" badge so
   a folded section still says how many of its files are attached.

   Built here rather than with Bootstrap's collapse component
   because instructor cards are cloned from a template with
   __IDX__ placeholders — data-bs-target needs unique ids per
   card, which the clone would have to rewrite on every add.
═══════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    const registerForm = document.getElementById('registerForm');
    if (!registerForm) return; /* not on the register page — bail out */

    const SECTION_SELECTOR = '.doc-type-section, .instructor-card';

    function setExpanded(section, expanded) {
        const body   = section._armsBody;
        const toggle = section._armsToggle;
        if (!body || !toggle) return;

        body.classList.toggle('d-none', !expanded);
        toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        toggle.setAttribute('aria-label', (expanded ? 'Collapse ' : 'Expand ') + (section._armsTitle || 'section'));
        toggle.querySelector('i').className = 'bi ' + (expanded ? 'bi-chevron-up' : 'bi-chevron-down');
    }

    function isExpanded(section) {
        return !!section._armsBody && !section._armsBody.classList.contains('d-none');
    }

    /** "3/7" attachment counter, so a folded section still reports progress. */
    function updateCount(section) {
        const badge = section._armsToggle && section._armsToggle.querySelector('.arms-collapse-count');
        if (!badge) return;

        // Conditionally shown uploads (Articles of Incorporation, which only
        // applies to SEC registrations) sit in a [hidden] container. Counting
        // them would leave the badge permanently short of its own total.
        const inputs = Array.from(section._armsBody.querySelectorAll('input[type="file"]'))
            .filter(input => !input.closest('[hidden]'));
        if (!inputs.length) {
            badge.textContent = '';
            return;
        }

        let filled = 0;
        inputs.forEach(input => {
            if (input.files && input.files.length > 0) filled++;
        });

        badge.textContent = filled + '/' + inputs.length;
        const done = filled === inputs.length;
        badge.style.background = done ? '#d1e7dd' : '#eef2f9';
        badge.style.color      = done ? '#0a3622' : '#0b3d91';
    }

    function buildToggle() {
        const btn = document.createElement('button');
        // type=button matters: a bare <button> inside a form submits it.
        btn.type = 'button';
        btn.className = 'btn btn-sm p-0 ms-2 d-flex align-items-center gap-2 arms-collapse-toggle';
        btn.style.cssText = 'background:transparent;border:0;color:#0b3d91;line-height:1';
        btn.innerHTML =
            '<span class="arms-collapse-count badge rounded-pill" style="font-weight:600;font-size:.7rem;"></span>' +
            '<i class="bi bi-chevron-up"></i>';
        return btn;
    }

    /**
     * Move everything after the header into a wrapper we can hide, and put a
     * toggle in the header. Document groups have a bare <h6>, so they need a
     * flex row built around it; instructor cards already have one holding the
     * title and the Remove button.
     */
    function makeCollapsible(section) {
        if (section.dataset.armsCollapsible === 'true') return;

        let headerRow = section.querySelector(':scope > .d-flex');

        if (!headerRow) {
            const heading = section.querySelector(':scope > h6');
            if (!heading) return;

            headerRow = document.createElement('div');
            headerRow.className = 'd-flex align-items-center justify-content-between mb-3';
            section.insertBefore(headerRow, heading);
            headerRow.appendChild(heading);
            heading.classList.remove('mb-3');
            heading.classList.add('mb-0');
        }

        section.dataset.armsCollapsible = 'true';
        section._armsTitle = (headerRow.textContent || '').trim();

        const body = document.createElement('div');
        body.className = 'arms-collapse-body';

        let node = headerRow.nextSibling;
        while (node) {
            const next = node.nextSibling;
            body.appendChild(node);
            node = next;
        }
        section.appendChild(body);

        const toggle = buildToggle();
        headerRow.appendChild(toggle);

        section._armsBody   = body;
        section._armsToggle = toggle;

        headerRow.style.cursor = 'pointer';
        headerRow.addEventListener('click', function (e) {
            // Remove is a real action, not a header click.
            if (e.target.closest('.remove-instructor-btn')) return;
            setExpanded(section, !isExpanded(section));
        });

        setExpanded(section, true);
        updateCount(section);
    }

    // ── Document groups: leave the first open so the step still reads as a form
    document.querySelectorAll('.doc-type-section').forEach((section, index) => {
        makeCollapsible(section);
        if (index > 0) setExpanded(section, false);
    });

    // ── Instructor cards. The card manager IIFE above already added the first
    //    one by the time this runs, so wire up what exists, then watch for adds.
    const instructorContainer = document.getElementById('instructorCardsContainer');

    if (instructorContainer) {
        instructorContainer.querySelectorAll('.instructor-card').forEach(makeCollapsible);

        new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (node.nodeType !== 1 || !node.classList.contains('instructor-card')) return;

                    // Adding an instructor folds the previous ones away — filling
                    // in the newest card is the only reason to add one.
                    instructorContainer.querySelectorAll('.instructor-card').forEach(function (card) {
                        if (card !== node) setExpanded(card, false);
                    });

                    makeCollapsible(node);
                });
            });
        }).observe(instructorContainer, { childList: true });
    }

    // Keep the "n/m" badges honest as files are chosen or cleared, and as
    // conditional uploads are shown or hidden by the registering-authority
    // selector.
    registerForm.addEventListener('change', function (e) {
        if (!e.target.matches('input[type="file"], select')) return;
        const section = e.target.closest(SECTION_SELECTOR);
        if (section) updateCount(section);
    });

    /**
     * A required input inside a collapsed section is display:none, and the
     * browser refuses to focus it — checkValidity() would block submission
     * with nothing on screen to explain why. The invalid event fires in the
     * capture phase before that focus attempt, so unfolding here keeps the
     * offending field reachable.
     */
    registerForm.addEventListener('invalid', function (e) {
        const section = e.target.closest(SECTION_SELECTOR);
        if (section) setExpanded(section, true);
    }, true);

    // Same idea for our own PDF/size checks, which the browser knows nothing about.
    window.ARMS = window.ARMS || {};
    window.ARMS.expandSection = function (el) {
        const section = el && el.closest ? el.closest(SECTION_SELECTOR) : null;
        if (section) setExpanded(section, true);
    };

})();

/* ═══════════════════════════════════════════════════════════
   BUSINESS REGISTRATION AUTHORITY — only activates on /register

   Articles of Incorporation exist only for SEC-registered
   entities, so a DTI or CDA applicant has nothing to upload
   there. The container stays hidden and its input un-required
   until SEC is picked; anything already attached is cleared on
   the way out so a hidden field can never smuggle a file into
   the submission.
═══════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    const select    = document.getElementById('doc_LEGAL_02_TYPE');
    const container = document.getElementById('legal03Container');
    if (!select || !container) return; /* not on the register page */

    const input = document.getElementById('doc_LEGAL_03');

    function sync() {
        const needsArticles = select.value === 'SEC';
        container.hidden = !needsArticles;
        if (!input) return;

        input.required = needsArticles;

        if (!needsArticles && input.value) {
            input.value = '';
            input.classList.remove('is-invalid');
            const wrapper  = input.closest('.file-upload-wrapper');
            const nameSpan = wrapper && wrapper.querySelector('.file-name-text');
            const fileBtn  = wrapper && wrapper.querySelector('.custom-file-btn');
            if (nameSpan) {
                nameSpan.textContent = 'No file chosen';
                nameSpan.classList.add('text-muted');
                nameSpan.classList.remove('text-primary', 'fw-semibold');
            }
            if (fileBtn) {
                fileBtn.classList.add('btn-outline-primary');
                fileBtn.classList.remove('btn-primary', 'text-white');
            }
        }
    }

    select.addEventListener('change', sync);
    sync();
})();
