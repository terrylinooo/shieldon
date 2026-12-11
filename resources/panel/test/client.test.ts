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

  it('uploads a logo as a form, leaving its Content-Type to the browser', async () => {
    const state = { url: '/shieldon/logo?v=1', custom: true, max_bytes: 262144 };
    const { fetcher, calls } = fakeFetch({ 'POST /shieldon/api/logo': { body: state }, 'DELETE /shieldon/api/logo': { body: { ...state, url: null, custom: false } } });
    const client = new ApiClient('/shieldon/api', 'token', fetcher);
    const file = new File(['<svg/>'], 'logo.svg', { type: 'image/svg+xml' });

    await expect(client.uploadLogo(file)).resolves.toEqual(state);
    await expect(client.removeLogo()).resolves.toMatchObject({ url: null, custom: false });

    expect(calls[0]?.headers).not.toHaveProperty('Content-Type');
    expect(calls[0]?.headers).toMatchObject({ 'X-CSRF-TOKEN': 'token', Accept: 'application/json' });
    expect(calls[0]?.body).toBeInstanceOf(FormData);
    expect((calls[0]?.body as FormData).get('logo')).toBe(file);
    expect(calls[1]?.method).toBe('DELETE');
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
  const defaults = {
    basePath: '/shieldon',
    apiPath: '/shieldon/api',
    csrfToken: null,
    locale: 'en',
    appName: 'Shieldon',
    logo: { url: null, custom: false, max_bytes: 262144 },
  };

  it('reads the JSON the shell writes, with defaults for what is missing', () => {
    document.body.innerHTML =
      '<script type="application/json" id="shieldon-panel-config">{"basePath":"/admin/fw","apiPath":"/admin/fw/api","csrfToken":"t","locale":"ja","appName":"Acme","logo":{"url":"/admin/fw/logo?v=1","custom":true,"max_bytes":1024}}</script>';

    expect(readConfig()).toEqual({
      basePath: '/admin/fw',
      apiPath: '/admin/fw/api',
      csrfToken: 't',
      locale: 'ja',
      appName: 'Acme',
      logo: { url: '/admin/fw/logo?v=1', custom: true, max_bytes: 1024 },
    });

    document.body.innerHTML = '<script type="application/json" id="shieldon-panel-config">nonsense</script>';

    expect(readConfig()).toEqual(defaults);
  });

  it('uses the defaults when the shell wrote no config', () => {
    document.body.innerHTML = '';

    expect(readConfig()).toEqual(defaults);
  });

  it('keeps the default logo when the shell wrote a malformed one', () => {
    for (const logo of ['"x"', '{"url":"","custom":"yes","max_bytes":0}', '{"url":5,"max_bytes":"big"}']) {
      document.body.innerHTML = `<script type="application/json" id="shieldon-panel-config">{"logo":${logo}}</script>`;

      expect(readConfig().logo).toEqual(defaults.logo);
    }
  });
});

describe('useApi', () => {
  it('says what is missing when no client is provided', () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);

    expect(() => renderHook(() => useApi())).toThrow('useApi() needs an <ApiContext.Provider>.');
  });
});
