<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * The parts of Shieldon a person or a key may be allowed to use: the rows
 * of the permission matrix. Each takes the actions actions() lists;
 * "resource:action" (rules:create) is the permission string.
 */
enum AccessResource: string
{
    case Dashboard = 'dashboard';

    case Rules = 'rules';

    case Logs = 'logs';

    /** The edge status, blocklists and ranges. */
    case Edge = 'edge';

    /** The edge firewalls' credentials: written, never read back ("set" or "not set"). */
    case EdgeCredentials = 'edge_credentials';

    case Settings = 'settings';

    /** The panel's own accounts; only Owners ever manage them. */
    case Users = 'users';

    case ApiKeys = 'api_keys';

    case Audit = 'audit';

    /** What an AI agent's key asked to change and a person must approve first (approve and reject are updates). */
    case Approvals = 'approvals';

    /**
     * @return list<AccessAction>
     */
    public function actions(): array
    {
        return match ($this) {
            self::Dashboard, self::Audit => [AccessAction::View],
            self::Rules, self::Users, self::ApiKeys => [AccessAction::View, AccessAction::Create, AccessAction::Update, AccessAction::Delete],
            self::Logs => [AccessAction::View, AccessAction::Export],
            self::Edge => [AccessAction::View, AccessAction::Create, AccessAction::Update, AccessAction::Delete, AccessAction::Sync, AccessAction::Test],
            self::EdgeCredentials, self::Settings, self::Approvals => [AccessAction::View, AccessAction::Update],
        };
    }

    public function permission(AccessAction $action): string
    {
        return $this->value.':'.$action->value;
    }
}
