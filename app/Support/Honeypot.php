<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The hidden bot trap on the public forms that send e-mail (registration,
 * forgot password, Graduate Lookup).
 *
 * Spam bots fill in every field they find. This one is moved off-screen
 * (resources/views/partials/honeypot.blade.php, .hp-field in landing.css),
 * so a person never sees or fills it: a value means a bot. The controller then
 * answers as if it worked, and does nothing, so the bot learns nothing.
 */
final class Honeypot
{
    /** The trap field's name: one bots like to fill. */
    public const FIELD = 'website';

    /** Whether a bot filled the trap. Logged, for the record. */
    public static function caught(Request $request, string $form): bool
    {
        if (blank($request->input(self::FIELD))) {
            return false;
        }

        Log::warning("Bot trap: {$form} request ignored", ['ip' => $request->ip()]);

        return true;
    }
}
