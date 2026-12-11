import { render } from '@testing-library/react';
import { vi } from 'vitest';
import { App } from '../src/App';
import { ApiClient } from '../src/api/client';
import type { Dashboard, Setting } from '../src/api/types';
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
export function fakeFetch(handlers: Record<string, Handler | { status?: number; body?: unknown }>) {
  const calls: Call[] = [];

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

export function renderPanel(path: string, fetcher: typeof fetch, locale = 'en', config: Partial<PanelConfig> = {}) {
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
