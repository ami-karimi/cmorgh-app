<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockArchiveCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->isArchiveCustomer(), 403, 'حساب آرشیو نماینده اجازه ورود به پنل کاربری ندارد.');

        return $next($request);
    }
}
