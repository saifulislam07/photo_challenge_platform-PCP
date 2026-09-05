<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\Support\SanitisedUpload;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'sharesDailyPhotos' => $request->user()->shares_daily_photos,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        $user->fill($request->safe()->except(['avatar', 'shares_daily_photos']));

        // An unticked checkbox is absent from the payload rather than false,
        // so a missing key here means "off". Read straight off the request:
        // fill() would leave the flag at whatever it already was, and the one
        // control a member uses to stop being seen must not fail silently.
        $user->shares_daily_photos = $request->boolean('shares_daily_photos');

        if ($user->isDirty('email')) {
            // Changing the address un-verifies the account: the new inbox has
            // not proved it belongs to this member, and `verified` gates
            // uploading and everything downstream of it.
            $user->email_verified_at = null;
        }

        $user->save();

        if ($request->hasFile('avatar')) {
            // singleFile() on the collection replaces whatever was there and
            // deletes the old file, so no explicit clear() is needed.
            // Re-encoded like every other member upload: an avatar is
            // served from the same origin as the session cookie.
            $user->addMedia(SanitisedUpload::from($request->file('avatar')))
                ->toMediaCollection(User::AVATAR_COLLECTION);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
