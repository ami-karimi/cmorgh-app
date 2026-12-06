<?php

namespace App\Enums\Reconciliation;

enum IssueType: string
{
    // Presence
    case ServerOnlyPeer = "SERVER_ONLY_PEER";
    case DatabaseOnlyPeer = "DATABASE_ONLY_PEER";
    case DatabaseDisabledServerActive = "DATABASE_DISABLED_SERVER_ACTIVE";
    case DatabaseActiveServerDisabled = "DATABASE_ACTIVE_SERVER_DISABLED";

    // Peer identity
    case PublicKeyMismatch = "PUBLIC_KEY_MISMATCH";
    case IpMismatch = "IP_MISMATCH";
    case AllowedIpsMismatch = "ALLOWED_IPS_MISMATCH";
    case PeerOnWrongServer = "PEER_ON_WRONG_SERVER";
    case SupersededServerPeer = "SUPERSEDED_SERVER_PEER";
    case MissingPeerMetadata = "MISSING_PEER_METADATA";
    case InvalidPeerData = "INVALID_PEER_DATA";

    // Duplicates and conflicts
    case DuplicatePublicKey = "DUPLICATE_PUBLIC_KEY";
    case IpConflict = "IP_CONFLICT";
    case MultiplePeersSameIdentity = "MULTIPLE_PEERS_SAME_IDENTITY";

    // Ownership
    case OrphanedDatabasePeer = "ORPHANED_DATABASE_PEER";
    case ServiceWithoutOwner = "SERVICE_WITHOUT_OWNER";

    // Service state
    case ExpiredServicePeerActive = "EXPIRED_SERVICE_PEER_ACTIVE";
    case QuotaExhaustedPeerActive = "QUOTA_EXHAUSTED_PEER_ACTIVE";
    case QuotaAvailablePeerDisabled = "QUOTA_AVAILABLE_PEER_DISABLED";
    case InvalidUsageValue = "INVALID_USAGE_VALUE";
    case UsageMismatch = "USAGE_MISMATCH";
    case SpeedLimitMismatch = "SPEED_LIMIT_MISMATCH";

    public function label(): string
    {
        return match ($this) {
            self::ServerOnlyPeer => "Peer فقط روی سرور",
            self::DatabaseOnlyPeer => "Peer فقط در دیتابیس",
            self::DatabaseDisabledServerActive => "دیتابیس غیرفعال، سرور فعال",
            self::DatabaseActiveServerDisabled => "دیتابیس فعال، سرور غیرفعال",
            self::PublicKeyMismatch => "اختلاف Public Key",
            self::IpMismatch => "اختلاف IP",
            self::AllowedIpsMismatch => "اختلاف Allowed IPs",
            self::PeerOnWrongServer => "Peer روی سرور اشتباه",
            self::SupersededServerPeer => "Peer قدیمی جایگزین‌شده",
            self::MissingPeerMetadata => "اطلاعات ناقص برای ساخت Peer",
            self::InvalidPeerData => "اطلاعات Peer نامعتبر",
            self::DuplicatePublicKey => "Public Key تکراری",
            self::IpConflict => "تداخل IP",
            self::MultiplePeersSameIdentity => "چند Peer با شناسه یکسان",
            self::OrphanedDatabasePeer => "Peer بدون مالک معتبر",
            self::ServiceWithoutOwner => "سرویس بدون مالک",
            self::ExpiredServicePeerActive => "سرویس منقضی با Peer فعال",
            self::QuotaExhaustedPeerActive => "حجم تمام‌شده با Peer فعال",
            self::QuotaAvailablePeerDisabled => "حجم باقی‌مانده با Peer غیرفعال",
            self::InvalidUsageValue => "مقدار حجم نامعتبر",
            self::UsageMismatch => "اختلاف آمار مصرف دیتابیس و سرور",
            self::SpeedLimitMismatch => "اختلاف محدودیت سرعت",
        };
    }

    public function severity(): IssueSeverity
    {
        return match ($this) {
            self::ServerOnlyPeer, self::DatabaseOnlyPeer, self::DatabaseDisabledServerActive,
            self::PublicKeyMismatch, self::PeerOnWrongServer, self::DuplicatePublicKey,
            self::IpConflict, self::OrphanedDatabasePeer, self::ServiceWithoutOwner,
            self::ExpiredServicePeerActive, self::QuotaExhaustedPeerActive => IssueSeverity::Critical,
            self::UsageMismatch => IssueSeverity::Info,
            default => IssueSeverity::Warning,
        };
    }

    public function category(): string
    {
        return match ($this) {
            self::ServerOnlyPeer, self::DatabaseOnlyPeer, self::DatabaseDisabledServerActive,
            self::DatabaseActiveServerDisabled => "presence",
            self::PublicKeyMismatch, self::IpMismatch, self::AllowedIpsMismatch,
            self::PeerOnWrongServer, self::MissingPeerMetadata, self::InvalidPeerData => "identity",
            self::DuplicatePublicKey, self::IpConflict, self::MultiplePeersSameIdentity => "duplicates",
            self::OrphanedDatabasePeer, self::ServiceWithoutOwner, self::SupersededServerPeer => "ownership",
            default => "state",
        };
    }

    /** @return array<int, RemediationAction> */
    public function allowedActions(): array
    {
        $ignore = [RemediationAction::MarkForReview, RemediationAction::IgnoreIssue];

        return match ($this) {
            self::ServerOnlyPeer => [RemediationAction::DeleteServerPeer, ...$ignore],
            self::DatabaseOnlyPeer => [RemediationAction::RecreateServerPeer, RemediationAction::ChangeServer, RemediationAction::DisableDatabaseService, ...$ignore],
            self::DatabaseDisabledServerActive => [RemediationAction::DisableServerPeer, RemediationAction::DeleteServerPeer, ...$ignore],
            self::DatabaseActiveServerDisabled => [RemediationAction::EnableServerPeer, RemediationAction::DisableDatabaseService, ...$ignore],
            self::PublicKeyMismatch => [RemediationAction::DisableServerPeer, ...$ignore],
            self::IpMismatch => [RemediationAction::SyncDatabaseMetadata, RemediationAction::DisableServerPeer, ...$ignore],
            self::AllowedIpsMismatch => [RemediationAction::DisableServerPeer, ...$ignore],
            self::PeerOnWrongServer => [
                RemediationAction::DisableServerPeer,
                RemediationAction::DeleteServerPeer,
                RemediationAction::SyncDatabaseServer,
                ...$ignore,
            ],
            self::SupersededServerPeer => [RemediationAction::DeleteServerPeer, ...$ignore],
            self::OrphanedDatabasePeer => [...$ignore],
            self::ExpiredServicePeerActive, self::QuotaExhaustedPeerActive => [
                RemediationAction::DisableServerPeer,
                RemediationAction::DeleteServerPeer,
                RemediationAction::DisableDatabaseService,
                ...$ignore,
            ],
            self::QuotaAvailablePeerDisabled => [RemediationAction::EnableServerPeer, RemediationAction::DisableDatabaseService, ...$ignore],
            self::SpeedLimitMismatch => [RemediationAction::UpdateSpeedLimit, ...$ignore],
            default => $ignore,
        };
    }

    public function recommendedAction(): RemediationAction
    {
        return match ($this) {
            self::ServerOnlyPeer => RemediationAction::DeleteServerPeer,
            self::DatabaseOnlyPeer => RemediationAction::RecreateServerPeer,
            self::DatabaseDisabledServerActive => RemediationAction::DisableServerPeer,
            self::DatabaseActiveServerDisabled => RemediationAction::EnableServerPeer,
            self::PublicKeyMismatch => RemediationAction::DisableServerPeer,
            self::IpMismatch => RemediationAction::SyncDatabaseMetadata,
            self::PeerOnWrongServer => RemediationAction::DisableServerPeer,
            self::SupersededServerPeer => RemediationAction::DeleteServerPeer,
            self::ExpiredServicePeerActive, self::QuotaExhaustedPeerActive => RemediationAction::DisableServerPeer,
            self::QuotaAvailablePeerDisabled => RemediationAction::EnableServerPeer,
            self::SpeedLimitMismatch => RemediationAction::UpdateSpeedLimit,
            default => RemediationAction::MarkForReview,
        };
    }

    public function isFixable(): bool
    {
        return (bool) array_filter($this->allowedActions(), fn (RemediationAction $a) => $a->touchesServer() || in_array($a, [RemediationAction::DisableDatabaseService, RemediationAction::SyncDatabaseServer], true));
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }
        return $out;
    }
}

