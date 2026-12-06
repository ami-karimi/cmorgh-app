<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckMaintenanceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $enabled = (bool) Setting::get('MAINTENANCE_MODE', 0);
        } catch (\Throwable) {
            $enabled = false;
        }

        if (! $enabled) {
            return $next($request);
        }

        $user = $request->user();
        if ($user && (int) $user->is_active === 1 && in_array($user->role, ['admin', 'manager'], true)) {
            return $next($request);
        }

        // Keep login and the admin panel reachable so maintenance can be disabled.
        if ($request->is('login', 'admin', 'admin/*', 'up', 'api/message')) {
            return $next($request);
        }

        abort(503, 'سامانه در حال به‌روزرسانی است. لطفاً کمی بعد دوباره تلاش کنید.');
    }
}
