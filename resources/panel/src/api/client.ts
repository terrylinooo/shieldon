import type {
  Account,
  Arrangement,
  ComponentInput,
  AccountDetails,
  ApiKeyInput,
  ApiKeysOverview,
  AccountInput,
  ApiDocs,
  Approval,
  ApprovalsPage,
  AuditEntry,
  AuditFilters,
  BlocklistPage,
  BlocklistRemoved,
  BlocklistView,
  Dashboard,
  EdgeOverview,
  EdgeRangeCheck,
  EdgeRangeList,
  EdgeRangesOverview,
  EdgeRangesSummary,
  EdgeSyncQueued,
  EdgeTestResult,
  LogEntry,
  LogFilters,
  LogoState,
  NewApiKey,
  OpenApiDocument,
  OrderFinding,
  Page,
  Pipeline,
  PipelineComponent,
  Rule,
  RuleInput,
  Role,
  RuleType,
  Session,
  Setting,
  SettingValue,
  SystemInfo,
  ProbeCatalogue,
  ProbeTestInput,
  ProbeTestResult,
  TrialInput,
  TrialResult,
  TwoFactorSecret,
  UsersOverview,
} from './types';

/**
 * A failed API call: the HTTP status, Laravel's message and, for a
 * validation error (422), the messages by field.
 */
export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly errors: Record<string, string[]> = {},
    /** The whole answer, for what an endpoint adds to it (the pipeline's findings). */
    public readonly payload: unknown = null,
  ) {
    super(message);
    this.name = 'ApiError';
  }

  /** The first message for a field, if there is one. */
  field(name: string): string | undefined {
    return this.errors[name]?.[0];
  }
}

type Query = Record<string, string | number | undefined>;

/**
 * Calls the panel's JSON API with the session cookie and the CSRF token,
 * as Laravel's "web" middleware expects.
 *
 * A 401 tells onSignedOut (the panel goes to its login page). A 423 asks
 * onConfirm for the password again (sudo mode) and, once confirmed, sends
 * the request once more.
 */
export class ApiClient {
  private onSignedOut: (() => void) | null = null;

  private onConfirm: (() => Promise<boolean>) | null = null;

  constructor(
    private readonly basePath: string,
    private csrfToken: string | null,
    private readonly fetcher: typeof fetch = (...args) => fetch(...args),
  ) {}

  /** Called when the server says no one is signed in. */
  whenSignedOut(listener: (() => void) | null): void {
    this.onSignedOut = listener;
  }

  /** Asks for the password or a code; resolves true once the server took it. */
  whenConfirming(listener: (() => Promise<boolean>) | null): void {
    this.onConfirm = listener;
  }

  /** Signing in or out gives the session a new token. */
  setCsrfToken(token: string | null): void {
    this.csrfToken = token;
  }

  session(): Promise<Session> {
    return this.request('GET', '/auth/session');
  }

  login(username: string, password: string): Promise<Session> {
    return this.request('POST', '/auth/login', { body: { username, password } });
  }

  /** The second step: a code from the app or a recovery code. */
  twoFactorChallenge(code: string): Promise<Session> {
    return this.request('POST', '/auth/two-factor', { body: { code } });
  }

  logout(): Promise<Session> {
    return this.request('POST', '/auth/logout');
  }

  /** Sudo mode: the password or a code again. */
  confirm(proof: { password: string } | { code: string }): Promise<{ confirmed: boolean }> {
    return this.request('POST', '/auth/confirm', { body: proof });
  }

  account(): Promise<AccountDetails> {
    return this.request('GET', '/account');
  }

  changePassword(current: string, password: string, confirmation: string): Promise<{ csrf_token: string }> {
    return this.request('PUT', '/account/password', {
      body: { current_password: current, password, password_confirmation: confirmation },
    });
  }

  beginTwoFactor(): Promise<TwoFactorSecret> {
    return this.request('POST', '/account/two-factor');
  }

  confirmTwoFactor(code: string): Promise<{ recovery_codes: string[] }> {
    return this.request('POST', '/account/two-factor/confirm', { body: { code } });
  }

  regenerateRecoveryCodes(): Promise<{ recovery_codes: string[] }> {
    return this.request('POST', '/account/two-factor/recovery-codes');
  }

  disableTwoFactor(): Promise<null> {
    return this.request('DELETE', '/account/two-factor');
  }

  users(): Promise<UsersOverview> {
    return this.request('GET', '/users');
  }

  createUser(input: AccountInput & { username: string; password: string }): Promise<{ data: Account }> {
    return this.request('POST', '/users', { body: input });
  }

  updateUser(id: number, input: AccountInput): Promise<{ data: Account }> {
    return this.request('PUT', `/users/${id}`, { body: input });
  }

  setUserPassword(id: number, password: string): Promise<null> {
    return this.request('PUT', `/users/${id}/password`, { body: { password } });
  }

  resetUserTwoFactor(id: number): Promise<null> {
    return this.request('DELETE', `/users/${id}/two-factor`);
  }

  deleteUser(id: number): Promise<null> {
    return this.request('DELETE', `/users/${id}`);
  }

  updateTwoFactorPolicy(roles: Role[]): Promise<{ policy: { roles: Role[] } }> {
    return this.request('PUT', '/users/two-factor-policy', { body: { roles } });
  }

  apiKeys(): Promise<ApiKeysOverview> {
    return this.request('GET', '/api-keys');
  }

  /** A new key; its token is in this answer only. */
  createApiKey(input: ApiKeyInput): Promise<NewApiKey> {
    return this.request('POST', '/api-keys', { body: input });
  }

  revokeApiKey(id: number): Promise<null> {
    return this.request('DELETE', `/api-keys/${id}`);
  }

  /** The agents' requests: those waiting, or all of them. */
  approvals(filters: { status: 'pending' | 'all'; page: number }): Promise<ApprovalsPage> {
    return this.request('GET', '/approvals', { query: { ...filters, per_page: 25 } });
  }

  /** Make the change asked for, now, as the signed-in person. */
  approve(id: number): Promise<{ data: Approval }> {
    return this.request('POST', `/approvals/${id}/approve`);
  }

  reject(id: number): Promise<{ data: Approval }> {
    return this.request('POST', `/approvals/${id}/reject`);
  }

  /** Where the REST API and the MCP server are, and the MCP tools as the server defines them, their prose in the language. */
  apiDocs(locale: string): Promise<ApiDocs> {
    return this.request('GET', '/docs', { query: { locale } });
  }

  /** The REST API's OpenAPI document, with this install's URL, its prose in the language (the download stays English). */
  openApi(locale: string): Promise<OpenApiDocument> {
    return this.request('GET', '/docs/openapi.json', { query: { locale } });
  }

  /** The URL of a path under the panel's API, for a link the browser opens itself. */
  url(path: string): string {
    return `${this.basePath}${path}`;
  }

  /** How the install is set up and the doctor's checks, without network calls. */
  system(): Promise<SystemInfo> {
    return this.request('GET', '/system');
  }

  /** The same, after asking each edge firewall for its list. */
  systemNetworkChecks(): Promise<SystemInfo> {
    return this.request('POST', '/system/network-checks');
  }

  dashboard(): Promise<Dashboard> {
    return this.request('GET', '/dashboard');
  }

  edge(): Promise<EdgeOverview> {
    return this.request('GET', '/edge');
  }

  /** Read a provider's list with the saved settings; nothing is changed. */
  testEdge(provider: string): Promise<EdgeTestResult> {
    return this.request('POST', `/edge/test/${encodeURIComponent(provider)}`);
  }

  /** Queue a sync of the edge firewalls now. */
  syncEdge(): Promise<EdgeSyncQueued> {
    return this.request('POST', '/edge/sync');
  }

  /** What a provider holds after its last sync, or the bans pending or kept off it; read from the sync state only. */
  edgeBlocklist(provider: string, filters: { view: BlocklistView; search?: string | undefined; page: number }): Promise<BlocklistPage> {
    return this.request('GET', `/edge/blocklist/${encodeURIComponent(provider)}`, { query: { ...filters, per_page: 25 } });
  }

  /** Ban an address for good, which the next sync pushes to every provider. */
  banOnEdge(ip: string): Promise<{ data: Rule; sync_on_change: boolean }> {
    return this.request('POST', '/edge/blocklist', { body: { ip } });
  }

  /** Take addresses off the edge: lift their bans, or keep them and list the addresses in never_block. */
  removeFromEdge(addresses: string[], keepBan: boolean): Promise<BlocklistRemoved> {
    return this.request('POST', '/edge/blocklist/remove', { body: { addresses, keep_ban: keepBan } });
  }

  edgeRanges(): Promise<EdgeRangesOverview> {
    return this.request('GET', '/edge/ranges');
  }

  edgeRangeList(edge: string, filters: { search?: string | undefined; page: number }): Promise<EdgeRangeList> {
    return this.request('GET', `/edge/ranges/${encodeURIComponent(edge)}`, { query: { ...filters, per_page: 50 } });
  }

  checkEdgeRange(edge: string, ip: string): Promise<EdgeRangeCheck> {
    return this.request('GET', `/edge/ranges/${encodeURIComponent(edge)}/check`, { query: { ip } });
  }

  addEdgeRanges(edge: string, ranges: string[]): Promise<{ added: number; edge: EdgeRangesSummary }> {
    return this.request('POST', `/edge/ranges/${encodeURIComponent(edge)}`, { body: { ranges } });
  }

  removeEdgeRanges(edge: string, ranges: string[]): Promise<{ removed: number; edge: EdgeRangesSummary }> {
    return this.request('DELETE', `/edge/ranges/${encodeURIComponent(edge)}`, { body: { ranges } });
  }

  /** Back to the ranges Shieldon ships. */
  resetEdgeRanges(edge: string): Promise<{ edge: EdgeRangesSummary }> {
    return this.request('POST', `/edge/ranges/${encodeURIComponent(edge)}/reset`);
  }

  /** The provider's published list in place of the copy, edits included. */
  refreshEdgeRanges(edge: string): Promise<{ edge: EdgeRangesSummary }> {
    return this.request('POST', `/edge/ranges/${encodeURIComponent(edge)}/refresh`);
  }

  rules(filters: { type?: RuleType | undefined; ip?: string | undefined; page?: number }): Promise<Page<Rule>> {
    return this.request('GET', '/rules', { query: { ...filters, per_page: 25 } });
  }

  createRule(ip: string, input: RuleInput): Promise<{ data: Rule }> {
    return this.request('POST', '/rules', { body: { ip, ...input } });
  }

  updateRule(ip: string, input: RuleInput): Promise<{ data: Rule }> {
    return this.request('PUT', `/rules/${encodeURIComponent(ip)}`, { body: input });
  }

  deleteRule(ip: string, resetCounters = true): Promise<null> {
    return this.request('DELETE', `/rules/${encodeURIComponent(ip)}`, {
      query: { reset_counters: resetCounters ? 1 : 0 },
    });
  }

  logs(filters: LogFilters): Promise<Page<LogEntry>> {
    return this.request('GET', '/logs', { query: { ...filters, per_page: 25 } });
  }

  audit(filters: AuditFilters): Promise<Page<AuditEntry>> {
    return this.request('GET', '/audit', { query: { ...filters, per_page: 25 } });
  }

  settings(): Promise<{ settings: Setting[] }> {
    return this.request('GET', '/settings');
  }

  updateSettings(values: Record<string, SettingValue>, forget: string[]): Promise<{ settings: Setting[] }> {
    return this.request('PUT', '/settings', { body: { values, forget } });
  }

  /** The inspection pipeline: every stage in order, the components built here and what the order judge finds. */
  pipeline(): Promise<Pipeline> {
    return this.request('GET', '/components');
  }

  /**
   * Save the order and the switches; one the judge refuses answers 422 with its findings.
   * `version` is the pipeline's as loaded: when someone has changed it since, 409.
   */
  arrangePipeline(arrangement: Arrangement, version: string): Promise<Pipeline> {
    return this.request('PUT', '/components/pipeline', { body: { ...arrangement, version } });
  }

  /** Forget the order and switches saved here: config/shieldon.php decides again. */
  resetPipeline(version: string): Promise<Pipeline> {
    return this.request('DELETE', '/components/pipeline', { body: { version } });
  }

  /** What the judge finds in an order being edited; nothing is saved. */
  checkPipeline(arrangement: Arrangement): Promise<{ findings: OrderFinding[] }> {
    return this.request('POST', '/components/pipeline/check', { body: arrangement });
  }

  /** A new component starts switched off. */
  createComponent(input: ComponentInput): Promise<{ data: PipelineComponent }> {
    return this.request('POST', '/components', { body: input });
  }

  updateComponent(id: number, input: ComponentInput, version: string): Promise<{ data: PipelineComponent }> {
    return this.request('PUT', `/components/${id}`, { body: { ...input, version } });
  }

  deleteComponent(id: number, version: string): Promise<null> {
    return this.request('DELETE', `/components/${id}`, { body: { version } });
  }

  /** A dry run of a request: which stage would decide it. Nothing is counted, stored or looked up. */
  trialPipeline(input: TrialInput): Promise<TrialResult> {
    return this.request('POST', '/components/trial', { body: input });
  }

  /** The scanner probes' groups with their patterns, the own patterns and the exceptions in force. */
  probes(): Promise<ProbeCatalogue> {
    return this.request('GET', '/components/probes');
  }

  /** Whether the scanner probes stage takes a path for a probe, and why. */
  testProbe(input: ProbeTestInput): Promise<ProbeTestResult> {
    return this.request('POST', '/components/probes/test', { body: input });
  }

  /** Upload a logo; the server judges it by its content. */
  uploadLogo(file: File): Promise<LogoState> {
    const body = new FormData();
    body.append('logo', file);

    return this.request('POST', '/logo', { body });
  }

  /** Go back to the configured or the Shieldon logo. */
  removeLogo(): Promise<LogoState> {
    return this.request('DELETE', '/logo');
  }

  private async request<T>(method: string, path: string, options: { query?: Query; body?: unknown } = {}, confirmed = false): Promise<T> {
    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(options.query ?? {})) {
      if (value !== undefined && value !== '') {
        params.set(key, String(value));
      }
    }

    const query = params.toString();
    const headers: Record<string, string> = {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    };

    if (this.csrfToken !== null) {
      headers['X-CSRF-TOKEN'] = this.csrfToken;
    }

    // A form sets its own multipart Content-Type, with the boundary.
    const form = options.body instanceof FormData;

    if (options.body !== undefined && !form) {
      headers['Content-Type'] = 'application/json';
    }

    const response = await this.fetcher(`${this.basePath}${path}${query === '' ? '' : `?${query}`}`, {
      method,
      headers,
      credentials: 'same-origin',
      body: options.body === undefined ? null : form ? (options.body as FormData) : JSON.stringify(options.body),
    });

    if (response.status === 204) {
      return null as T;
    }

    const payload: unknown = await response.json().catch(() => null);

    if (response.status === 401) {
      this.onSignedOut?.();
    }

    if (response.status === 423 && !confirmed && this.onConfirm !== null && (await this.onConfirm())) {
      return this.request(method, path, options, true);
    }

    if (!response.ok) {
      const body = (typeof payload === 'object' && payload !== null ? payload : {}) as {
        message?: unknown;
        errors?: unknown;
      };

      throw new ApiError(
        response.status,
        typeof body.message === 'string' ? body.message : response.statusText,
        typeof body.errors === 'object' && body.errors !== null ? (body.errors as Record<string, string[]>) : {},
        payload,
      );
    }

    return payload as T;
  }
}
