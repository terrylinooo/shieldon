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
  'honeypot',
  'scan_probe',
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

/** Which part of a provider's blocklist to list. */
export type BlocklistView = 'held' | 'pending' | 'excluded';

/** One entry of a provider's blocklist. */
export interface BlocklistItem {
  /** As the provider holds it, or would. */
  cidr: string;
  /** The same, without the prefix of a single address. */
  address: string;
  /** kept / removing: held after the last sync, and what the next sync does with it. */
  status: 'kept' | 'removing' | 'pending' | 'excluded';
  /** Why it is kept off or removed. */
  reason: EdgeExclusion | 'over_cap' | 'no_ban' | null;
  /** The permanent ban it stands for, if any. */
  rule: Rule | null;
}

export interface BlocklistPage {
  data: BlocklistItem[];
  meta: Paging & {
    name: string;
    provider: string;
    view: BlocklistView;
    counts: { held: number; pending: number; excluded: number; removing: number };
    over_cap: number;
    max_entries: number;
    dry_run: boolean;
    sync_on_change: boolean;
    /** A sync is queued and has not started. */
    sync_queued: boolean;
    /** The last sync the list reflects; null before the first. */
    sync: EdgeSync | null;
  };
}

export interface BlocklistRemoved {
  /** Bans lifted, and addresses that had none (keep_ban false). */
  lifted?: string[];
  missing?: string[];
  /** Addresses added to never_block, and the list now (keep_ban true). */
  kept_off?: string[];
  never_block?: string[];
  sync_on_change: boolean;
}

/** One edge network's ranges, as the trusted-proxy presets read them. */
export interface EdgeRangesSummary {
  edge: string;
  label: string;
  /** The preset in shieldon.trusted_proxies.preset. */
  active: boolean;
  /** From the copy in the database rather than the ranges Shieldon ships. */
  refreshed: boolean;
  /** When an administrator last changed them, if ever. */
  edited: string | null;
  updated: string;
  source: string;
  /** Why the copy in the database cannot be used. */
  problem: string | null;
  ipv4: number;
  ipv6: number;
  /** The panel can fetch the provider's list. */
  refreshable: boolean;
  /** Where the provider publishes its list, if anywhere. */
  published: string | null;
}

export interface EdgeRangesOverview {
  preset: string | null;
  edges: EdgeRangesSummary[];
}

export interface EdgeRangeList {
  data: string[];
  meta: Paging & { edge: EdgeRangesSummary };
}

export interface EdgeRangeCheck {
  ip: string;
  inside: boolean;
  range: string | null;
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
  /** The inspection stage whose option it is: shown on that stage's card of the Components page. */
  stage?: string | null;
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

/** What the audit log records, as "<resource>.<what happened>" (AuditEvent on the server). */
export const AUDIT_EVENTS = [
  'session.login',
  'session.login_failed',
  'session.two_factor_failed',
  'session.confirm',
  'session.confirm_failed',
  'session.logout',
  'account.password',
  'account.two_factor_enabled',
  'account.two_factor_setup_failed',
  'account.two_factor_disabled',
  'account.recovery_codes',
  'users.create',
  'users.update',
  'users.password',
  'users.two_factor_reset',
  'users.delete',
  'users.two_factor_policy',
  'api_keys.create',
  'api_keys.delete',
  'api_keys.refused',
  'approvals.request',
  'approvals.approve',
  'approvals.reject',
  'approvals.approve_failed',
  'rules.create',
  'rules.update',
  'rules.delete',
  'rules.ban_refused',
  'components.create',
  'components.update',
  'components.delete',
  'components.arrange',
  'components.reset',
  'settings.update',
  'settings.logo_update',
  'settings.logo_delete',
  'edge_credentials.update',
  'edge.sync',
  'edge.blocklist_add',
  'edge.blocklist_remove',
  'edge.ranges_add',
  'edge.ranges_remove',
  'edge.ranges_reset',
  'edge.ranges_refresh',
] as const;

export type AuditEvent = (typeof AUDIT_EVENTS)[number];

/** The part of each event before the dot, in the order the events list them. */
export const AUDIT_RESOURCES = [...new Set(AUDIT_EVENTS.map((event) => event.slice(0, event.indexOf('.'))))];

export type AuditActorType = 'account' | 'app_user' | 'api_key' | 'console' | 'guest';

/** One entry of the audit log; it never holds a secret. */
export interface AuditEntry {
  id: number;
  actor: { type: AuditActorType; id: string | null; name: string };
  /** An AuditEvent, or one a newer server records. */
  event: string;
  resource: string;
  target: string | null;
  before: Record<string, unknown> | null;
  after: Record<string, unknown> | null;
  ip: string | null;
  user_agent: string | null;
  created_at: string;
}

export interface AuditFilters {
  actor?: string;
  resource?: string;
  event?: string;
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

export type Role = 'owner' | 'admin' | 'operator' | 'viewer';

/** One of the panel's own accounts, without anything secret. */
export interface Account {
  id: number;
  username: string;
  name: string;
  role: Role;
  /** "resource:action" strings, such as "rules:create". */
  permissions: string[];
  /** Whether the permissions differ from the role's preset. */
  custom: boolean;
  two_factor: boolean;
  last_login_at: string | null;
  last_login_ip: string | null;
  created_at: string;
}

export type AuthMode = 'shieldon' | 'gate';

/** Who is signed in, from GET auth/session and the sign-in endpoints. */
export interface Session {
  mode: AuthMode;
  /** two_factor: the password was right and a code comes next; two_factor_setup: a second factor must be set up first. */
  state: 'guest' | 'two_factor' | 'two_factor_setup' | 'signed_in';
  /** Null in gate mode, where the app's user is signed in. */
  user: Account | null;
  /** Gate mode: the app's signed-in user, for the account menu (null for a guest the gate lets in). */
  app_user?: { name: string; detail: string | null } | null;
  permissions: string[];
  /** No Owner yet: shieldon:admin create comes first. */
  setup_required: boolean;
  session_minutes: number;
  csrf_token: string | null;
}

export interface AccountDetails {
  data: Account;
  two_factor: { enabled: boolean; required: boolean; recovery_left: number };
}

/** A new TOTP secret and its otpauth URI, shown once on the setup screen. */
export interface TwoFactorSecret {
  secret: string;
  uri: string;
}

export type AccessResource =
  | 'dashboard'
  | 'rules'
  | 'logs'
  | 'edge'
  | 'edge_credentials'
  | 'settings'
  | 'components'
  | 'users'
  | 'api_keys'
  | 'approvals'
  | 'audit'
  | 'system';

export type AccessAction = 'view' | 'create' | 'update' | 'delete' | 'export' | 'sync' | 'test';

export interface MatrixRow {
  resource: AccessResource;
  actions: AccessAction[];
  /** Users: only Owners hold these. */
  owner_only: boolean;
}

export interface UsersOverview {
  data: Account[];
  matrix: MatrixRow[];
  /** Each role's preset. */
  roles: Record<Role, string[]>;
  policy: { roles: Role[] };
}

export interface AccountInput {
  name: string;
  role: Role;
  /** Null for the role's preset. */
  permissions: string[] | null;
}

/** A key of the REST API, without its secret. */
export interface ApiKey {
  id: number;
  /** "shd_" and the key's public id: how the key is told apart. */
  prefix: string;
  name: string;
  /** The account that made it; null once that account is deleted, which stops the key. */
  account: { id: number; username: string; name: string } | null;
  scopes: string[];
  /** What it may do today: its scopes its account still holds; empty once it cannot be used. */
  permissions: string[];
  /** Addresses and ranges it may be used from; empty for any. */
  allowed_ips: string[];
  /** Requests a minute; null for the default. */
  rate_limit: number | null;
  /** Whether its writes wait, through the MCP server, for a person's approval; such a key only reads on the REST API. */
  requires_approval: boolean;
  /** Bans it may make an hour; null for the default. */
  bans_per_hour: number | null;
  /** Null: never expires. */
  expires_at: string | null;
  expired: boolean;
  last_used_at: string | null;
  last_used_ip: string | null;
  created_at: string;
}

export interface ApiKeysOverview {
  data: ApiKey[];
  /** The scopes the signed-in account may give a key, as rows of the matrix. */
  matrix: MatrixRow[];
  limits: {
    default_days: number;
    max_days: number;
    /** Whether this account may make a key that never expires (Owners). */
    never: boolean;
    default_rate_limit: number;
    max_rate_limit: number;
    max_allowed_ips: number;
    default_bans_per_hour: number;
    max_bans_per_hour: number;
  };
  /** How to connect an AI agent to the MCP server. */
  mcp: McpInfo;
}

/**
 * available: on, with laravel/mcp installed. disabled: turned off with
 * SHIELDON_MCP_ENABLED=false. not_installed: laravel/mcp is missing.
 * not_routed: on and installed, but the cached routes were made without
 * /mcp (php artisan route:cache again).
 */
export type McpStatus = 'available' | 'disabled' | 'not_installed' | 'not_routed';

/** A tool of the MCP server and the scopes a key needs for it. */
export interface McpToolInfo {
  name: string;
  scopes: string[];
  /** Whether it changes something (and so may wait for approval). */
  writes: boolean;
}

export interface McpInfo {
  status: McpStatus;
  /** The endpoint's absolute URL, given even when it is not there. */
  url: string;
  tools: McpToolInfo[];
}

export interface ApiKeyInput {
  name: string;
  scopes: string[];
  expires_in_days: number | null;
  never_expires: boolean;
  allowed_ips: string[];
  rate_limit: number | null;
  requires_approval: boolean;
  bans_per_hour: number | null;
}

/** A new key: its token is in this answer only. */
export interface NewApiKey {
  data: ApiKey;
  token: string;
}

/** The writes an AI agent may ask for through the MCP server. */
export type AgentTool = 'ban_ip' | 'unban_ip' | 'sync_edge';

/** expired: still pending on the server, but past expires_at. failed: approved, but it could no longer be made. */
export type ApprovalStatus = 'pending' | 'approved' | 'rejected' | 'failed' | 'expired';

/** A write an agent asked for with a key whose writes need a person's approval. */
export interface Approval {
  id: number;
  tool: AgentTool;
  /** The permission the write needs, which the person approving must hold too. */
  permission: string;
  arguments: Record<string, unknown>;
  /** Why the agent asks, in its own words. */
  note: string | null;
  status: ApprovalStatus;
  /** What was done once approved, or { error } when it could not be. */
  result: Record<string, unknown> | null;
  key: { prefix: string; name: string; account_id: number | null };
  ip: string | null;
  user_agent: string | null;
  decided_by: string | null;
  decided_at: string | null;
  expires_at: string;
  created_at: string;
  /** Whether the signed-in person may approve it now. */
  can_approve: boolean;
}

export interface ApprovalsPage {
  data: Approval[];
  meta: Paging & { waiting: number };
}

/** The panel pages a row of the System page can be changed on. */
export type SystemPageLink = 'settings' | 'components' | 'edge' | 'users' | 'api_keys';

/**
 * A row of the System page. kind "secret": value is only whether it is
 * set; "status": a word such as available, ready or off.
 */
export interface SystemRow {
  /** What it is (mcp, debug...), or the variable's name among the variables. */
  id: string;
  value: string | number | boolean | null;
  kind: 'text' | 'number' | 'bool' | 'status' | 'secret';
  /** The config key, such as shieldon.mcp.enabled. */
  config: string | null;
  /** The environment variable config/shieldon.php reads it from. */
  env: string | null;
  page: SystemPageLink | null;
  /** A value stored from the panel is in force over the configuration. */
  stored: boolean;
  /** The command that changes it. */
  command: string | null;
}

export type HealthStatus = 'ok' | 'warn' | 'fail' | 'skip';

/** A check of shieldon:doctor; an empty label continues the one before. */
export interface HealthCheck {
  label: string;
  status: HealthStatus;
  detail: string;
}

/**
 * Whether every server sees a store's data: shared (redis, memcached,
 * database, dynamodb), single_server (file, apc, octane), per_request
 * (array, null: counters never trip), uncached (the settings are read on
 * every request), database, custom (the app's own binding), unknown (a
 * driver Shieldon does not know) or undefined (no such store or connection).
 */
export type StorageStatus = 'shared' | 'single_server' | 'per_request' | 'uncached' | 'database' | 'custom' | 'unknown' | 'undefined';

export type StorageId = 'counters' | 'rules' | 'logs' | 'settings' | 'settings_cache';

/** Where a kind of data is kept: a cache store or the database, or the class the app bound in its place. */
export interface StorageEntry {
  id: StorageId;
  type: 'cache' | 'database';
  /** The cache store or the database connection. */
  store: string | null;
  driver: string | null;
  table: string | null;
  class: string | null;
  status: StorageStatus;
  config: string;
}

export interface SystemInfo {
  install: SystemRow[];
  features: SystemRow[];
  variables: SystemRow[];
  storage: StorageEntry[];
  health: {
    /** Whether the edge firewalls were asked for their lists. */
    network: boolean;
    counts: Record<HealthStatus, number>;
    checks: HealthCheck[];
  };
  /** The configuration file the variables were read from. */
  config_file: string | null;
}

/**
 * available: on. disabled: turned off with SHIELDON_API_ENABLED=false.
 * not_routed: the cached routes were made without it. gate: gate mode,
 * where there are no keys and so no API.
 */
export type ApiStatus = 'available' | 'disabled' | 'not_routed' | 'gate';

/** A JSON Schema, as far as the API docs show one. */
export interface JsonSchema {
  $ref?: string;
  type?: string | string[];
  description?: string;
  enum?: unknown[];
  default?: unknown;
  format?: string;
  example?: unknown;
  examples?: unknown[];
  items?: JsonSchema;
  properties?: Record<string, JsonSchema> | [];
  required?: string[];
  additionalProperties?: JsonSchema | boolean;
  minimum?: number;
  maximum?: number;
  minLength?: number;
  maxLength?: number;
  minItems?: number;
  maxItems?: number;
}

/** A tool of the MCP server, as the server itself defines it. */
export interface McpDocTool extends McpToolInfo {
  title: string;
  description: string;
  /** Takes dry_run, to say what it would do. */
  dry_run: boolean;
  /** Waits for a person's approval when the key's writes need one. */
  approval: boolean;
  /** Null when this Laravel has no JSON Schema builder. */
  input_schema: JsonSchema | null;
}

export interface McpDocs extends McpInfo {
  installed: boolean;
  transport: string;
  /** What the server tells an agent when it connects. */
  instructions: string;
  /** Whether the input schemas could be built. */
  schemas: boolean;
  tools: McpDocTool[];
  /** What no key may ban (BanRefusal). */
  hard_limits: string[];
}

export interface ApiDocs {
  api: { status: ApiStatus; url: string; version: string };
  mcp: McpDocs;
}

export interface OpenApiParameter {
  $ref?: string;
  name?: string;
  in?: string;
  required?: boolean;
  description?: string;
  schema?: JsonSchema;
}

/** A body of one media type, with an answer or request as the API gives it. */
export interface OpenApiMedia {
  schema?: JsonSchema;
  example?: unknown;
  /** Each kind of answer, by name, when there is more than one. */
  examples?: Record<string, { summary?: string; value?: unknown }>;
}

export interface OpenApiResponse {
  $ref?: string;
  description?: string;
  content?: Record<string, OpenApiMedia>;
}

export interface OpenApiOperation {
  tags?: string[];
  operationId?: string;
  summary?: string;
  description?: string;
  'x-shieldon-permission'?: string;
  parameters?: OpenApiParameter[];
  requestBody?: { required?: boolean; content?: Record<string, OpenApiMedia> };
  responses?: Record<string, OpenApiResponse>;
}

export type OpenApiPathItem = { parameters?: OpenApiParameter[] } & Partial<Record<'get' | 'post' | 'put' | 'patch' | 'delete', OpenApiOperation>>;

/** The REST API's OpenAPI 3.1 document, as far as the docs read it. */
export interface OpenApiDocument {
  openapi: string;
  info: { title: string; version: string; summary?: string; description?: string };
  servers?: { url: string }[];
  tags?: { name: string; description?: string }[];
  paths: Record<string, OpenApiPathItem>;
  components?: {
    parameters?: Record<string, OpenApiParameter>;
    responses?: Record<string, OpenApiResponse>;
    schemas?: Record<string, JsonSchema>;
  };
}

/** What a stage of the inspection pipeline is: a rule decides from what is known, a filter counts. */
export type StageKind = 'rule' | 'filter' | 'custom';

/** Where a stage comes from: Shieldon, the app's own PHP, or built in the panel. */
export type StageSource = 'builtin' | 'app' | 'panel';

/** What a stage costs on a request, cheapest first. */
export type StageCost = 'memory' | 'database' | 'counters' | 'dns';

/** One stage of the inspection pipeline, in the order it runs. */
export interface PipelineStage {
  /** "ip", an app stage's own id or its class name, "component:12". */
  id: string;
  name: string;
  description: string;
  kind: StageKind;
  source: StageSource;
  class: string | null;
  component: number | null;
  enabled: boolean;
  /** Whether the stage says what it is (DescribedStage); one that does not is never judged. */
  described: boolean;
  verdicts: LogAction[];
  cost: StageCost | null;
  /** The keys of the settings that are its options. */
  settings: string[];
  /** An app stage's own name and description in other languages. */
  translations: Record<string, { name?: string; description?: string }>;
}

export type ConditionField = 'path' | 'method' | 'header' | 'user_agent' | 'ip';

export type ConditionOperator = 'equals' | 'prefix' | 'glob' | 'contains' | 'present' | 'in_range';

export interface ComponentCondition {
  field: ConditionField;
  operator: ConditionOperator;
  value: string;
  /** The header's name, for a header condition only. */
  header: string | null;
  negate: boolean;
}

export type ComponentMatch = 'all' | 'any';

export type ComponentAction = 'allow' | 'deny' | 'challenge';

export interface ComponentInput {
  name: string;
  description: string;
  match: ComponentMatch;
  action: ComponentAction;
  conditions: ComponentCondition[];
}

/** A component built in the panel; its place and switch are the pipeline's. */
export interface PipelineComponent extends ComponentInput {
  id: number;
  /** Its id in the pipeline: "component:<id>". */
  stage: string;
  enabled: boolean;
}

export type OrderProblem =
  | 'allow_after_filter'
  | 'custom_allow_after_filter'
  | 'manual_rules_shadowed'
  | 'bans_skipped'
  | 'custom_bans_skipped'
  | 'allow_list_shadowed'
  | 'bans_over_allow_list'
  | 'custom_allow_before_ip'
  | 'crawlers_blocked'
  | 'ban_before_allow'
  | 'deny_after_filter'
  | 'costly_before_cheap'
  | 'session_limit_unguarded'
  | 'stored_rules_off'
  | 'nothing_enabled';

/** What the order judge finds: an error refuses the order, a warning only says so. */
export interface OrderFinding {
  problem: OrderProblem;
  severity: 'error' | 'warning';
  stage: string | null;
  other: string | null;
}

export interface ConditionRules {
  fields: Record<ConditionField, ConditionOperator[]>;
  methods: string[];
  limits: { name: number; description: number; conditions: number; value: number; stars: number; components: number };
}

export interface Pipeline {
  stages: PipelineStage[];
  components: PipelineComponent[];
  findings: OrderFinding[];
  /** Whether anything was saved on this page over config/shieldon.php. */
  stored: boolean;
  /** Whether the order or a switch differs from config/shieldon.php. */
  differs: boolean;
  /** Whether the order differs from the configuration's. */
  moved: boolean;
  /** The stages switched on or off here, against the configuration. */
  overrides: { enabled: string[]; disabled: string[] };
  /** Stages the saved order or switches name that are gone. */
  unknown: string[];
  /** Stored components that do not fit (a row edited by hand), left out until deleted. */
  broken: BrokenComponent[];
  conditions: ConditionRules;
  /** What a change is sent back with: when someone has changed the pipeline since, it answers 409. */
  version: string;
}

export interface BrokenComponent {
  id: number;
  stage: string;
  message: string;
  /** Whether it is switched on: then every request fails until it is deleted. */
  enabled: boolean;
}

/** The order and the switches being edited. */
export interface Arrangement {
  order: string[];
  disabled: string[];
}

export interface TrialInput {
  ip: string;
  method: string;
  path: string;
  user_agent: string;
  headers: Record<string, string>;
  order?: string[];
  disabled?: string[];
}

export interface TrialBan {
  seconds: number | null;
  after: number;
  within: number | null;
}

export type TrialOutcome = 'off' | 'skipped' | 'passed' | 'decided' | 'not_reached';

export interface TrialResult {
  /**
   * `ban` is the ban the deciding stage would ask for (seconds, null for
   * good), once the address has made `after` such requests within
   * `within` seconds (1: at the first, `within` null); a trial stores none.
   */
  verdict: { action: LogAction; reason: Reason | null; detail: string | null; ban: TrialBan | null };
  /** The stage that decided; null when every stage let the request through. */
  stage: string | null;
  skipped: string[];
  steps: { stage: string; outcome: TrialOutcome; action: LogAction | null; reason: Reason | null; detail: string | null }[];
}

/** A group of the scanner probes' catalogue (DefaultCatalogue, or config/shieldon.php's probes.catalogue and probes.extra); enabled unless switched off (DefaultCatalogue::OFF less probes.enabled_groups, and probes.disabled_groups). */
export interface ProbeGroup {
  name: string;
  patterns: string[];
  enabled: boolean;
}

export interface ProbeCatalogue {
  /** Whether the stage is on in the pipeline; off, it denies nothing. */
  enabled: boolean;
  groups: ProbeGroup[];
  /** The administrator's own patterns (probes.patterns). */
  custom: string[];
  exceptions: string[];
}

export interface ProbeTestInput {
  path: string;
  method?: string;
}

export interface ProbeTestResult {
  /** The path as compared: decoded, resolved, in lower case. */
  path: string;
  match: { group: string; pattern: string } | null;
  /** The exception that lets it pass. */
  exception: string | null;
  /** The app's route (its name or /uri) that answers it: the route wins. */
  route: string | null;
  /** The route looks the path up (/{slug}, storage/{path}): it wins while it serves the path, and its 404 denies it. */
  lookup: boolean;
  /** Whether the stage takes it for a probe: a match, no exception, no route. */
  probe: boolean;
  /** Whether the stage is on in the pipeline; off, a probe passes too. */
  enabled: boolean;
}
