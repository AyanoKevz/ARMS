<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Handle an authentication attempt.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();
            $user = Auth::user();

            // Admin accounts hold a single active session: signing in here signs
            // the account out on every other device. This re-hashes the stored
            // password, which is what AuthenticateAdminSession compares against —
            // see that middleware for why the newest device wins rather than the
            // second login being refused.
            if ($user->role && in_array(strtolower($user->role->name), ['admin', 'super admin'], true)) {
                Auth::logoutOtherDevices($credentials['password']);

                // Laravel records the password hash in the session as it signs
                // in, i.e. BEFORE the re-hash above. Record the new one, or this
                // very session no longer matches and is signed out on its next
                // click along with the others.
                // (Older Laravel kept the plain hash, which the newer check
                // still accepts, so this holds before and after an update.)
                $guard = Auth::guard();
                $request->session()->put(
                    'password_hash_' . Auth::getDefaultDriver(),
                    method_exists($guard, 'hashPasswordForCookie')
                        ? $guard->hashPasswordForCookie($user->getAuthPassword())
                        : $user->getAuthPassword()
                );
            }

            return self::redirectAuthenticatedUser($user, $request);
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    /**
     * Centralized logic to redirect authenticated users to their respective dashboards.
     */
    public static function redirectAuthenticatedUser($user, $request = null)
    {
        // Check user account role first
        if ($user->role && strtolower($user->role->name) === 'admin') {
            $adminProfile = $user->adminProfile()->with('division')->first();
            
            if ($adminProfile && $adminProfile->division) {
                $divisionName = strtolower($adminProfile->division->name);
                return redirect()->route("admin.{$divisionName}.dashboard");
            }
            
            return redirect()->route('admin.hcd.dashboard');
            
        } elseif ($user->role && strtolower($user->role->name) === 'applicant') {
            // Check if email is verified
            if (!$user->email_verified_at) {
                Auth::logout();
                if ($request) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
                return redirect()->route('login')->withErrors([
                    'email' => 'Please verify your email address before logging in.',
                ]);
            }

            $accreditations = $user->accreditations()->with('accreditationType')->get();
            
            // STRICT REQUIREMENT: Must have an accreditation to access the portal
            if ($accreditations->isEmpty()) {
                Auth::logout();
                if ($request) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                return redirect()->route('login')->withErrors([
                    'email' => 'Access Denied: You must have an active accreditation number to access this portal.',
                ]);
            }

            // Block archived accounts — if ALL accreditations are archived, deny login
            $allArchived = $accreditations->every(fn($acc) => $acc->status === 'archived');
            if ($allArchived) {
                Auth::logout();
                if ($request) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
                return redirect()->route('login')->withErrors([
                    'email' => 'Access Denied: Your accreditation has been archived. Please contact OSHC for assistance.',
                ]);
            }


            // If they have an accreditation, redirect based on the first one
            $firstAccreditationType = $accreditations->first()->accreditationType;
            
            if ($firstAccreditationType) {
                $typeSlug = \Illuminate\Support\Str::slug($firstAccreditationType->name);
                
                if (\Illuminate\Support\Facades\Route::has("applicant.{$typeSlug}.dashboard")) {
                    return redirect()->route("applicant.{$typeSlug}.dashboard");
                }
            }

            return redirect()->route('applicant.dashboard');
        }

        Auth::logout();
        if ($request) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->withErrors([
            'email' => 'Access Denied: Unauthorized account role.',
        ]);
    }

    /**
     * Refresh the session without doing anything else.
     *
     * The idle-timeout warning calls this when the user clicks "Stay signed in".
     * Laravel's session lifetime counts from the last request, so simply handling
     * this request is what extends it — the empty 204 body is the point.
     *
     * Returns 401 rather than a redirect when the session has already gone, so the
     * browser can tell "still signed in" from "too late" without following HTML.
     */
    public function keepAlive(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['status' => 'expired'], 401);
        }

        return response()->noContent();
    }

    /**
     * Log the user out of the application.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
