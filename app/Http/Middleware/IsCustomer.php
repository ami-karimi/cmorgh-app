<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class IsCustomer
{
    public function handle(Request $request, Closure $next): Response
    {

        $user = Auth::user();
        if ($user && (int) $user->is_active === 1 && $user->role === 'customer') {
            return $next($request);
        }

        abort(403, 'شما سطح دسترسی لازم برای ورود به پنل مدیریت را ندارید.');
    }
}
