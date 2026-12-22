/* ═══════════════════════════════════════════════════════════════════════════
   PRACTITIONER PORTAL — Renewal of Accreditation
   (resources/views/applicant/practitioner/renewal.blade.php and, once
   submitted, renewal_status.blade.php)

   The form:
     • Items 6 – 7 of the checklist (Certificate of Employment, Duties and
       Responsibilities): shown, enabled and required only while "change of
       employer or position" is answered Yes
     • Review Details: the form checked — anything still missing listed
       beside the button (missing-fields.js) — then the AF-PCR-A2 rendered
       from it by practitioner-form.js (window.ARMS.renderPractitionerReview)
     • Submit: the same check, then posted over XHR with the upload progress
       (toast.js), as registration posts; the server's validation errors are
       listed above the buttons

   Both pages: each chosen file's name on its upload, checked against its
   type, and a form that is sending cannot be sent twice.
   ═══════════════════════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    /* ── Uploads (every file input on the page) ─────────────────────────── */
    function syncFile(input) {
        const wrapper = input.closest('.file-upload-wrapper');
        const label   = wrapper ? wrapper.querySelector('.file-name-text') : null;
        const file    = input.files && input.files.length ? input.files[0] : null;

        const allowed = (input.dataset.allowedExt || '').split(',').filter(Boolean);
        const ext     = file ? file.name.split('.').pop().toLowerCase() : '';
        input.setCustomValidity(file && allowed.length && !allowed.includes(ext) ? 'Wrong file type' : '');

        if (!label) return;
        label.textContent = file ? file.name : 'No file chosen';
        label.classList.toggle('text-muted', !file);
        label.classList.toggle('text-success', !!file && input.validity.valid);
    }

    document.addEventListener('change', function (e) {
        if (e.target.matches('.real-file-input')) syncFile(e.target);
    });

    /* ── Status page: resubmission and proof of payment ─────────────────── */
    // A required field left empty stops the post (the resubmission form is
    // novalidate, for its own messages); a post on its way locks the button.
    document.querySelectorAll('[data-renewal-busy-form], #payment-submit-form').forEach(function (busyForm) {
        busyForm.addEventListener('submit', function (e) {
            if (!busyForm.checkValidity()) {
                e.preventDefault();
                busyForm.classList.add('was-validated');
                const invalid = busyForm.querySelector(':invalid');
                if (invalid) (invalid.closest('.prac-field, .pr-resubmit-item') || invalid).scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            const button = busyForm.querySelector('button[type="submit"]');
            if (button) {
                if (button.disabled) { e.preventDefault(); return; }
                button.disabled = true;
                if (button.dataset.renewalBusyLabel) button.textContent = button.dataset.renewalBusyLabel;
            }
        });
    });

    const form = document.getElementById('practitionerRenewalForm');
    if (!form) return;

    const review     = document.getElementById('renewalReview');
    const reviewBody = review ? review.querySelector('[data-renewal-review-body]') : null;
    const missingBox = document.getElementById('renewalMissingFields');
    const errorBox   = document.getElementById('renewalSubmitErrors');

    /* ── Change of employer or position ─────────────────────────────────── */
    function syncEmployerDocs() {
        const box = form.querySelector('[data-renewal-employer-docs]');
        if (!box) return;

        const yes = !!form.querySelector('[data-employer-changed][value="1"]:checked');
        box.hidden = !yes;
        // Disabled while hidden: not required, and left out of the form.
        box.querySelectorAll('input').forEach(function (input) {
            input.disabled = !yes;
        });
    }

    form.addEventListener('change', function (e) {
        if (e.target.matches('[data-employer-changed]')) syncEmployerDocs();
    });

    /* ── The form checked: anything missing listed beside the buttons ──── */
    function firstInvalid() {
        return Array.prototype.find.call(form.elements, function (el) {
            return el.willValidate && !el.checkValidity();
        });
    }

    /** Whether the form may go on; otherwise what is missing is shown. */
    function formReady() {
        form.classList.add('was-validated');

        const invalid = firstInvalid();
        if (!invalid) {
            if (window.ARMS && window.ARMS.hideMissingFields) window.ARMS.hideMissingFields(missingBox);
            return true;
        }

        // Every field still to fill in, listed beside the button, each a
        // link to it (missing-fields.js); without it, go to the first one.
        const listed = window.ARMS && window.ARMS.showMissingFields
            ? window.ARMS.showMissingFields(form, missingBox)
            : 0;

        if (listed) {
            missingBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return false;
        }

        const target = invalid.closest('.prac-field') || invalid;
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (invalid.type !== 'file') invalid.focus({ preventScroll: true });
        return false;
    }

    /* ── Review Details ─────────────────────────────────────────────────── */
    function showReview() {
        if (!formReady()) return;
        if (!review || !reviewBody || !window.ARMS || !window.ARMS.renderPractitionerReview) return;

        review.hidden = false;
        reviewBody.innerHTML = '<div class="pr-review-state"><span class="spinner-border spinner-border-sm me-2"></span>Preparing your renewal application form…</div>';
        review.scrollIntoView({ behavior: 'smooth', block: 'start' });

        window.ARMS.renderPractitionerReview(reviewBody).catch(function () {
            reviewBody.innerHTML = '<div class="pr-review-state text-danger">The form could not be prepared. Please try again.</div>';
        });
    }

    const reviewBtn = form.querySelector('[data-renewal-review]');
    if (reviewBtn) reviewBtn.addEventListener('click', showReview);

    const backBtn = review ? review.querySelector('[data-renewal-back]') : null;
    if (backBtn) {
        backBtn.addEventListener('click', function () {
            review.hidden = true;
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    /* ── Submit ─────────────────────────────────────────────────────────── */
    function showErrors(messages) {
        if (!errorBox) return;

        errorBox.replaceChildren();
        const head = document.createElement('div');
        head.className = 'fw-bold mb-1';
        head.textContent = 'Please correct the following:';
        const list = document.createElement('ul');
        list.className = 'mb-0';
        messages.forEach(function (message) {
            const item = document.createElement('li');
            item.textContent = message;
            list.appendChild(item);
        });
        errorBox.append(head, list);
        errorBox.hidden = false;
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    /** POST the form with its upload progress, as landing.js posts registration. */
    function post(url, data, onProgress) {
        return new Promise(function (resolve, reject) {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', url, true);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.upload.addEventListener('progress', function (e) {
                if (e.lengthComputable) onProgress(e.loaded, e.total);
            });
            xhr.addEventListener('load', function () { resolve(xhr); });
            xhr.addEventListener('error', function () { reject(new Error('Network error during upload')); });
            xhr.addEventListener('abort', function () { reject(new Error('Upload aborted')); });
            xhr.send(data);
        });
    }

    const submitBtn = form.querySelector('[data-renewal-submit]');
    const spinner   = submitBtn ? submitBtn.querySelector('[data-renewal-spinner]') : null;

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (submitBtn && submitBtn.disabled) return;
        if (errorBox) errorBox.hidden = true;
        if (!formReady()) return;

        if (submitBtn) submitBtn.disabled = true;
        if (spinner) spinner.hidden = false;

        const progress = window.ARMS && window.ARMS.showUploadProgress
            ? window.ARMS.showUploadProgress('Uploading your renewal…')
            : null;

        post(form.action, new FormData(form), function (loaded, total) {
            if (progress) progress.update(loaded, total);
        }).then(function (xhr) {
            if (progress) progress.processing();

            let data = {};
            try { data = JSON.parse(xhr.responseText); } catch (err) { /* an HTML error page */ }

            if (xhr.status >= 200 && xhr.status < 300 && data.redirect) {
                window.location.href = data.redirect;
                return;
            }

            if (xhr.status === 422 && data.errors) {
                showErrors(Object.values(data.errors).flat());
            } else {
                showErrors([data.message || 'Your renewal could not be submitted (error ' + xhr.status + '). Please try again.']);
            }
            if (progress) progress.fail('Not submitted.');
        }).catch(function () {
            if (progress) progress.fail('Connection lost during upload.');
            showErrors(['Connection error. Please check your internet connection and try again.']);
        }).finally(function () {
            if (progress) progress.done();
            if (submitBtn) submitBtn.disabled = false;
            if (spinner) spinner.hidden = true;
        });
    });

    // A restored page (back/forward cache) may already hold a Yes.
    syncEmployerDocs();
})();
