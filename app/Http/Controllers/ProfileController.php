<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use App\Mail\PasswordChangedEmail;
use App\Models\User;
use App\Services\PractitionerApplicationService;
use App\Support\AdminAccess;

class ProfileController extends Controller
{
    /**
     * Show the profile edit page based on user role/type.
     */
    public function index(PractitionerApplicationService $practitioners)
    {
        $user = Auth::user();
        $isAdmin = ($user->role && strtolower($user->role->name) === 'admin');

        // Load the relationship based on profile type
        if ($isAdmin) {
            $user->load(['adminProfile.division', 'adminProfile.adminRole']);
            $profile = $user->adminProfile;
            $layout = 'layouts.admin';
        } elseif ($user->profile_type === 'Organization') {
            $user->load('organizationProfile.authorizedRepresentatives');
            $profile = $user->organizationProfile;
            $layout = 'layouts.applicant';
        } else {
            $user->load('individualProfile');
            $profile = $user->individualProfile;
            $layout = 'layouts.applicant';
        }

        // FATPro applicants view their own details but cannot change them: their
        // organisation/individual particulars are what the accreditation was granted
        // against, so corrections go through an application, not a self-service edit.
        // Password changes stay available — see $canChangePassword.
        $readOnly = ! $isAdmin;
        $canChangePassword = true;

        $accountLabel = $this->accountLabel($user);

        // An OSH Practitioner / Consultant's latest application form: the
        // AF-PCR-A2 once they have renewed, the AF-PCN-A1 before.
        $applicationForm = $isAdmin ? null : $practitioners->latestApplicationOf($user);

        return view('layouts.profile', compact('user', 'profile', 'layout', 'readOnly', 'canChangePassword', 'accountLabel', 'applicationForm'));
    }

    /** The signed-in practitioner's latest application form (PDF), as the profile lists it. */
    public function applicationForm(PractitionerApplicationService $practitioners)
    {
        $application = $practitioners->latestApplicationOf(Auth::user());
        $path        = $application ? $practitioners->applicationFormPath($application) : null;
        abort_unless($path, 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . PractitionerApplicationService::formFileName($application) . '"',
            'Cache-Control'       => 'no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * The badge under the name: Admin; an applicant's accreditation type when
     * it is the Accreditation division's (OSH Practitioner / OSH Consultant);
     * otherwise the FATPro's profile type (Organization / Individual).
     */
    private function accountLabel(User $user): string
    {
        if ($user->role && strtolower($user->role->name) === 'admin') {
            return 'Admin';
        }

        $type = $user->accreditations()->latest('id')->value('accreditation_type_id')
            ?? $user->applications()->latest('id')->value('accreditation_type_id');

        return AdminAccess::isAccreditationDivisionType($type)
            ? AdminAccess::divisionTypeLabel($type)
            : ($user->profile_type ?: 'Applicant');
    }

    /**
     * Show a read-only profile of a specific user.
     */
    public function show(\App\Models\User $user)
    {
        $loggedInUser = Auth::user();

        // If trying to view own profile, redirect to the editable index page
        if ($loggedInUser->id === $user->id) {
            return redirect()->route('profile.index');
        }

        // Someone else's profile is for staff only (the admins list links here).
        // Profile ids are sequential, so without this any applicant could walk
        // /profile/1, /profile/2, … and read every other account's details.
        $isStaff = in_array(strtolower($loggedInUser->role?->name ?? ''), ['admin', 'super admin'], true)
            && $loggedInUser->adminProfile;
        abort_unless($isStaff, 403, 'You can only view your own profile.');

        // Determine layout based on logged-in user so the sidebar/nav remains consistent for them
        $layout = 'layouts.applicant';
        if ($loggedInUser->role && strtolower($loggedInUser->role->name) === 'admin') {
            $layout = 'layouts.admin';
        }

        // Load the target user's profile relationship
        if ($user->role && strtolower($user->role->name) === 'admin') {
            $user->load(['adminProfile.division', 'adminProfile.adminRole']);
            $profile = $user->adminProfile;
        } elseif ($user->profile_type === 'Organization') {
            $user->load('organizationProfile.authorizedRepresentatives');
            $profile = $user->organizationProfile;
        } else {
            $user->load('individualProfile');
            $profile = $user->individualProfile;
        }

        $readOnly = true;
        $canChangePassword = false; // someone else's profile

        $accountLabel    = $this->accountLabel($user);
        $applicationForm = null; // the applicant's own download only

        return view('layouts.profile', compact('user', 'profile', 'layout', 'readOnly', 'canChangePassword', 'accountLabel', 'applicationForm'));
    }

    /**
     * Update the profile and handle photo upload.
     */
    public function update(Request $request)
    {
        $user = Auth::user();
        $isAdmin = ($user->role && strtolower($user->role->name) === 'admin');

        // The FATPro profile page is read-only (see index()); reject a hand-crafted
        // POST too, rather than trusting the disabled inputs to hold the line.
        abort_unless($isAdmin, 403, 'Your profile details cannot be edited from this portal.');

        // Base validation rules
        $rules = [
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:5120', // 5MB max
        ];

        // Specific rules based on type
        if ($isAdmin) {
            $rules['first_name'] = 'required|string|max:100';
            $rules['last_name']  = 'required|string|max:100';
            $rules['admin_role_id'] = 'required|exists:admin_roles,id';
            $rules['email'] = 'required|email|max:255|unique:users,email,' . $user->id;
        } elseif ($user->profile_type === 'Organization') {
            $rules['name']        = 'required|string|max:255';
            $rules['head_name']   = 'required|string|max:255';
            $rules['head_sex']    = 'required|in:Male,Female';
            $rules['address']     = 'required|string|max:500';
            $rules['telephone']   = ['required', 'regex:/^\d{10}$/'];
            $rules['designation'] = 'nullable|string|max:100';
            $rules['fax']         = ['nullable', 'regex:/^\d{10}$/'];
            $rules['email']       = 'required|email|max:255';
            $rules['rep_full_name'] = 'required|string|max:255';
            $rules['rep_sex']       = 'required|in:Male,Female';
            $rules['rep_position']  = 'required|string|max:100';
            $rules['rep_contact_number'] = ['required', 'string', 'max:13', 'regex:/^(09|\+639)\d{9}$/'];
            $rules['rep_email']     = 'required|email|max:255';
        } else {
            $rules['first_name']  = 'required|string|max:100';
            $rules['last_name']   = 'required|string|max:100';
            $rules['address']     = 'nullable|string|max:500';
        }

        $validated = $request->validate($rules, [
            'telephone.regex'          => 'The telephone number must be a valid 10-digit number (e.g. 0281234567).',
            'fax.regex'                => 'The facsimile number must be a valid 10-digit number (e.g. 0281234567).',
            'rep_contact_number.regex' => 'The representative contact number must be a valid PH mobile number (e.g. 09171234567 or +639171234567).',
        ]);

        // 1. Handle Photo Upload
        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $extension = $file->getClientOriginalExtension();
            
            $firstName = $validated['first_name'] ?? ($validated['name'] ?? 'User');
            $lastName = $validated['last_name'] ?? '';
            
            $sanitizedFirst = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $firstName));
            $sanitizedLast = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $lastName));
            $namePart = trim($sanitizedFirst . '_' . $sanitizedLast, '_');
            
            $filename = $namePart . '_' . time() . '.' . $extension;
            
            // Delete old photo if it exists and isn't a default string
            if ($user->user_photo && Storage::disk('public')->exists(str_replace('storage/', '', $user->user_photo))) {
                Storage::disk('public')->delete(str_replace('storage/', '', $user->user_photo));
            }

            // Store new photo in storage/app/public/user_images
            $path = $file->storeAs('user_images', $filename, 'public');
            
            // Save path accessible via the symlink
            $user->update(['user_photo' => 'storage/' . $path]);
            
            // If they have distinct profile photo fields, sync them up just in case:
            if ($user->profile_type === 'Organization' && $user->organizationProfile) {
                $user->organizationProfile->update(['logo_path' => 'storage/' . $path]);
            } elseif ($user->profile_type === 'Individual' && $user->individualProfile) {
                $user->individualProfile->update(['photo_path' => 'storage/' . $path]);
            }
        }

        // 2. Update specific profile fields
        if ($isAdmin && $user->adminProfile) {
            $user->update(['email' => $validated['email']]);
            $user->adminProfile->update([
                'first_name' => $validated['first_name'],
                'last_name'  => $validated['last_name'],
                'admin_role_id' => $validated['admin_role_id'],
            ]);
        } elseif ($user->profile_type === 'Organization' && $user->organizationProfile) {
            $user->organizationProfile->update([
                'name'        => $validated['name'],
                'head_name'   => $validated['head_name'],
                'head_sex'    => $validated['head_sex'],
                'address'     => $validated['address'],
                'telephone'   => $validated['telephone'],
                'designation' => $validated['designation'] ?? $user->organizationProfile->designation,
                'fax'         => $validated['fax'] ?? $user->organizationProfile->fax,
                'email'       => $validated['email'],
            ]);

            $rep = $user->organizationProfile->authorizedRepresentatives()->first();
            if ($rep) {
                $rep->update([
                    'full_name' => $validated['rep_full_name'],
                    'rep_sex'   => $validated['rep_sex'],
                    'position' => $validated['rep_position'],
                    'contact_number' => $validated['rep_contact_number'],
                    'email' => $validated['rep_email']
                ]);
            } else {
                $user->organizationProfile->authorizedRepresentatives()->create([
                    'full_name' => $validated['rep_full_name'],
                    'rep_sex'   => $validated['rep_sex'],
                    'position' => $validated['rep_position'],
                    'contact_number' => $validated['rep_contact_number'],
                    'email' => $validated['rep_email']
                ]);
            }
        } elseif ($user->profile_type === 'Individual' && $user->individualProfile) {
            $user->individualProfile->update([
                'first_name' => $validated['first_name'],
                'last_name'  => $validated['last_name'],
                'address'    => $validated['address'] ?? $user->individualProfile->address,
            ]);
        }

        return back()->with('success', 'Profile updated successfully.');
    }

    /**
     * Change the authenticated user's password.
     */
    public function changePassword(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'current_password'      => 'required',
            'new_password'          => [
                'required',
                'string',
                'min:8',
                'regex:/[A-Za-z]/',    // must contain letters
                'regex:/[0-9]/',       // must contain numbers
                'confirmed',
            ],
        ], [
            'new_password.min'       => 'New password must be at least 8 characters.',
            'new_password.regex'     => 'New password must contain both letters and numbers.',
            'new_password.confirmed' => 'Password confirmation does not match.',
        ]);

        // Verify old password matches
        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors([
                'current_password' => 'The current password you entered is incorrect.',
            ])->with('password_error', true);
        }

        // Prevent reusing the same password
        if (Hash::check($request->new_password, $user->password)) {
            return back()->withErrors([
                'new_password' => 'New password must be different from your current password.',
            ])->with('password_error', true);
        }

        // Update password
        $user->update([
            'password' => Hash::make($request->new_password),
        ]);

        // Send password changed notification email
        try {
            Mail::to($user->email)->send(new PasswordChangedEmail($user));
        } catch (\Exception $e) {
            // Log error but don't block the password change
            \Log::warning('Failed to send password changed email: ' . $e->getMessage());
        }

        return back()->with('success', 'Your password has been changed successfully.');
    }
}
