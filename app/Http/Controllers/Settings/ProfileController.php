<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile settings.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        $user->fill($request->safe()->only(['name', 'email', 'title', 'pronouns', 'bio', 'timezone', 'banner_color']));
        $user->links = array_values(array_filter($request->validated('links') ?? []));

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        foreach (['avatar', 'banner'] as $image) {
            if ($request->hasFile($image)) {
                $user->replaceMedia($image, $request->file($image));
            } elseif ($request->exists($image) && $request->input($image) === null) {
                $user->deleteMedia($image);
            }
        }

        $user->save();

        return to_route('profile.edit');
    }
}
