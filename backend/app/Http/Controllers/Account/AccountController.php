<?php

namespace App\Http\Controllers\Account;

use App\Account\AccountService;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** The signed-in user's own data: a copy of it, and deleting the account. */
class AccountController extends Controller
{
    public function __construct(private AccountService $account) {}

    public function export(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->account->export($user), 200, [
            'Content-Disposition' => 'attachment; filename="pogo-trade-data-'.now()->format('Y-m-d').'.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** What deleting the account would do to the user's companies. */
    public function deletion(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $summary = fn (Company $c) => ['id' => $c->id, 'name' => $c->name];

        return response()->json(['data' => array_map(fn (array $list) => array_map($summary, $list), $this->account->preview($user))]);
    }

    public function destroy(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['password' => __('api.account_wrong_password')]);
        }

        abort_if($this->account->preview($user)['blocking'] !== [], 409, __('api.account_owner_blocking'));

        // Sign out first: logging out saves the user's remember token, which
        // would write the deleted user back.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $this->account->delete($user);

        return response()->noContent();
    }
}
