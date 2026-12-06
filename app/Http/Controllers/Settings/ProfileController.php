<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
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
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        $emailChanged = $request->user()->isDirty('email');

        if ($emailChanged) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        // La nouvelle adresse doit être confirmée : on envoie directement le lien.
        if ($emailChanged && $request->user() instanceof MustVerifyEmail) {
            $request->user()->sendEmailVerificationNotification();
        }

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        // La base efface en cascade clés, documents et signatures, mais pas les fichiers :
        // les documents déposés et leurs .p7s restaient sur le disque après la suppression
        // du compte. (Les certificats révoqués restent publiés : ils ont leur propre table.)
        $directory = 'signatures/'.$user->id;
        $user->delete();
        Storage::disk('local')->deleteDirectory($directory);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
