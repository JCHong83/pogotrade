<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Changing the email address or the password of the signed-in account (GDPR Art. 16, 32). */
class AccountSecurityController extends Controller
{
    /**
     * The new address takes effect once the link sent to it is opened
     * (EmailVerificationController::verify); until then the account keeps the old one.
     */
    public function changeEmail(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::notIn([$user->email]), Rule::unique(User::class)],
            'password' => ['required', 'current_password:web'],
        ]);

        $user->forceFill(['pending_email' => $data['email']])->save();
        $user->sendEmailVerificationNotification();

        return response()->json(['message' => __('api.email_change_sent'), 'data' => new UserResource($user)], 202);
    }

    public function cancelEmailChange(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['pending_email' => null])->save();

        return new UserResource($user);
    }

    public function changePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user->forceFill(['password' => $data['password']])->save();

        // Every other session is signed out on its next request (Sanctum's AuthenticateSession
        // sees the new password hash; this one stores it). Their rows go now.
        DB::table('sessions')->where('user_id', $user->id)
            ->where('id', '!=', $request->hasSession() ? $request->session()->getId() : '')
            ->delete();
        $user->notify(new AccountSecurityNotice('password_changed'));

        return response()->json(['message' => __('api.password_changed')]);
    }
}
