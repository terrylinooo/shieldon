<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * What an audit log entry records: "<resource>.<what happened>". The
 * resource is a row of the permission matrix (rules, users, ...), or
 * "session" and "account" for signing in and a person's own password and
 * second factor.
 */
enum AuditEvent: string
{
    case Login = 'session.login';
    case LoginFailed = 'session.login_failed';
    case TwoFactorFailed = 'session.two_factor_failed';
    case Confirmed = 'session.confirm';
    case ConfirmFailed = 'session.confirm_failed';
    case Logout = 'session.logout';

    case PasswordChanged = 'account.password';
    case TwoFactorEnabled = 'account.two_factor_enabled';
    case TwoFactorSetupFailed = 'account.two_factor_setup_failed';
    case TwoFactorDisabled = 'account.two_factor_disabled';
    case RecoveryCodesRegenerated = 'account.recovery_codes';

    case UserCreated = 'users.create';
    case UserUpdated = 'users.update';
    case UserPasswordSet = 'users.password';
    case UserTwoFactorReset = 'users.two_factor_reset';
    case UserDeleted = 'users.delete';
    case TwoFactorPolicyChanged = 'users.two_factor_policy';

    case ApiKeyCreated = 'api_keys.create';
    case ApiKeyRevoked = 'api_keys.delete';
    case ApiKeyRefused = 'api_keys.refused';

    case ApprovalRequested = 'approvals.request';
    case ApprovalApproved = 'approvals.approve';
    case ApprovalRejected = 'approvals.reject';
    case ApprovalFailed = 'approvals.approve_failed';

    case RuleCreated = 'rules.create';
    case RuleUpdated = 'rules.update';
    case RuleDeleted = 'rules.delete';
    case BanRefused = 'rules.ban_refused';

    case ComponentCreated = 'components.create';
    case ComponentUpdated = 'components.update';
    case ComponentDeleted = 'components.delete';
    case PipelineArranged = 'components.arrange';
    case PipelineReset = 'components.reset';

    case SettingsUpdated = 'settings.update';
    case LogoUpdated = 'settings.logo_update';
    case LogoDeleted = 'settings.logo_delete';

    case CredentialsUpdated = 'edge_credentials.update';

    case EdgeSync = 'edge.sync';
    case BlocklistAdded = 'edge.blocklist_add';
    case BlocklistRemoved = 'edge.blocklist_remove';
    case RangesAdded = 'edge.ranges_add';
    case RangesRemoved = 'edge.ranges_remove';
    case RangesReset = 'edge.ranges_reset';
    case RangesRefreshed = 'edge.ranges_refresh';

    /**
     * The part before the dot: what the entry is about, for the filter.
     */
    public function resource(): string
    {
        return explode('.', $this->value, 2)[0];
    }

    /**
     * The resources in the order the panel lists them.
     *
     * @return list<string>
     */
    public static function resources(): array
    {
        return array_values(array_unique(array_map(static fn (self $event): string => $event->resource(), self::cases())));
    }
}
