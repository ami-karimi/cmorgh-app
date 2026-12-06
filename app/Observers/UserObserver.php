<?php

namespace App\Observers;

use App\Events\UserBlocked;
use App\Events\UserRegistered;
use App\Events\UserRoleChanged;
use App\Models\User;
use App\Services\NotificationService;

class UserObserver
{
    public function created(User $user): void
    {
        if (in_array($user->role, ['admin', 'manager'], true)) {
            return;
        }
        event(new UserRegistered($user));
        $role = $user->role === 'customer' ? 'مشتری' : 'نماینده';
        NotificationService::admins('کاربر جدید ساخته شد', "{$role} «{$user->name}".(($user->phone ?? $user->email) ? ' / '.($user->phone ?? $user->email) : '').' ثبت شد.', 'user.created', $user->role === 'customer' ? route('admin.users.index') : route('admin.managers.list'), ['user_id' => $user->id]);
        if ($user->role === 'agent' || $user->role === 'sub_agent') {
            NotificationService::send($user, 'حساب نمایندگی شما ایجاد شد', 'حساب نمایندگی شما با موفقیت ایجاد شد.', 'user.created', route('reseller.dashboard'));
        }
    }

    public function updated(User $user): void
    {
        if ($user->wasChanged('is_active')
            && (int) $user->is_active === 0
            && (int) $user->getOriginal('is_active') === 1) {
            event(new UserBlocked($user));
        }

        if ($user->wasChanged('role')) {
            $oldRole = (string) $user->getOriginal('role');

            if ($oldRole !== '' && $oldRole !== (string) $user->role) {
                event(new UserRoleChanged($user, $oldRole));
            }
        }
    }
}
