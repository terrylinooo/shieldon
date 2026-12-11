export type RuleType = 'allow' | 'deny' | 'temporary_deny';
export type LogAction = 'allow' | 'deny' | 'challenge' | 'queue';

export const REASONS = [
  'ip_allowed',
  'trusted_bot',
  'ip_denied',
  'user_agent_denied',
  'header_denied',
  'rdns_denied',
  'fake_trusted_bot',
  'manual_ban',
  'secondly_limit',
  'minutely_limit',
  'hourly_limit',
  'daily_limit',
  'missing_js_cookie',
  'missing_referer',
  'too_many_sessions',
  'online_limit_reached',
  'custom_rule',
] as const;

export type Reason = (typeof REASONS)[number];

export interface Rule {
  ip: string;
  type: RuleType;
  reason: Reason;
  created_at: string;
  expires_at: string | null;
  seconds_left: number | null;
  attempts: number;
  last_attempt_at: string | null;
  /** Where a permanent ban stands at the edge; null when it is not pushed or no edge is configured. */
  edge?: RuleEdge | null;
}

export type EdgeExclusion = 'reserved' | 'never_block' | 'allowed' | 'trusted_bot' | 'unsupported';

export interface RuleEdge {
  state: 'synced' | 'partial' | 'pending' | 'excluded';
  reason: EdgeExclusion | null;
  /** Each configured provider by name, in the configured order. */
  providers: Record<string, 'synced' | 'pending' | 'excluded'>;
}

/** The last recorded sync of one edge provider. */
export interface EdgeSync {
  name: string;
  provider: string;
  synced_at: string;
  succeeded: boolean;
  added: number;
  removed: number;
  unchanged: number;
  duplicates: number;
  excluded: Partial<Record<EdgeExclusion, number>>;
  over_cap: number;
  /** The entries the provider held after the sync; null when it could not be read. */
  held: number | null;
  error: string | null;
}

export interface EdgeOverview {
  drivers: string[];
  dry_run: boolean;
  max_entries: number;
  /** Why a driver (or the whole section, as "edge") cannot be built, by name. */
  problems: Record<string, string>;
  /** Null when the sync state cannot be read. */
  syncs: EdgeSync[] | null;
  /** The edge the client IP is read behind (shieldon.trusted_proxies.preset); config only. */
  trusted_proxy?: string | null;
}

/** A connection test: the provider's list read, nothing changed. */
export type EdgeTestResult = { ok: true; provider: string; held: number } | { ok: false; provider: string; message: string };

export interface EdgeSyncQueued {
  /** False when a sync was queued already and has not started. */
  queued: boolean;
  dry_run: boolean;
}

export interface LogEntry {
  id: number | null;
  ip: string;
  action: LogAction;
  reason: Reason | null;
  detail: string | null;
  method: string;
  path: string;
  user_agent: string;
  occurred_at: string;
}

export interface Paging {
  total: number;
  page: number;
  per_page: number;
  last_page: number;
}

export interface Page<T> {
  data: T[];
  meta: Paging;
}

export type ActionCounts = Record<LogAction, number>;

export interface Dashboard {
  stats: {
    generated_at: string;
    days: number;
    rules: Record<RuleType, number>;
    last_day: ActionCounts;
    period: ActionCounts;
    daily: { since: string; count: number }[];
  };
  status: {
    enabled: boolean;
    stages: string[];
    captcha_driver: string | null;
    temporary_ban_seconds: number | null;
    escalation: boolean | null;
    logs: boolean;
  };
}

export type SettingType = 'bool' | 'int' | 'nullable_int' | 'string' | 'nullable_string' | 'strings' | 'ip_ranges' | 'names' | 'secret';

export type SettingValue = boolean | number | string | string[] | null;

export interface Setting {
  key: string;
  type: SettingType;
  min: number | null;
  max: number | null;
  choices: string[];
  suggestions: string[];
  value: SettingValue;
  default: SettingValue;
  stored: boolean;
  /** A credential only (value and default are then null): whether the value in force holds one. */
  set?: boolean;
  /** A credential only: whether the configuration's value holds one. */
  default_set?: boolean;
}

export interface RuleInput {
  type: 'allow' | 'deny';
  seconds: number | null;
}

export interface LogFilters {
  ip?: string;
  action?: LogAction;
  reason?: Reason;
  since?: string;
  until?: string;
  page?: number;
}

/** The logo at the top left, as the shell and the logo endpoints give it. */
export interface LogoState {
  /** The logo to show; null for Shieldon's own. */
  url: string | null;
  /** Whether a logo was uploaded on the Settings screen. */
  custom: boolean;
  /** The largest file the server takes. */
  max_bytes: number;
}
