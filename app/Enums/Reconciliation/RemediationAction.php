<?php

namespace App\Enums\Reconciliation;

enum RemediationAction: string
{
    case DeleteServerPeer = "DELETE_SERVER_PEER";
    case RecreateServerPeer = "RECREATE_SERVER_PEER";
    case DisableServerPeer = "DISABLE_SERVER_PEER";
    case EnableServerPeer = "ENABLE_SERVER_PEER";
    case DisableDatabaseService = "DISABLE_DATABASE_SERVICE";
    case SyncDatabaseMetadata = "SYNC_DATABASE_METADATA";
    case UpdateSpeedLimit = "UPDATE_SPEED_LIMIT";
    case SyncDatabaseServer = "SYNC_DATABASE_SERVER";
    case ChangeServer = "CHANGE_SERVER";
    case MarkForReview = "MARK_FOR_REVIEW";
    case IgnoreIssue = "IGNORE_ISSUE";
    case ResolveManually = "RESOLVE_MANUALLY";
    case RestoreIssue = "RESTORE_ISSUE";
    case AddNote = "ADD_NOTE";

    public function label(): string
    {
        return match ($this) {
            self::DeleteServerPeer => "حذف Peer از سرور",
            self::RecreateServerPeer => "ایجاد مجدد Peer روی سرور",
            self::DisableServerPeer => "غیرفعال‌سازی Peer روی سرور",
            self::EnableServerPeer => "فعال‌سازی Peer روی سرور",
            self::DisableDatabaseService => "غیرفعال‌سازی سرویس در دیتابیس",
            self::SyncDatabaseMetadata => "همگام‌سازی اطلاعات دیتابیس از سرور",
            self::UpdateSpeedLimit => "اصلاح محدودیت سرعت",
            self::SyncDatabaseServer => "انتقال رکورد دیتابیس به این سرور",
            self::ChangeServer => "تغییر سرور مقصد",
            self::MarkForReview => "علامت‌گذاری برای بررسی بعدی",
            self::IgnoreIssue => "نادیده گرفتن مغایرت",
            self::ResolveManually => "ثبت رفع دستی",
            self::RestoreIssue => "بازگرداندن به لیست بررسی",
            self::AddNote => "ثبت یادداشت مدیریتی",
        };
    }

    public function isDestructive(): bool
    {
        return match ($this) {
            self::DeleteServerPeer, self::DisableDatabaseService, self::DisableServerPeer, self::ChangeServer => true,
            default => false,
        };
    }

    public function touchesServer(): bool
    {
        return match ($this) {
            self::DeleteServerPeer, self::RecreateServerPeer, self::DisableServerPeer,
            self::EnableServerPeer, self::SyncDatabaseMetadata, self::UpdateSpeedLimit, self::ChangeServer => true,
            default => false,
        };
    }

    public function requiresConfirmation(): bool
    {
        return $this->isDestructive() || in_array($this, [self::RecreateServerPeer, self::SyncDatabaseMetadata, self::SyncDatabaseServer, self::EnableServerPeer], true);
    }

    /** @return array<int, self> */
    public static function serverActions(): array
    {
        return array_values(array_filter(self::cases(), fn (self $a) => $a->touchesServer()));
    }
}

