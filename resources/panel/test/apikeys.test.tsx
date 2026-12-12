import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { ApiKey, ApiKeysOverview, McpInfo } from '../src/api/types';
import { account, fakeFetch, fill, renderPanel, session } from './helpers';

const TOKEN = 'shd_abcdefghij012345_ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmn';

function key(overrides: Partial<ApiKey> = {}): ApiKey {
  return {
    id: 1,
    prefix: 'shd_abcdefghij012345',
    name: 'deploy',
    account: { id: 1, username: 'admin', name: 'Ada Admin' },
    scopes: ['rules:view', 'rules:create'],
    permissions: ['rules:view', 'rules:create'],
    allowed_ips: [],
    rate_limit: null,
    requires_approval: false,
    bans_per_hour: null,
    expires_at: '2027-03-01T00:00:00+00:00',
    expired: false,
    last_used_at: null,
    last_used_ip: null,
    created_at: '2026-12-01T09:00:00+00:00',
    ...overrides,
  };
}

const MCP_URL = 'https://waf.example.com/shieldon/mcp';

function mcp(overrides: Partial<McpInfo> = {}): McpInfo {
  return {
    status: 'available',
    url: MCP_URL,
    tools: [
      { name: 'explain_ip', scopes: ['rules:view', 'logs:view'], writes: false },
      { name: 'ban_ip', scopes: ['rules:create'], writes: true },
    ],
    ...overrides,
  };
}

function overview(data: ApiKey[] = [key()], limits: Partial<ApiKeysOverview['limits']> = {}, agent: McpInfo = mcp()): ApiKeysOverview {
  return {
    mcp: agent,
    data,
    matrix: [
      { resource: 'dashboard', actions: ['view'], owner_only: false },
      { resource: 'rules', actions: ['view', 'create', 'update', 'delete'], owner_only: false },
      { resource: 'edge', actions: ['create', 'sync'], owner_only: false },
    ],
    limits: { default_days: 90, max_days: 365, never: true, default_rate_limit: 60, max_rate_limit: 1000, max_allowed_ips: 50, default_bans_per_hour: 20, max_bans_per_hour: 1000, ...limits },
  };
}

function row(name: string): HTMLElement {
  return screen.getByRole('rowheader', { name: new RegExp(name) }).closest('tr') as HTMLElement;
}

async function form(): Promise<HTMLElement> {
  await userEvent.click(await screen.findByRole('button', { name: 'Create a key' }));

  return screen.getByRole('heading', { name: 'Create a key' }).closest('section') as HTMLElement;
}

function clipboard(writeText: () => Promise<void>) {
  const spy = vi.fn(writeText);
  Object.defineProperty(navigator, 'clipboard', { value: { writeText: spy }, configurable: true });

  return spy;
}

afterEach(() => {
  Reflect.deleteProperty(navigator, 'clipboard');
});

describe('ApiKeysPage', () => {
  it('lists the keys with their account, scopes, expiry and last use', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/api-keys': {
        body: overview([
          key(),
          key({ id: 2, name: 'orphan', account: null, permissions: [], expires_at: null, allowed_ips: ['10.0.0.0/8', '192.0.2.1'] }),
          key({ id: 3, name: 'old', expired: true, permissions: [], last_used_at: '2026-12-10T09:00:00+00:00', last_used_ip: '203.0.113.5' }),
          key({ id: 4, name: 'demoted', permissions: ['rules:view'] }),
          key({ id: 5, name: 'forever', expires_at: null, permissions: [] }),
          key({ id: 6, name: 'agent', requires_approval: true, bans_per_hour: 5 }),
        ]),
      },
    });
    await renderPanel('/api-keys', fetcher);

    expect(await screen.findByRole('table', { name: 'Keys' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: 'API keys' })).toBeInTheDocument();
    expect(screen.getByRole('banner')).toHaveTextContent('Shieldon/API keys');
    expect(screen.getByText('6 in all')).toBeInTheDocument();
    expect(row('agent')).toHaveTextContent('Writes need approval');
    expect(row('agent')).toHaveTextContent('At most 5 bans an hour');
    expect(row('deploy')).not.toHaveTextContent('Writes need approval');
    expect(row('deploy')).not.toHaveTextContent('bans an hour');
    expect(row('deploy')).toHaveTextContent('shd_abcdefghij012345…');
    expect(row('deploy')).toHaveTextContent('@admin');
    expect(row('deploy')).toHaveTextContent('rules:view, rules:create');
    expect(row('deploy')).toHaveTextContent('Never');
    expect(row('orphan')).toHaveTextContent('Account deleted');
    expect(row('orphan')).toHaveTextContent('Only from 10.0.0.0/8, 192.0.2.1');
    expect(within(row('orphan')).getAllByText('Never')).toHaveLength(2);
    expect(row('old')).toHaveTextContent('Expired');
    expect(row('old')).toHaveTextContent('203.0.113.5');
    expect(row('old')).not.toHaveTextContent('Does nothing now');
    expect(row('deploy')).not.toHaveTextContent('Can only use');
    expect(row('demoted')).toHaveTextContent('Can only use rules:view now: its account no longer holds the rest.');
    expect(row('forever')).toHaveTextContent('Does nothing now');
    expect(row('orphan')).not.toHaveTextContent('Does nothing now');
  });

  it('says when there is no key yet', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/api-keys': { body: overview([]) } });
    await renderPanel('/api-keys', fetcher);

    expect(await screen.findByText('No key yet.')).toBeInTheDocument();
  });

  it('makes a read-only key by default and shows its token once, with a copy button', async () => {
    let list = overview([]);
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/api-keys': () => ({ body: list }),
      'POST /shieldon/api/api-keys': () => {
        list = overview([key({ name: 'ci' })]);
        return { status: 201, body: { data: key({ name: 'ci' }), token: TOKEN } };
      },
    });
    await renderPanel('/api-keys', fetcher);
    const card = await form();

    expect(within(card).getByRole('checkbox', { name: 'Dashboard: View' })).toBeChecked();
    expect(within(card).getByRole('checkbox', { name: 'Rules: View' })).toBeChecked();
    expect(within(card).getByRole('checkbox', { name: 'Rules: Create' })).not.toBeChecked();
    expect(within(card).queryByRole('checkbox', { name: 'Edge firewalls: View' })).toBeNull();
    expect(within(card).getByRole('option', { name: 'Never' })).toBeInTheDocument();

    await fill(within(card).getByLabelText('Name'), 'ci');
    await userEvent.click(within(card).getByRole('button', { name: 'Create key' }));

    expect(await screen.findByRole('heading', { name: 'The key ci is created' })).toBeInTheDocument();
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({
      name: 'ci',
      scopes: ['dashboard:view', 'rules:view'],
      expires_in_days: 90,
      never_expires: false,
      allowed_ips: [],
      rate_limit: null,
      requires_approval: true,
      bans_per_hour: null,
    });
    expect(screen.queryByRole('heading', { name: 'Create a key' })).toBeNull();

    const copied = clipboard(() => Promise.resolve());
    const field = screen.getByLabelText('Key');
    expect(field).toHaveValue(TOKEN);
    await userEvent.click(field);
    await userEvent.click(screen.getByRole('button', { name: 'Copy' }));

    expect(await screen.findByText('Copied.')).toBeInTheDocument();
    expect(copied).toHaveBeenCalledWith(TOKEN);
    expect(await screen.findByRole('rowheader', { name: /ci/ })).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'I have saved it' }));
    expect(screen.queryByLabelText('Key')).toBeNull();
    expect(screen.getByRole('button', { name: 'Create a key' })).toBeInTheDocument();
  });

  it('sends the scopes ticked, the addresses, the rate and a key that never expires', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/api-keys': { body: overview([]) },
      'POST /shieldon/api/api-keys': { status: 201, body: { data: key(), token: TOKEN } },
    });
    await renderPanel('/api-keys', fetcher);
    const card = await form();

    await fill(within(card).getByLabelText('Name'), 'agent');
    await userEvent.click(within(card).getByRole('checkbox', { name: 'Rules: Create' }));
    await userEvent.click(within(card).getByRole('checkbox', { name: 'Dashboard: View' }));
    await userEvent.selectOptions(within(card).getByLabelText('Expires after'), 'never');
    await fill(within(card).getByLabelText('Only from these addresses'), '192.0.2.1, 10.0.0.0/8\n2001:db8::/32 ');
    await fill(within(card).getByLabelText('Requests a minute'), '30');
    await fill(within(card).getByLabelText('Bans an hour'), '0');
    await userEvent.click(within(card).getByRole('checkbox', { name: 'Writes need a person\'s approval' }));
    await userEvent.click(within(card).getByRole('button', { name: 'Create key' }));

    await screen.findByLabelText('Key');
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({
      name: 'agent',
      scopes: ['rules:view', 'rules:create'],
      expires_in_days: null,
      never_expires: true,
      allowed_ips: ['192.0.2.1', '10.0.0.0/8', '2001:db8::/32'],
      rate_limit: 30,
      requires_approval: false,
      bans_per_hour: 0,
    });
  });

  it('says when the browser will not copy', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/api-keys': { body: overview([]) },
      'POST /shieldon/api/api-keys': { status: 201, body: { data: key(), token: TOKEN } },
    });
    await renderPanel('/api-keys', fetcher);
    const card = await form();
    await fill(within(card).getByLabelText('Name'), 'ci');
    await userEvent.click(within(card).getByRole('button', { name: 'Create key' }));
    await screen.findByLabelText('Key');

    clipboard(() => Promise.reject(new Error('denied')));
    await userEvent.click(screen.getByRole('button', { name: 'Copy' }));

    expect(await screen.findByText('The browser did not allow copying. Select the key and copy it by hand.')).toBeInTheDocument();
  });

  it('shows the server\'s messages next to the fields, and other failures below', async () => {
    let answer: { status: number; body: unknown } = { status: 422, body: { message: 'Invalid.', errors: { name: ['Name the key.'], 'allowed_ips.1': ['"x" is not an IP address.'], scopes: ['Tick one.'], bans_per_hour: ['At most 1000.'] } } };
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/api-keys': { body: overview([]) },
      'POST /shieldon/api/api-keys': () => answer,
    });
    await renderPanel('/api-keys', fetcher);
    const card = await form();

    await userEvent.click(within(card).getByRole('button', { name: 'Create key' }));

    expect(await within(card).findByText('Name the key.')).toBeInTheDocument();
    expect(within(card).getByLabelText('Name')).toHaveAttribute('aria-invalid', 'true');
    expect(within(card).getByText('"x" is not an IP address.')).toBeInTheDocument();
    expect(within(card).getByText('Tick one.')).toBeInTheDocument();
    expect(within(card).getByLabelText('Bans an hour')).toHaveAttribute('aria-invalid', 'true');
    expect(within(card).getByLabelText('Bans an hour')).toHaveAccessibleDescription('Leave empty for 20; 0 for none. At most 1000.');
    expect(within(card).getByLabelText('Expires after')).toHaveAttribute('aria-invalid', 'false');

    answer = { status: 500, body: { message: 'Server Error', errors: {} } };
    await userEvent.click(within(card).getByRole('button', { name: 'Create key' }));

    expect(await within(card).findByRole('alert')).toHaveTextContent('Server Error');

    await userEvent.click(within(card).getByRole('button', { name: 'Cancel' }));
    expect(screen.queryByRole('heading', { name: 'Create a key' })).toBeNull();
  });

  it('offers only the lengths allowed, the default among them, and never only to Owners', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/api-keys': { body: overview([], { default_days: 45, max_days: 100, never: false }) } });
    await renderPanel('/api-keys', fetcher);
    const card = await form();

    const options = within(within(card).getByLabelText('Expires after')).getAllByRole('option');
    expect(options.map((option) => option.textContent)).toEqual(['30 days', '45 days', '90 days']);
    expect(within(card).getByLabelText('Expires after')).toHaveValue('45');
  });

  it('revokes a key after asking', async () => {
    let list = overview();
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/api-keys': () => ({ body: list }),
      'DELETE /shieldon/api/api-keys/1': () => {
        list = overview([]);
        return { status: 204 };
      },
    });
    await renderPanel('/api-keys', fetcher);
    await screen.findByRole('table', { name: 'Keys' });

    await userEvent.click(screen.getByRole('button', { name: 'Revoke deploy' }));
    expect(screen.getByText('Revoke the key deploy? It stops working at once.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(calls.some((call) => call.method === 'DELETE')).toBe(false);

    await userEvent.click(screen.getByRole('button', { name: 'Revoke deploy' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByText('The key deploy is revoked.')).toBeInTheDocument();
    expect(await screen.findByText('No key yet.')).toBeInTheDocument();
  });

  it('says when a key could not be revoked', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/api-keys': { body: overview() },
      'DELETE /shieldon/api/api-keys/1': { status: 500, body: { message: 'Server Error' } },
    });
    await renderPanel('/api-keys', fetcher);
    await screen.findByRole('table', { name: 'Keys' });

    await userEvent.click(screen.getByRole('button', { name: 'Revoke deploy' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Server Error');
  });

  it('hides making and revoking from those who may only look', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ user: account({ role: 'viewer', permissions: ['api_keys:view'] }) }) },
      'GET /shieldon/api/api-keys': { body: overview() },
    });
    await renderPanel('/api-keys', fetcher);
    await screen.findByRole('table', { name: 'Keys' });

    expect(screen.queryByRole('button', { name: 'Create a key' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Revoke deploy' })).toBeNull();
    expect(screen.queryByRole('columnheader', { name: 'Actions' })).toBeNull();
  });

  it('shows a failure to load, and tries again', async () => {
    let fail = true;
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/api-keys': () => (fail ? { status: 500, body: { message: 'Server Error' } } : { body: overview() }),
    });
    await renderPanel('/api-keys', fetcher);

    expect(await screen.findByRole('alert', {}, { timeout: 3000 })).toHaveTextContent('Server Error');
    fail = false;
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));

    expect(await screen.findByRole('table', { name: 'Keys' })).toBeInTheDocument();
  });

  it('is not offered to the app\'s users in gate mode', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ mode: 'gate', user: null, permissions: ['api_keys:view', 'audit:view'] }) },
      'GET /shieldon/api/audit': { body: { data: [], meta: { total: 0, page: 1, per_page: 25, last_page: 1 } } },
    });
    await renderPanel('/', fetcher);

    await waitFor(() => {
      expect(window.location.pathname).toBe('/shieldon/audit');
    });
    expect(screen.queryByRole('link', { name: 'API keys' })).toBeNull();
    expect(screen.getByRole('link', { name: 'Audit log' })).toBeInTheDocument();
  });
});

describe('Connecting an AI agent', () => {
  function card(): HTMLElement {
    return screen.getByRole('heading', { name: 'Connect an AI agent (MCP)' }).closest('section') as HTMLElement;
  }

  it('shows the endpoint, the client setups with a placeholder, the advice and the tools', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/api-keys': { body: overview([], {}, mcp({ tools: [...mcp().tools, { name: 'future_tool', scopes: ['audit:view'], writes: false }] })) },
    });
    await renderPanel('/api-keys', fetcher);
    await screen.findByRole('heading', { name: 'Connect an AI agent (MCP)' });

    expect(screen.getByRole('link', { name: 'Connect an AI agent' })).toHaveAttribute('href', '#connect-agent');
    expect(document.getElementById('connect-agent')).toContainElement(card());
    expect(within(card()).getByText('Ready')).toBeInTheDocument();
    expect(within(card()).getByLabelText('MCP endpoint')).toHaveValue(MCP_URL);
    expect(within(card()).getByRole('link', { name: 'Read the guide' })).toHaveAttribute('href', 'https://github.com/terrylinooo/shieldon/blob/3.x/docs/3.x/AGENTS.md');
    expect(within(card()).getByRole('link', { name: 'Tool reference' })).toHaveAttribute('href', '/shieldon/api-docs/mcp');
    expect(within(card()).getByText('Recommended setup')).toBeInTheDocument();
    expect(within(card()).getByLabelText('Claude Code')).toHaveTextContent(
      `claude mcp add --transport http shieldon ${MCP_URL} \\ --header "Authorization: Bearer shd_YOUR_KEY"`,
    );
    expect(JSON.parse(within(card()).getByLabelText('Other MCP clients (mcpServers JSON)').textContent)).toEqual({
      mcpServers: { shieldon: { type: 'http', url: MCP_URL, headers: { Authorization: 'Bearer shd_YOUR_KEY' } } },
    });
    expect(within(card()).queryByText('composer require laravel/mcp')).toBeNull();

    const tools = within(card()).getByRole('table', { name: 'Tools' });
    const explain = within(tools).getByRole('rowheader', { name: 'explain_ip' }).closest('tr') as HTMLElement;
    const ban = within(tools).getByRole('rowheader', { name: 'ban_ip' }).closest('tr') as HTMLElement;
    const future = within(tools).getByRole('rowheader', { name: 'future_tool' }).closest('tr') as HTMLElement;
    expect(explain).toHaveTextContent('Why an address was blocked');
    expect(explain).toHaveTextContent('rules:view, logs:view');
    expect(explain).not.toHaveTextContent('Writes');
    expect(ban).toHaveTextContent('Writes; waits for approval if the key says so');
    expect(ban).toHaveTextContent('rules:create');
    expect(future).toHaveTextContent('audit:view');
  });

  it('copies the endpoint and the setups, and says when the browser will not', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/api-keys': { body: overview([]) } });
    await renderPanel('/api-keys', fetcher);
    await screen.findByRole('heading', { name: 'Connect an AI agent (MCP)' });

    const copied = clipboard(() => Promise.resolve());
    await userEvent.click(within(card()).getByRole('button', { name: 'Copy: MCP endpoint' }));
    expect(await within(card()).findByText('Copied.')).toBeInTheDocument();
    expect(copied).toHaveBeenCalledWith(MCP_URL);

    clipboard(() => Promise.reject(new Error('denied')));
    await userEvent.click(within(card()).getByRole('button', { name: 'Copy: Claude Code' }));
    expect(await within(card()).findByText('The browser did not allow copying. Select the text and copy it by hand.')).toBeInTheDocument();
  });

  it('says when the MCP server is turned off', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/api-keys': { body: overview([], {}, mcp({ status: 'disabled' })) } });
    await renderPanel('/api-keys', fetcher);
    await screen.findByRole('heading', { name: 'Connect an AI agent (MCP)' });

    expect(within(card()).getByText('Turned off')).toBeInTheDocument();
    expect(within(card()).getByText(/SHIELDON_MCP_ENABLED=false/)).toHaveTextContent('php artisan config:clear');
    expect(within(card()).queryByText('Ready')).toBeNull();
    expect(within(card()).queryByText('composer require laravel/mcp')).toBeNull();
  });

  it('says how to install laravel/mcp when it is missing', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/api-keys': { body: overview([], {}, mcp({ status: 'not_installed' })) } });
    await renderPanel('/api-keys', fetcher);
    await screen.findByRole('heading', { name: 'Connect an AI agent (MCP)' });

    expect(within(card()).getByText('Not installed')).toBeInTheDocument();
    expect(within(card()).getByLabelText('Install laravel/mcp')).toHaveTextContent('composer require laravel/mcp');
    expect(within(card()).getByRole('button', { name: 'Copy: Install laravel/mcp' })).toBeInTheDocument();
    expect(within(card()).getByText(/needs the laravel\/mcp package/)).toHaveTextContent('php artisan route:cache');
  });

  it('says when the cached routes were made without /mcp', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/api-keys': { body: overview([], {}, mcp({ status: 'not_routed' })) } });
    await renderPanel('/api-keys', fetcher);
    await screen.findByRole('heading', { name: 'Connect an AI agent (MCP)' });

    expect(within(card()).getByText('Not in the cached routes')).toBeInTheDocument();
    expect(within(card()).getByText(/there is no \/mcp yet/)).toHaveTextContent('php artisan route:cache');
    expect(within(card()).queryByText('composer require laravel/mcp')).toBeNull();
  });

  it('fills the new key into the setups once, and forgets it when the card is closed', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/api-keys': { body: overview([]) },
      'POST /shieldon/api/api-keys': { status: 201, body: { data: key({ name: 'claude' }), token: TOKEN } },
    });
    await renderPanel('/api-keys', fetcher);
    const created = await form();
    await fill(within(created).getByLabelText('Name'), 'claude');
    await userEvent.click(within(created).getByRole('button', { name: 'Create key' }));

    const shown = (await screen.findByRole('heading', { name: 'The key claude is created' })).closest('section') as HTMLElement;
    expect(within(shown).getByText('Use it with an AI agent (MCP)')).toBeInTheDocument();
    expect(within(shown).getByLabelText('Claude Code')).toHaveTextContent(`--header "Authorization: Bearer ${TOKEN}"`);
    expect(within(shown).getByLabelText('Other MCP clients (mcpServers JSON)')).toHaveTextContent(`"Authorization": "Bearer ${TOKEN}"`);
    expect(within(shown).queryByText('Ready')).toBeNull();
    expect(within(card()).getByLabelText('Claude Code')).not.toHaveTextContent(TOKEN);

    const copied = clipboard(() => Promise.resolve());
    await userEvent.click(within(shown).getByRole('button', { name: 'Copy: Claude Code' }));
    expect(copied).toHaveBeenCalledWith(`claude mcp add --transport http shieldon ${MCP_URL} \\\n  --header "Authorization: Bearer ${TOKEN}"`);

    await userEvent.click(screen.getByRole('button', { name: 'I have saved it' }));
    expect(document.body).not.toHaveTextContent(TOKEN);
  });

  it('says with the new key when agents cannot connect yet', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/api-keys': { body: overview([], {}, mcp({ status: 'not_installed' })) },
      'POST /shieldon/api/api-keys': { status: 201, body: { data: key(), token: TOKEN } },
    });
    await renderPanel('/api-keys', fetcher);
    const created = await form();
    await fill(within(created).getByLabelText('Name'), 'claude');
    await userEvent.click(within(created).getByRole('button', { name: 'Create key' }));

    const shown = (await screen.findByRole('heading', { name: 'The key deploy is created' })).closest('section') as HTMLElement;
    expect(within(shown).getByText('Not installed')).toBeInTheDocument();
    expect(within(shown).getByLabelText('Claude Code')).toHaveTextContent(TOKEN);
  });
});
