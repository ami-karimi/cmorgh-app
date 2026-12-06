<?php
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class ImpersonationController
{
    public function leave(): RedirectResponse
    {
        $adminId = session('impersonating_admin_id');
        abort_unless($adminId, 403, 'حالت ورود به حساب کاربر فعال نیست.');
        $admin = User::whereKey($adminId)
            ->whereIn('role', ['admin', 'manager'])
            ->where('is_active', 1)
            ->firstOrFail();

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'impersonation_leave',
            'entity' => 'user',
            'entity_id' => auth()->id(),
            'ip' => request()->ip(),
        ]);

        session()->forget('impersonating_admin_id');
        Auth::login($admin);
        session()->regenerate();
        return redirect()->route('admin.users.index');
    }
}
