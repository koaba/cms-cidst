<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\ProfileUpdateRequest;
use App\Services\DeleteCodeVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, DeleteCodeVerifier $codes): RedirectResponse
    {
        // Changer l'e-mail d'un Super Admin permet de reprendre le compte par « mot de passe oublie ».
        if ($request->user()->hasRole(UserRole::SuperAdmin)
            && $request->validated('email') !== $request->user()->email
            && ($error = $codes->check($request, always: $codes->levelFor('profile.update') === 'toujours')) !== null) {
            return back()->withInput($request->only('name', 'email'))->withErrors(['delete_code' => $error]);
        }

        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->isLastSuperAdmin()) {
            return back()->withErrors(
                ['password' => 'Vous etes le dernier Super Admin : creez ou promouvez un autre Super Admin avant de supprimer ce compte.'],
                'userDeletion'
            );
        }

        if ($user->ownsContent()) {
            return back()->withErrors(
                ['password' => 'Votre compte est auteur d\'articles ou de pages : contactez un administrateur avant de le supprimer.'],
                'userDeletion'
            );
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
