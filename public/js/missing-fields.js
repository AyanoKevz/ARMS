/* ═══════════════════════════════════════════════════════════════════════════
   MISSING FIELDS — "what is still left to fill in", beside Review Details

   A long form that blocks Review Details on one empty field somewhere up the
   page sends the applicant scrolling to find it, then back down, then up
   again for the next. Instead, every required field still empty (or in the
   wrong format) is listed in one box next to the button, each with where it
   is — its step, its card ("Reference #2"), its document group — and whether
   it is above or below. Clicking one goes straight to it, and the box keeps
   itself current as fields are filled in, closing once nothing is left.

   Used by the registration form (landing.js) and the practitioner portal's
   renewal form (practitioner-renewal.js):

     window.ARMS.showMissingFields(form, box, { ignore: 'css selector' })
         → how many fields are listed (0: the box is hidden)
     window.ARMS.hideMissingFields(box)

   Styles in missing-fields.css.
   ═══════════════════════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    const CARD_LABELS = '.prac-card-label, .instructor-label';

    function clean(text) {
        return String(text || '').replace(/\*/g, '').replace(/\s+/g, ' ').trim();
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /** The field's own label: its wrapper's data-label, its <label for>, or the nearest label. */
    function labelOf(el) {
        const wrapper = el.closest('[data-label]');
        if (wrapper && wrapper.dataset.label) return clean(wrapper.dataset.label);

        if (el.id) {
            const label = document.querySelector('label[for="' + CSS.escape(el.id) + '"]');
            if (label) return clean(label.textContent);
        }

        const near = el.closest('[class*="col-"], .form-check, .mb-3');
        const label = near ? near.querySelector('label') : null;

        return label ? clean(label.textContent) : clean(el.name || 'A required field');
    }

    /** "Step 12 — Character References › Reference #2", where the field sits. */
    function placeOf(el, titles) {
        let step = '';
        titles.forEach(function (title) {
            if (title.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING) {
                // The heading without its grey aside ("(since the last issuance…)").
                const copy = title.cloneNode(true);
                copy.querySelectorAll('.prac-step-sub').forEach(function (s) { s.remove(); });
                step = clean(copy.textContent);
            }
        });

        const parts = [step];

        const group = el.closest('.doc-type-section');
        const groupTitle = group ? group.querySelector('h6') : null;
        if (groupTitle) parts.push(clean(groupTitle.textContent).replace(/^\d+\s*/, ''));

        const card = el.closest('.prac-card, .instructor-card');
        const cardLabel = card ? card.querySelector(CARD_LABELS) : null;
        if (cardLabel) parts.push(clean(cardLabel.textContent));

        return parts.filter(Boolean).join(' › ');
    }

    /** Every control that would block the form, one per radio group, in page order. */
    function invalidFields(form, ignore) {
        const seen = new Set();

        return Array.prototype.filter.call(form.elements, function (el) {
            if (!el.willValidate || el.validity.valid) return false;
            if (ignore && el.matches(ignore)) return false;

            if (el.type === 'radio') {
                if (seen.has(el.name)) return false;
                seen.add(el.name);
            }

            return true;
        });
    }

    /** What to scroll to: the field itself, or the visible wrapper of a hidden file input / radio. */
    function targetOf(el) {
        if (el.type === 'file' || el.type === 'radio' || el.type === 'checkbox' || el.classList.contains('visually-hidden')) {
            return el.closest('[data-label], .file-upload-wrapper, .form-check, [class*="col-"]') || el;
        }

        return el;
    }

    function jumpTo(el) {
        // A field in a folded document group or instructor card is invisible.
        if (window.ARMS && window.ARMS.expandSection) window.ARMS.expandSection(el);

        const target = targetOf(el);
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (el.type !== 'file') el.focus({ preventScroll: true });

        target.classList.remove('mf-flash');
        void target.offsetWidth; // restart the highlight if clicked twice
        target.classList.add('mf-flash');
        setTimeout(function () { target.classList.remove('mf-flash'); }, 1800);
    }

    /** Per box: what it lists now, and how to refresh it. */
    const state = new WeakMap();

    function render(form, box, options) {
        const fields = invalidFields(form, options.ignore);

        if (!fields.length) {
            hide(box);
            return 0;
        }

        const titles = Array.prototype.slice.call(form.querySelectorAll('.form-section-title'));
        const plural = fields.length === 1 ? 'field still needs' : 'fields still need';

        let items = '';
        fields.forEach(function (el, i) {
            const missing = el.validity.valueMissing;
            const above   = box.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_PRECEDING;
            const place   = placeOf(el, titles);

            items += '<li>'
                  +    '<button type="button" class="mf-item" data-mf-index="' + i + '">'
                  +      '<i class="bi ' + (above ? 'bi-arrow-up-circle' : 'bi-arrow-down-circle') + ' mf-dir" title="' + (above ? 'Above' : 'Below') + '"></i>'
                  +      '<span class="mf-text">'
                  +        '<span class="mf-label">' + escapeHtml(labelOf(el)) + '</span>'
                  +        (place ? '<span class="mf-place">' + escapeHtml(place) + '</span>' : '')
                  +      '</span>'
                  +      '<span class="mf-tag ' + (missing ? 'is-missing' : 'is-format') + '">' + (missing ? 'Missing' : 'Check format') + '</span>'
                  +    '</button>'
                  +  '</li>';
        });

        box.innerHTML =
              '<div class="mf-head">'
            +   '<i class="bi bi-exclamation-triangle-fill"></i>'
            +   '<div><strong>' + fields.length + ' required ' + plural + ' your attention.</strong>'
            +   ' Click one to go straight to it — no need to scroll.</div>'
            + '</div>'
            + '<ul class="mf-list">' + items + '</ul>';

        box.hidden = false;
        state.get(box).fields = fields;

        return fields.length;
    }

    function hide(box) {
        if (!box) return;
        box.hidden = true;
        box.innerHTML = '';
        const entry = state.get(box);
        if (entry) entry.fields = [];
    }

    function showMissingFields(form, box, options) {
        if (!form || !box) return 0;
        options = options || {};

        if (!state.has(box)) {
            const entry = { fields: [], timer: null };
            state.set(box, entry);

            box.addEventListener('click', function (e) {
                const item = e.target.closest('[data-mf-index]');
                if (!item) return;
                const el = entry.fields[parseInt(item.dataset.mfIndex, 10)];
                if (el) jumpTo(el);
            });

            // Kept current while the applicant fills things in; closes when done.
            const refresh = function () {
                if (box.hidden) return;
                clearTimeout(entry.timer);
                entry.timer = setTimeout(function () { render(form, box, entry.options); }, 200);
            };
            form.addEventListener('input', refresh);
            form.addEventListener('change', refresh);
        }

        state.get(box).options = options;

        return render(form, box, options);
    }

    window.ARMS = window.ARMS || {};
    window.ARMS.showMissingFields = showMissingFields;
    window.ARMS.hideMissingFields = hide;
})();
