<?php

namespace App\Http\Controllers;

use App\Services\TelegramPanelLoginService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TelegramPanelLoginController extends Controller
{
    public function __invoke(Request $request, string $token, TelegramPanelLoginService $service)
    {
        $user = $service->consume($token);

        if (! $user) {
            return redirect()->route('login')->withErrors([
                'email' => 'لینک ورود نامعتبر، منقضی یا قبلاً استفاده شده است.',
            ]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended($user->dashboard_url);
    }
}
