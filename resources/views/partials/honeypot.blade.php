{{-- Bot trap (App\Support\Honeypot): moved off-screen by .hp-field (landing.css),
     so people never see or fill it; bots fill every field they find. --}}
<div class="hp-field" aria-hidden="true">
    <label for="hp_{{ \App\Support\Honeypot::FIELD }}">Website</label>
    <input type="text" id="hp_{{ \App\Support\Honeypot::FIELD }}" name="{{ \App\Support\Honeypot::FIELD }}"
        value="" tabindex="-1" autocomplete="off">
</div>
