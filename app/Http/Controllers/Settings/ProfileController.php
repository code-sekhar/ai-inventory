<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\Invitation;
use App\Models\PosCart;
use App\Models\RegisterSession;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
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
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($user) {
            $currentUser = $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($currentUser->is_platform_admin) {
                throw ValidationException::withMessages(['password' => 'Revoke platform-admin access through the CLI before deleting this account.']);
            }
            if ($user->companies()->exists()) {
                throw ValidationException::withMessages([
                    'password' => 'Leave all company memberships before deleting your account. A company must retain an Owner.',
                ]);
            }
            if (Invitation::where('invited_by', $user->id)->exists()) {
                throw ValidationException::withMessages([
                    'password' => 'This account is retained as an invitation sender. Contact an administrator before deleting it.',
                ]);
            }
            if (Schema::hasTable('register_sessions') && (RegisterSession::where('cashier_id', $user->id)->exists() || PosCart::where('owner_id', $user->id)->exists())) {
                throw ValidationException::withMessages(['password' => 'This account is retained for register or held-cart ownership history. Contact a company administrator before deleting it.']);
            }
            Auth::logout();
            $user->delete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
