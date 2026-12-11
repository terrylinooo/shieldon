import type { Dashboard, EdgeOverview, EdgeSyncQueued, EdgeTestResult, LogEntry, LogFilters, LogoState, Page, Rule, RuleInput, RuleType, Setting, SettingValue } from './types';

/**
 * A failed API call: the HTTP status, Laravel's message and, for a
 * validation error (422), the messages by field.
 */
export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly errors: Record<string, string[]> = {},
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
 */
export class ApiClient {
  constructor(
    private readonly basePath: string,
    private readonly csrfToken: string | null,
    private readonly fetcher: typeof fetch = (...args) => fetch(...args),
  ) {}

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

  settings(): Promise<{ settings: Setting[] }> {
    return this.request('GET', '/settings');
  }

  updateSettings(values: Record<string, SettingValue>, forget: string[]): Promise<{ settings: Setting[] }> {
    return this.request('PUT', '/settings', { body: { values, forget } });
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

  private async request<T>(method: string, path: string, options: { query?: Query; body?: unknown } = {}): Promise<T> {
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

    if (!response.ok) {
      const body = (typeof payload === 'object' && payload !== null ? payload : {}) as {
        message?: unknown;
        errors?: unknown;
      };

      throw new ApiError(
        response.status,
        typeof body.message === 'string' ? body.message : response.statusText,
        typeof body.errors === 'object' && body.errors !== null ? (body.errors as Record<string, string[]>) : {},
      );
    }

    return payload as T;
  }
}
