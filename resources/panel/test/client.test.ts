import { renderHook } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { ApiClient, ApiError } from '../src/api/client';
import { useApi } from '../src/api/context';
import { readConfig } from '../src/config';
import { fakeFetch } from './helpers';

describe('ApiClient', () => {
  it('sends the CSRF token and JSON, and leaves out empty filters', async () => {
    const { fetcher, calls } = fakeFetch({ 'POST /shieldon/api/rules': { status: 201, body: { data: { ip: '192.0.2.1' } } } });
    const client = new ApiClient('/shieldon/api', 'token', fetcher);

    await client.createRule('192.0.2.1', { type: 'deny', seconds: null });
    await client.logs({ ip: '', action: 'deny', page: 2 }).catch(() => null);

    expect(calls[0]).toMatchObject({
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': 'token', 'Content-Type': 'application/json', Accept: 'application/json' },
      body: { ip: '192.0.2.1', type: 'deny', seconds: null },
    });
    expect(calls[1]?.url.search).toBe('?action=deny&page=2&per_page=25');
  });

  it('encodes an IPv6 address in the path', async () => {
    const { fetcher, calls } = fakeFetch({ 'DELETE /shieldon/api/rules/2001%3Adb8%3A%3A1': { status: 204 } });

    await expect(new ApiClient('/shieldon/api', null, fetcher).deleteRule('2001:db8::1', false)).resolves.toBeNull();
    expect(calls[0]?.url.search).toBe('?reset_counters=0');
    expect(calls[0]?.headers).not.toHaveProperty('X-CSRF-TOKEN');
  });

  it('turns a failed call into an ApiError with the field messages', async () => {
    const { fetcher } = fakeFetch({
      'PUT /shieldon/api/settings': {
        status: 422,
        body: { message: 'Invalid.', errors: { 'filters.cookie.limit': ['Must be at least 1.'] } },
      },
    });

    const error: unknown = await new ApiClient('/shieldon/api', null, fetcher).updateSettings({}, []).catch((e: unknown) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ status: 422, message: 'Invalid.' });
    expect((error as ApiError).field('filters.cookie.limit')).toBe('Must be at least 1.');
  });

  it('falls back to the status text when the error is not JSON', async () => {
    const fetcher = vi.fn(() =>
      Promise.resolve(new Response('<h1>Bad Gateway</h1>', { status: 502, statusText: 'Bad Gateway', headers: { 'Content-Type': 'text/html' } })),
    );

    const error: unknown = await new ApiClient('/shieldon/api', null, fetcher).dashboard().catch((e: unknown) => e);
    expect(error).toMatchObject({ status: 502, message: 'Bad Gateway', errors: {} });
  });

  it('ignores error fields that are not a map of messages', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/settings': { status: 500, body: { message: 42, errors: 'nope' } } });

    const error: unknown = await new ApiClient('/shieldon/api', null, fetcher).settings().catch((e: unknown) => e);
    expect(error).toMatchObject({ status: 500, errors: {} });
    expect((error as ApiError).field('values')).toBeUndefined();
  });

  it('uses the browser fetch when none is given', async () => {
    const fetcher = vi.fn(() => Promise.resolve(new Response(JSON.stringify({ settings: [] }), { status: 200 })));
    vi.stubGlobal('fetch', fetcher);

    try {
      await expect(new ApiClient('/shieldon/api', null).settings()).resolves.toEqual({ settings: [] });
      expect(fetcher).toHaveBeenCalledWith('/shieldon/api/settings', expect.objectContaining({ credentials: 'same-origin' }));
    } finally {
      vi.unstubAllGlobals();
    }
  });
});

describe('readConfig', () => {
  it('reads the JSON the shell writes, with defaults for what is missing', () => {
    document.body.innerHTML =
      '<script type="application/json" id="shieldon-panel-config">{"basePath":"/admin/fw","apiPath":"/admin/fw/api","csrfToken":"t","locale":"ja"}</script>';

    expect(readConfig()).toEqual({ basePath: '/admin/fw', apiPath: '/admin/fw/api', csrfToken: 't', locale: 'ja' });

    document.body.innerHTML = '<script type="application/json" id="shieldon-panel-config">nonsense</script>';

    expect(readConfig()).toEqual({ basePath: '/shieldon', apiPath: '/shieldon/api', csrfToken: null, locale: 'en' });
  });

  it('uses the defaults when the shell wrote no config', () => {
    document.body.innerHTML = '';

    expect(readConfig()).toEqual({ basePath: '/shieldon', apiPath: '/shieldon/api', csrfToken: null, locale: 'en' });
  });
});

describe('useApi', () => {
  it('says what is missing when no client is provided', () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);

    expect(() => renderHook(() => useApi())).toThrow('useApi() needs an <ApiContext.Provider>.');
  });
});
