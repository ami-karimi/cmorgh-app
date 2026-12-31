<?php

namespace App\Http\Controllers;

use App\Models\Accounts;
use App\Models\User;
use App\Utility\Tokens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * One-click login from the Android app's "open panel" button.
 *
 * The app holds a short-lived mobile token (mobile_tokens, 1 hour TTL). The
 * token's user_id points at accounts.id, so this controller resolves the VPN
 * account and then the customer user linked through user_accounts.
 */
class MobilePanelLoginController extends Controller
{
    public function __invoke(Request $request, string $token, Tokens $tokens): RedirectResponse
    {
        $mobileToken = $tokens->checkToken($token);

        if (! $mobileToken) {
            return $this->loginWithError('لینک ورود به پنل نامعتبر یا منقضی شده است. لطفاً دوباره از اپلیکیشن وارد شوید.');
        }

        $account = Accounts::find($mobileToken->user_id);

        if (! $account) {
            return $this->loginWithError('حساب کاربری این سرویس یافت نشد. لطفاً دوباره از اپلیکیشن وارد شوید.');
        }

        $user = $this->resolveUser($account);

        if (! $user) {
            // Never create a panel user silently. Show the public account page
            // when the account has one; otherwise explain how to get access.
            if (! empty($account->public_token)) {
                return redirect()->route('public.account.show', ['hash' => $account->public_token]);
            }

            return $this->loginWithError('این سرویس به حساب کاربری پنل متصل نیست. برای دسترسی به پنل با پشتیبانی تماس بگیرید.');
        }

        if ($user->isArchiveCustomer()) {
            return $this->loginWithError('حساب آرشیو نماینده اجازه ورود به پنل کاربری ندارد.');
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect($user->dashboard_url ?: '/customer/dashboard');
    }

    /**
     * Resolve the customer user that owns the VPN account.
     *
     * Priority: linked customer -> any linked user -> a provable legacy
     * mapping by the account's own unique email or telegram_id. Deactivated
     * panel users are never logged in.
     */
    private function resolveUser(Accounts $account): ?User
    {
        $user = $account->users()
            ->where('users.role', User::ROLE_CUSTOMER)
            ->where('users.is_active', 1)
            ->first();

        if ($user) {
            return $user;
        }

        $user = $account->users()->where('users.is_active', 1)->first();

        if ($user) {
            return $user;
        }

        // Legacy rows in `accounts` used to be the auth table. Only reuse a
        // `users` row that is provably the same identity through a unique
        // column; never infer one from a username or phone number.
        if (! empty($account->email)) {
            $user = User::where('email', $account->email)->where('is_active', 1)->first();

            if ($user) {
                return $user;
            }
        }

        if (! empty($account->telegram_id)) {
            return User::where('telegram_id', (string) $account->telegram_id)->where('is_active', 1)->first();
        }

        return null;
    }

    private function loginWithError(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['identifier' => $message]);
    }
}
