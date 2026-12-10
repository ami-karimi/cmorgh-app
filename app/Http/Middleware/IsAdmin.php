<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class IsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        // One shared ability powers both the route guard and navigation
        // visibility, so a hidden menu item can never be the only protection.
        if ($user && Gate::forUser($user)->allows('admin.access')) {
            return $next($request);
        }

        abort(403, 'شما سطح دسترسی لازم برای ورود به پنل مدیریت را ندارید.');
    }
}
