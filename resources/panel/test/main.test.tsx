import { screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { dashboard, fakeFetch, session } from './helpers';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.resetModules();
  document.body.innerHTML = '';
});

describe('main', () => {
  it('mounts the panel the shell asks for, with its config', async () => {
    const { fetcher, calls } = fakeFetch({ 'GET /admin/fw/api/dashboard': { body: dashboard }, 'GET /admin/fw/api/auth/session': { body: session() } });
    vi.stubGlobal('fetch', fetcher);
    window.history.pushState({}, '', '/admin/fw');
    document.body.innerHTML =
      '<div id="shieldon-panel"></div>' +
      '<script type="application/json" id="shieldon-panel-config">' +
      '{"basePath":"/admin/fw","apiPath":"/admin/fw/api","csrfToken":"t0k3n","locale":"zh_TW"}' +
      '</script>';

    await import('../src/main');

    expect(await screen.findByRole('heading', { level: 1, name: '總覽' })).toBeInTheDocument();
    await waitFor(() => {
      expect(calls[0]?.headers).toMatchObject({ 'X-CSRF-TOKEN': 't0k3n' });
    });
    expect(calls[0]?.url.pathname).toBe('/admin/fw/api/auth/session');
    expect(calls[1]?.url.pathname).toBe('/admin/fw/api/dashboard');
  });

  it('does nothing on a page without the panel', async () => {
    const fetcher = vi.fn();
    vi.stubGlobal('fetch', fetcher);
    document.body.innerHTML = '<p>Elsewhere</p>';

    await import('../src/main');

    expect(document.body.innerHTML).toBe('<p>Elsewhere</p>');
    expect(fetcher).not.toHaveBeenCalled();
  });
});
