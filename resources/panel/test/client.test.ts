import { describe, expect, it } from 'vitest';
import { ApiClient, ApiError } from '../src/api/client';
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
});

describe('readConfig', () => {
  it('reads the JSON the shell writes, with defaults for what is missing', () => {
    document.body.innerHTML =
      '<script type="application/json" id="shieldon-panel-config">{"basePath":"/admin/fw","apiPath":"/admin/fw/api","csrfToken":"t","locale":"ja"}</script>';

    expect(readConfig()).toEqual({ basePath: '/admin/fw', apiPath: '/admin/fw/api', csrfToken: 't', locale: 'ja' });

    document.body.innerHTML = '<script type="application/json" id="shieldon-panel-config">nonsense</script>';

    expect(readConfig()).toEqual({ basePath: '/shieldon', apiPath: '/shieldon/api', csrfToken: null, locale: 'en' });
  });
});
