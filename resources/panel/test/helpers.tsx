import { render, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { App } from '../src/App';
import { ApiClient } from '../src/api/client';
import type { Account, Dashboard, Session, Setting } from '../src/api/types';
import { DEFAULT_LOGO, type PanelConfig } from '../src/config';

export interface Call {
  method: string;
  url: URL;
  headers: Record<string, string>;
  body: unknown;
}

type Handler = (call: Call) => { status?: number; body?: unknown } | undefined;

/**
 * A fetch that answers from $handlers by "METHOD /path" (without the
 * query) and records every call.
 */
export function fakeFetch(given: Record<string, Handler | { status?: number; body?: unknown }>) {
  const calls: Call[] = [];
  // Someone signed in to an Owner account, unless the test says otherwise.
  const handlers: Record<string, Handler | { status?: number; body?: unknown }> = { 'GET /shieldon/api/auth/session': { body: session() }, ...given };

  const fetcher = vi.fn((input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(typeof input === 'string' ? input : input instanceof URL ? input.href : input.url, 'http://localhost');
    const method = init?.method ?? 'GET';
    const call: Call = {
      method,
      url,
      headers: (init?.headers ?? {}) as Record<string, string>,
      body: typeof init?.body === 'string' ? JSON.parse(init.body) : (init?.body ?? null),
    };
    calls.push(call);

    const handler = handlers[`${method} ${url.pathname}`];
    const answer = (typeof handler === 'function' ? handler(call) : handler) ?? { status: 404, body: { message: 'Not Found' } };
    const status = answer.status ?? 200;

    return Promise.resolve(
      status === 204
        ? new Response(null, { status })
        : new Response(JSON.stringify(answer.body ?? {}), { status, headers: { 'Content-Type': 'application/json' } }),
    );
  });

  return { fetcher: fetcher as unknown as typeof fetch, calls };
}

/** Renders the panel, without waiting for the session. */
export function mountPanel(path: string, fetcher: typeof fetch, locale = 'en', config: Partial<PanelConfig> = {}) {
  window.history.pushState({}, '', `/shieldon${path}`);

  return render(
    <App
      config={{
        basePath: '/shieldon',
        apiPath: '/shieldon/api',
        csrfToken: 'csrf-token',
        locale,
        appName: 'Acme',
        logo: DEFAULT_LOGO,
        ...config,
      }}
      client={new ApiClient('/shieldon/api', 'csrf-token', fetcher)}
    />,
  );
}

/** Every permission in the matrix, as an Owner holds them. */
export const ALL_PERMISSIONS = [
  'dashboard:view',
  'rules:view',
  'rules:create',
  'rules:update',
  'rules:delete',
  'logs:view',
  'logs:export',
  'edge:view',
  'edge:create',
  'edge:update',
  'edge:delete',
  'edge:sync',
  'edge:test',
  'edge_credentials:view',
  'edge_credentials:update',
  'settings:view',
  'settings:update',
  'components:view',
  'components:create',
  'components:update',
  'components:delete',
  'users:view',
  'users:create',
  'users:update',
  'users:delete',
  'api_keys:view',
  'api_keys:create',
  'api_keys:update',
  'api_keys:delete',
  'approvals:view',
  'approvals:update',
  'audit:view',
  'system:view',
];

export const VIEWER_PERMISSIONS = [
  'dashboard:view',
  'rules:view',
  'logs:view',
  'edge:view',
  'edge_credentials:view',
  'settings:view',
  'components:view',
];

export function account(overrides: Partial<Account> = {}): Account {
  return {
    id: 1,
    username: 'admin',
    name: 'Ada Admin',
    role: 'owner',
    permissions: ALL_PERMISSIONS,
    custom: false,
    two_factor: false,
    last_login_at: '2026-12-11T09:00:00+00:00',
    last_login_ip: '203.0.113.9',
    created_at: '2026-12-01T09:00:00+00:00',
    ...overrides,
  };
}

/** A session; signed in to the Owner "admin" unless overridden. */
export function session(overrides: Partial<Session> = {}): Session {
  const user = 'user' in overrides ? (overrides.user ?? null) : account();

  return {
    mode: 'shieldon',
    state: 'signed_in',
    user,
    permissions: user?.permissions ?? ALL_PERMISSIONS,
    setup_required: false,
    session_minutes: 30,
    csrf_token: 'fresh-token',
    ...overrides,
  };
}

export const guest = (overrides: Partial<Session> = {}): Session => session({ state: 'guest', user: null, permissions: [], ...overrides });

export const viewer = (): Session =>
  session({ user: account({ id: 2, username: 'viewer', name: 'Vic Viewer', role: 'viewer', permissions: VIEWER_PERMISSIONS }) });

/** Puts text in a field at once: typing it key by key is slow on a busy machine. */
export async function fill(field: HTMLElement, text: string): Promise<void> {
  await userEvent.click(field);
  await userEvent.paste(text);
}

/** Renders the panel once it knows who is signed in. */
export async function renderPanel(path: string, fetcher: typeof fetch, locale = 'en', config: Partial<PanelConfig> = {}) {
  const rendered = mountPanel(path, fetcher, locale, config);

  await waitFor(() => {
    if (rendered.container.querySelector('[aria-busy="true"]') !== null) {
      throw new Error('Still asking who is signed in.');
    }
  });

  return rendered;
}

export const dashboard: Dashboard = {
  stats: {
    generated_at: '2026-12-11T10:00:00+00:00',
    days: 7,
    rules: { allow: 2, deny: 5, temporary_deny: 1 },
    last_day: { allow: 0, deny: 12, challenge: 4, queue: 0 },
    period: { allow: 0, deny: 80, challenge: 30, queue: 2 },
    daily: Array.from({ length: 7 }, (_, i) => ({
      since: new Date(Date.UTC(2026, 11, 4 + i, 10)).toISOString(),
      count: i * 3,
    })),
  },
  status: {
    enabled: true,
    stages: ['IpRule', 'RuleListRule', 'FrequencyFilter'],
    captcha_driver: 'image',
    temporary_ban_seconds: 3600,
    escalation: false,
    logs: true,
  },
};

export function setting(overrides: Partial<Setting> & Pick<Setting, 'key' | 'type'>): Setting {
  return {
    min: null,
    max: null,
    choices: [],
    suggestions: [],
    value: null,
    default: null,
    stored: false,
    ...overrides,
  };
}
