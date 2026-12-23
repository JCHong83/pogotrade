<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class EmailVerificationController extends Controller
{
    /**
     * Verify from the emailed link. The link is signed, so it works without
     * being logged in (e.g. opened on another device).
     */
    public function verify(string $id, string $hash): JsonResponse
    {
        $user = User::find($id);

        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return response()->json(['message' => __('api.verification_invalid')], 403);
        }

        if ($user->pending_email !== null) {
            return $this->confirmNewEmail($user);
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return response()->json(['message' => __('api.email_verified')]);
    }

    /** The link was sent to a requested new address: it becomes the account's address. */
    private function confirmNewEmail(User $user): JsonResponse
    {
        $new = (string) $user->pending_email;
        // Someone may have signed up with it since the change was requested.
        if (User::where('email', $new)->exists()) {
            $user->forceFill(['pending_email' => null])->save();

            return response()->json(['message' => __('api.verification_invalid')], 409);
        }

        $old = $user->email;
        DB::transaction(function () use ($user, $new, $old) {
            $user->forceFill(['email' => $new, 'pending_email' => null, 'email_verified_at' => now()])->save();
            DB::table('password_reset_tokens')->where('email', $old)->delete();
        });

        Notification::route('mail', $old)->notify((new AccountSecurityNotice('email_changed', $new))->locale($user->locale));

        return response()->json(['message' => __('api.email_changed')]);
    }

    public function resend(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail() && $user->pending_email === null) {
            return response()->json(['message' => __('api.email_verified')]);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => __('api.verification_sent')], 202);
    }
}
