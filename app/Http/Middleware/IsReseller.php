<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class IsReseller
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if ($user && (int) $user->is_active === 1 && in_array($user->role, ['agent', 'sub_agent'], true)) {
            return $next($request);
        }

        abort(403, 'این بخش فقط برای نمایندگان فروش همراه سیمرغ در دسترس است.');
    }
}
