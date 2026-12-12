import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { StorageEntry, SystemInfo, SystemRow } from '../src/api/types';
import { account, ALL_PERMISSIONS, fakeFetch, renderPanel, session, viewer } from './helpers';

function row(id: string, value: SystemRow['value'], overrides: Partial<SystemRow> = {}): SystemRow {
  return { id, value, kind: 'text', config: null, env: null, page: null, stored: false, command: null, ...overrides };
}

function store(id: StorageEntry['id'], status: StorageEntry['status'], overrides: Partial<StorageEntry> = {}): StorageEntry {
  const cache = id === 'counters' || id === 'settings_cache';

  return {
    id,
    type: cache ? 'cache' : 'database',
    store: cache ? 'redis' : 'mysql',
    driver: cache ? 'redis' : 'mysql',
    table: cache ? null : `shieldon_${id}`,
    class: null,
    status,
    config: cache ? `shieldon.${id === 'counters' ? 'counters' : 'settings'}.cache_store` : 'shieldon.database.connection',
    ...overrides,
  };
}

function info(overrides: Partial<SystemInfo> = {}): SystemInfo {
  return {
    install: [
      row('shieldon', '3.0.0'),
      row('environment', 'production', { config: 'app.env', env: 'APP_ENV' }),
      row('debug', false, { kind: 'bool', config: 'app.debug', env: 'APP_DEBUG' }),
      row('app_key', true, { kind: 'secret', config: 'app.key', env: 'APP_KEY' }),
      row('auth_mode', 'shieldon', { kind: 'status', config: 'shieldon.panel.auth', env: 'SHIELDON_PANEL_AUTH' }),
      row('session_minutes', 30, { kind: 'number' }),
      row('panel_domain', null),
      row('config_cached', false, { kind: 'bool' }),
      row('routes_cached', false, { kind: 'bool' }),
    ],
    features: [
      row('firewall', true, { kind: 'bool', config: 'shieldon.enabled', env: 'SHIELDON_ENABLED' }),
      row('logs', false, { kind: 'bool' }),
      row('mcp', 'disabled', { kind: 'status', config: 'shieldon.mcp.enabled', env: 'SHIELDON_MCP_ENABLED', page: 'api_keys' }),
      row('mcp_package', true, { kind: 'bool' }),
      row('rest_api', 'available', { kind: 'status' }),
      row('log_retention', 7, { kind: 'number', config: 'shieldon.logs.retention_days', page: 'settings', stored: true }),
      row('audit_retention', null, { kind: 'number' }),
      row('edge_cloudflare', 'incomplete', { kind: 'status', page: 'edge' }),
      row('edge_aws', 'off', { kind: 'status', page: 'edge' }),
      row('alert_slack', false, { kind: 'secret', env: 'SHIELDON_NOTIFY_SLACK_WEBHOOK' }),
      row('two_factor', '', { page: 'users' }),
      row('captcha_driver', 'image'),
      row('something_new', 'later'),
    ],
    variables: [
      row('SHIELDON_MCP_ENABLED', false, { kind: 'bool', config: 'shieldon.mcp.enabled', env: 'SHIELDON_MCP_ENABLED' }),
      row('SHIELDON_EDGE_CLOUDFLARE_API_TOKEN', true, { kind: 'secret', config: 'shieldon.edge.providers.cloudflare.api_token', env: 'SHIELDON_EDGE_CLOUDFLARE_API_TOKEN', page: 'edge' }),
    ],
    storage: [store('counters', 'shared'), store('rules', 'database'), store('logs', 'database'), store('settings', 'database'), store('settings_cache', 'shared')],
    health: {
      network: false,
      counts: { ok: 2, warn: 1, fail: 0, skip: 0 },
      checks: [
        { label: 'Counter store', status: 'ok', detail: 'CacheCounterStore' },
        { label: 'Counter cache store', status: 'warn', detail: '"file" uses the file driver' },
        { label: '', status: 'ok', detail: 'more about it' },
      ],
    },
    config_file: 'config/shieldon.php',
    ...overrides,
  };
}

const table = (name: string) => screen.findByRole('table', { name });

describe('SystemPage', () => {
  it('shows the health checks, the install, the features and the variables, never a secret', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/system': { body: info() } });
    await renderPanel('/system', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'System' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'System' })).toHaveAttribute('aria-current', 'page');

    const health = await table('Health checks');
    const checks = within(health).getAllByRole('row');
    expect(checks[1]).toHaveTextContent('Counter store');
    expect(checks[1]).toHaveTextContent('OK');
    expect(checks[2]).toHaveTextContent('Warning');
    expect(checks[3]).toHaveTextContent('More about the check above');
    expect(screen.getByLabelText('Results')).toHaveTextContent('OK: 2Warning: 1Failed: 0Skipped: 0');
    expect(screen.getByText(/run each time this page loads/)).toBeInTheDocument();

    const install = within(await table('Install'));
    expect(install.getByRole('row', { name: /Shieldon 3\.0\.0/ })).toBeInTheDocument();
    expect(install.getByRole('row', { name: /Environment/ })).toHaveTextContent('production.env: APP_ENVConfig: app.env');
    expect(install.getByRole('row', { name: /Debug mode/ })).toHaveTextContent('No');
    expect(install.getByRole('row', { name: /Application key/ })).toHaveTextContent('Set');
    expect(install.getByRole('row', { name: /Sign-in/ })).toHaveTextContent("Shieldon's own accounts");
    expect(install.getByRole('row', { name: /Idle sign-out/ })).toHaveTextContent('30 minutes');
    expect(install.getByRole('row', { name: /Panel domain/ })).toHaveTextContent('——');

    const features = within(await table('Features'));
    expect(features.getByRole('row', { name: /^Firewall On/ })).toHaveTextContent('On');
    expect(features.getByRole('row', { name: /^Firewall log/ })).toHaveTextContent('Off');
    const mcp = features.getByRole('row', { name: /^MCP server/ });
    expect(mcp).toHaveTextContent('Turned off');
    expect(mcp).toHaveTextContent('SHIELDON_MCP_ENABLED=false');
    expect(within(mcp).getByRole('link', { name: 'On the API keys page' })).toHaveAttribute('href', '/shieldon/api-keys');
    expect(features.getByRole('row', { name: /laravel\/mcp installed/ })).toHaveTextContent('Yes');
    expect(features.getByRole('row', { name: /^REST API/ })).toHaveTextContent('Available');
    const retention = features.getByRole('row', { name: /^Log retention/ });
    expect(retention).toHaveTextContent('7 days');
    expect(retention).toHaveTextContent('Stored in the panel');
    expect(within(retention).getByRole('link', { name: 'On the Settings page' })).toHaveAttribute('href', '/shieldon/settings');
    expect(features.getByRole('row', { name: /Audit log retention/ })).toHaveTextContent('Kept forever');
    expect(features.getByRole('row', { name: /^Cloudflare/ })).toHaveTextContent('Settings incomplete');
    expect(features.getByRole('row', { name: /^AWS WAF/ })).toHaveTextContent('Not used');
    expect(features.getByRole('row', { name: /Alerts to Slack/ })).toHaveTextContent('Not set');
    expect(features.getByRole('row', { name: /Two-factor required for/ })).toHaveTextContent('Not required');
    expect(features.getByRole('row', { name: /^CAPTCHA/ })).toHaveTextContent('image');
    expect(features.getByRole('row', { name: /something_new/ })).toHaveTextContent('later');

    expect(screen.getByText(/Every variable config\/shieldon\.php reads/)).toBeInTheDocument();
    const variables = within(await table('Environment variables'));
    const token = variables.getByRole('row', { name: /SHIELDON_EDGE_CLOUDFLARE_API_TOKEN/ });
    expect(token).toHaveTextContent('Set');
    expect(token).toHaveTextContent('Config: shieldon.edge.providers.cloudflare.api_token');
    expect(token).not.toHaveTextContent('.env:');
    expect(within(token).getByRole('link', { name: 'On the Edge firewalls page' })).toHaveAttribute('href', '/shieldon/edge');

    // Nothing is cached, so nothing to warn about.
    expect(screen.queryByText(/The configuration is cached/)).toBeNull();
  });

  it('says where each kind of data is kept, its driver, and whether every server shares it', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/system': { body: info() } });
    await renderPanel('/system', fetcher);

    const storage = within(await table('Where data is kept'));
    expect(screen.getByText(/only starts the counters over: no ban is lifted/)).toBeInTheDocument();
    expect(storage.getByRole('row', { name: /^Counters/ })).toHaveTextContent('Cache store redisDriver: redisConfig: shieldon.counters.cache_storeSharedEvery server and worker sees the same data.');
    expect(storage.getByRole('row', { name: /^Allows and bans/ })).toHaveTextContent('Database connection mysqlDriver: mysql · Table: shieldon_rules');
    expect(storage.getByRole('row', { name: /^Allows and bans/ })).toHaveTextContent('Kept until removed');
    expect(storage.getAllByRole('row')).toHaveLength(6);
  });

  it('says what each store\'s driver means for the data in it', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/system': {
        body: info({
          storage: [
            store('counters', 'per_request', { store: 'array', driver: 'array' }),
            store('rules', 'custom', { store: null, driver: null, table: null, class: 'App\\Firewall\\RedisRules' }),
            store('logs', 'undefined', { store: 'missing', driver: null, table: 'shieldon_logs' }),
            store('settings', 'database'),
            store('settings_cache', 'single_server', { store: 'file', driver: 'file' }),
          ],
        }),
      },
    });
    const { unmount } = await renderPanel('/system', fetcher);

    let storage = within(await table('Where data is kept'));
    expect(storage.getByRole('row', { name: /^Counters/ })).toHaveTextContent('Counts nothing');
    expect(storage.getByRole('row', { name: /^Counters/ })).toHaveTextContent('The array driver forgets everything after each request');
    expect(storage.getByRole('row', { name: /^Allows and bans/ })).toHaveTextContent('The app\'s own class, bound in place of Shieldon\'s:App\\Firewall\\RedisRulesCustom');
    expect(storage.getByRole('row', { name: /^Firewall log/ })).toHaveTextContent('Driver: not defined');
    expect(storage.getByRole('row', { name: /^Firewall log/ })).toHaveTextContent('Not defined');
    expect(storage.getByRole('row', { name: /^Copy of the settings/ })).toHaveTextContent('reaches the others only when their copy expires');
    unmount();

    const { fetcher: other } = fakeFetch({
      'GET /shieldon/api/system': {
        body: info({
          storage: [
            store('counters', 'single_server', { store: 'file', driver: 'file' }),
            store('rules', 'database', { store: null }),
            store('logs', 'database'),
            store('settings', 'database'),
            store('settings_cache', 'unknown', { store: 'mine', driver: 'mongodb' }),
          ],
        }),
      },
    });
    await renderPanel('/system', other);

    storage = within(await table('Where data is kept'));
    expect(storage.getByRole('row', { name: /^Counters/ })).toHaveTextContent('requests spread over the servers slip under the limits');
    expect(storage.getByRole('row', { name: /^Allows and bans/ })).toHaveTextContent('Database connection —');
    expect(storage.getByRole('row', { name: /^Copy of the settings/ })).toHaveTextContent('Shieldon does not know the mongodb driver');
  });

  it('says an sqlite file keeps the data on one server', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/system': {
        body: info({
          storage: [
            store('counters', 'single_server', { store: 'database', driver: 'database' }),
            store('rules', 'single_server', { store: 'sqlite', driver: 'sqlite' }),
            store('logs', 'single_server', { store: 'sqlite', driver: 'sqlite' }),
            store('settings', 'single_server', { store: 'sqlite', driver: 'sqlite' }),
            store('settings_cache', 'single_server', { store: 'database', driver: 'database' }),
          ],
        }),
      },
    });
    await renderPanel('/system', fetcher);

    const storage = within(await table('Where data is kept'));
    expect(storage.getByRole('row', { name: /^Counters/ })).toHaveTextContent('The database cache is on an sqlite file');
    expect(storage.getByRole('row', { name: /^Allows and bans/ })).toHaveTextContent('One server only');
    expect(storage.getByRole('row', { name: /^Allows and bans/ })).toHaveTextContent('An sqlite database is a file on this server');
    expect(storage.getByRole('row', { name: /^Copy of the settings/ })).toHaveTextContent('reaches the others only when their copy expires');
  });

  it('warns when the configuration or the routes are cached, and says how to re-cache', async () => {
    const cached = info();
    cached.install = cached.install.map((item) =>
      item.id === 'config_cached' || item.id === 'routes_cached' ? { ...item, value: true, command: `php artisan ${item.id === 'config_cached' ? 'config' : 'route'}:cache` } : item,
    );
    cached.features = [
      row('mcp', 'not_routed', { kind: 'status' }),
      row('rest_api', 'not_routed', { kind: 'status' }),
      row('debug', true, { kind: 'bool' }),
      row('auth_mode', 'gate', { kind: 'status' }),
      row('alert_throttle', null, { kind: 'number' }),
      row('session_minutes', null, { kind: 'number' }),
      row('nothing', null, { config: 'shieldon.nothing' }),
      row('bare', 'x'),
      row('edge_azure', 'brand_new', { kind: 'status' }),
    ];
    cached.config_file = null;
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/system': { body: cached } });
    await renderPanel('/system', fetcher);

    expect(await screen.findByText(/The configuration is cached/)).toHaveTextContent('php artisan config:cache');
    expect(screen.getByText(/The routes are cached, so turning/)).toHaveTextContent('php artisan route:cache');

    const install = within(await table('Install'));
    expect(install.getByRole('row', { name: /Configuration cached/ })).toHaveTextContent('Yesphp artisan config:cache');

    const features = within(await table('Features'));
    expect(features.getByRole('row', { name: /^MCP server/ })).toHaveTextContent('Not in the cached routes');
    expect(features.getByRole('row', { name: /^MCP server/ })).toHaveTextContent('there is no /mcp yet');
    expect(features.getByRole('row', { name: /^REST API/ })).toHaveTextContent('made while the REST API was off');
    expect(features.getByRole('row', { name: /^Debug mode/ })).toHaveTextContent('Yes');
    expect(features.getByRole('row', { name: /^Sign-in/ })).toHaveTextContent("The app's users (viewShieldon gate)");
    expect(features.getByRole('row', { name: /^Alert throttle/ })).toHaveTextContent('Off: every alert is sent');
    expect(features.getByRole('row', { name: /^Idle sign-out/ })).toHaveTextContent('—');
    expect(features.getByRole('row', { name: /^nothing/ })).toHaveTextContent('—Config: shieldon.nothing');
    expect(features.getByRole('row', { name: /^bare/ })).toHaveTextContent('x—');
    // A state a newer server sends that this panel has no words for yet.
    expect(features.getByRole('row', { name: /^Azure WAF/ })).toHaveTextContent('brand_new');
    expect(screen.getByText(/Every variable config\/shieldon\.php reads/)).toBeInTheDocument();
  });

  it('runs the network checks on request, and says when they ran too often', async () => {
    let calls = 0;
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/system': { body: info() },
      'POST /shieldon/api/system/network-checks': () => {
        calls += 1;

        if (calls === 1) {
          return {
            body: info({
              health: { network: true, counts: { ok: 1, warn: 0, fail: 1, skip: 0 }, checks: [{ label: 'Edge cloudflare', status: 'fail', detail: 'Cloudflare answered with HTTP 403' }] },
            }),
          };
        }

        return calls === 2 ? { status: 429, body: { message: 'Too Many Attempts.' } } : { status: 500, body: { message: 'Boom' } };
      },
    });
    await renderPanel('/system', fetcher);

    const run = await screen.findByRole('button', { name: 'Run network checks' });
    await userEvent.click(run);

    expect(await screen.findByText('Network checks ran: each edge firewall was asked for its list.')).toBeInTheDocument();
    expect(within(await table('Health checks')).getAllByRole('row')[1]).toHaveTextContent('Edge cloudflareFailedCloudflare answered with HTTP 403');
    expect(screen.getByText(/each edge firewall was asked for its list\.$/, { selector: 'p.mt-1' })).toBeInTheDocument();

    await userEvent.click(run);
    expect(await screen.findByText('Network checks ran a moment ago. Wait a minute, then try again.')).toBeInTheDocument();

    await userEvent.click(run);
    expect(await screen.findByText('Something went wrong: Boom')).toBeInTheDocument();
  });

  it('offers no network checks without edge:test, and no links to pages the account cannot open', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/auth/session': { body: session() },
      'GET /shieldon/api/auth/session': {
        body: session({ user: account({ role: 'admin', permissions: ['system:view'] }) }),
      },
      'GET /shieldon/api/system': { body: info() },
    });
    await renderPanel('/system', fetcher);

    const features = within(await table('Features'));
    expect(screen.queryByRole('button', { name: 'Run network checks' })).toBeNull();
    expect(screen.queryByText(/Network checks also ask/)).toBeNull();
    expect(within(features.getByRole('row', { name: /^Log retention/ })).queryByRole('link')).toBeNull();
    expect(features.getByRole('row', { name: /^Log retention/ })).toHaveTextContent('On the Settings page');
  });

  it('is not in the menu for those without system:view, and says why when opened', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: viewer() } });
    await renderPanel('/system', fetcher);

    expect(await screen.findByText(/You do not have permission to see this page/)).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'System' })).toBeNull();
    expect(ALL_PERMISSIONS).toContain('system:view');
  });

  it('says when the report cannot be read, and asks again', async () => {
    let answer: { status: number; body: unknown } = { status: 403, body: { message: 'Forbidden' } };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/system': () => answer });
    await renderPanel('/system', fetcher);

    expect(await screen.findByRole('alert')).toHaveTextContent('You do not have permission to do this.');

    answer = { status: 200, body: info() };
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    await waitFor(() => {
      expect(screen.getByRole('table', { name: 'Install' })).toBeInTheDocument();
    });
  });
});
