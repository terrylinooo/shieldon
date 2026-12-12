import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { EdgeOverview, Setting } from '../src/api/types';
import { EDGE_DOCS } from '../src/pages/EdgePage';
import { fakeFetch, renderPanel, setting, viewer, session, account } from './helpers';

const text = (key: string, value: string | null = null, extra: Partial<Setting> = {}) =>
  setting({ key, type: 'nullable_string', value, default: value, ...extra });

const secret = (key: string, extra: Partial<Setting> = {}) =>
  setting({ key, type: 'secret', set: false, default_set: false, ...extra });

function edgeSettings(extra: Partial<Record<string, Partial<Setting>>> = {}): Setting[] {
  const list: Setting[] = [
    setting({ key: 'edge.drivers', type: 'names', value: ['cloudflare'], default: ['gcp'], stored: true, suggestions: ['cloudflare', 'aws', 'google', 'azure'] }),
    setting({ key: 'edge.dry_run', type: 'bool', value: false, default: false }),
    setting({ key: 'edge.sync_on_change', type: 'bool', value: true, default: true }),
    setting({ key: 'edge.skip_trusted_bots', type: 'bool', value: true, default: true }),
    setting({ key: 'edge.max_entries', type: 'int', min: 1, max: 1000000, value: 1000, default: 1000 }),
    setting({ key: 'edge.never_block', type: 'ip_ranges', value: [], default: [] }),
    secret('edge.providers.cloudflare.api_token', { set: true, default_set: true }),
    text('edge.providers.cloudflare.account_id', '0123456789abcdef0123456789abcdef'),
    text('edge.providers.cloudflare.list_id'),
    text('edge.providers.aws.access_key_id'),
    secret('edge.providers.aws.secret_access_key', { stored: true, set: true, default_set: false }),
    secret('edge.providers.aws.session_token'),
    text('edge.providers.aws.region'),
    text('edge.providers.aws.scope', 'REGIONAL'),
    text('edge.providers.aws.ipv4_set_name'),
    text('edge.providers.aws.ipv4_set_id'),
    text('edge.providers.aws.ipv6_set_name'),
    text('edge.providers.aws.ipv6_set_id'),
    secret('edge.providers.google.credentials'),
    text('edge.providers.google.project_id'),
    text('edge.providers.google.location', 'global'),
    text('edge.providers.google.ipv4_group'),
    text('edge.providers.google.ipv6_group'),
    text('edge.providers.azure.tenant_id'),
    text('edge.providers.azure.client_id'),
    secret('edge.providers.azure.client_secret'),
    text('edge.providers.azure.subscription_id'),
    text('edge.providers.azure.resource_group'),
    text('edge.providers.azure.policy_name'),
    text('edge.providers.azure.policy_type', 'front_door'),
    text('edge.providers.azure.match_variable'),
    setting({ key: 'edge.providers.azure.ipv6', type: 'bool', value: false, default: false }),
    setting({ key: 'rules.ip.deny_all', type: 'bool', value: false, default: false }),
  ];

  return list.map((item) => ({ ...item, ...extra[item.key] }));
}

const overview = (extra: Partial<EdgeOverview> = {}): EdgeOverview => ({
  drivers: ['cloudflare'],
  dry_run: false,
  max_entries: 1000,
  problems: {},
  syncs: [],
  trusted_proxy: null,
  ...extra,
});

type Answer = Parameters<typeof fakeFetch>[0][string];

function api(handlers: Record<string, Answer> = {}, settings = edgeSettings(), edge = overview()) {
  return fakeFetch({
    'GET /shieldon/api/settings': { body: { settings } },
    'PUT /shieldon/api/settings': { body: { settings } },
    'GET /shieldon/api/edge': { body: edge },
    ...handlers,
  });
}

async function card(name: string): Promise<HTMLElement> {
  return (await screen.findByRole('heading', { name })).closest('section') as HTMLElement;
}

/** Open a tab of the page and return the card of the same name. */
async function tab(name: string): Promise<HTMLElement> {
  const tabs = await screen.findByRole('navigation', { name: 'Edge firewall sections' });
  await userEvent.click(within(tabs).getByRole('link', { name: new RegExp(`^${name}`) }));

  return card(name);
}

describe('EdgePage', () => {
  it('is in the menu and shows the options, one card per provider with its guide, and the status', async () => {
    const { fetcher } = api();
    await renderPanel('/', fetcher);

    await userEvent.click(screen.getByRole('link', { name: 'Edge firewalls' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Edge firewalls' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Sync status' })).toBeInTheDocument();

    const general = await card('All providers');
    expect(within(general).getByRole('checkbox', { name: 'Dry run: only report what a sync would change' })).not.toBeChecked();
    expect(within(general).getByRole('spinbutton', { name: 'Most bans per provider' })).toHaveAccessibleDescription(
      'The most recent bans first; keep it within the provider’s limit. · Config value: 1000 · From 1 to 1000000.',
    );
    expect(within(general).getByText('Cloudflare', { selector: 'p' })).toBeInTheDocument();
    expect(within(general).getByText('None: Laravel’s TrustProxies decides the client IP.')).toBeInTheDocument();
    // Settings that are not the edge's stay on the Settings page.
    expect(screen.queryByRole('checkbox', { name: 'Deny every address not allowed' })).not.toBeInTheDocument();

    const tabs = screen.getByRole('navigation', { name: 'Edge firewall sections' });
    expect(within(tabs).getAllByRole('link').map((link) => link.textContent)).toEqual([
      'Overview',
      'Cloudflare(on)',
      'AWS WAF',
      'Google Cloud Armor',
      'Azure WAF',
    ]);
    expect(within(tabs).getByRole('link', { name: 'Overview' })).toHaveAttribute('aria-current', 'page');
    expect(screen.getByRole('heading', { name: 'Edge network ranges' })).toBeInTheDocument();
    // Each provider is on its own tab.
    expect(screen.queryByRole('heading', { name: 'AWS WAF' })).not.toBeInTheDocument();

    const aws = await tab('AWS WAF');
    expect(screen.queryByRole('heading', { name: 'All providers' })).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Sync status' })).not.toBeInTheDocument();
    expect(within(aws).getByRole('link', { name: 'How to set up AWS WAF with the least permissions' })).toHaveAttribute(
      'href',
      `${EDGE_DOCS}#aws-waf-p2-done`,
    );
    expect(within(aws).getByRole('checkbox', { name: 'Push bans to AWS WAF' })).not.toBeChecked();
    expect(within(aws).getByRole('combobox', { name: 'Scope' })).toHaveValue('REGIONAL');
    expect(within(aws).getByText('Region')).toBeInTheDocument();

    expect(within(aws).getAllByText(/Write-only: stored encrypted and never shown again\./).length).toBeGreaterThan(0);

    const cloudflare = await tab('Cloudflare');
    expect(within(cloudflare).getByRole('checkbox', { name: 'Push bans to Cloudflare' })).toBeChecked();
    expect(within(cloudflare).getByText('from config')).toBeInTheDocument();
    expect(within(cloudflare).getByRole('textbox', { name: 'Account ID' })).toHaveValue('0123456789abcdef0123456789abcdef');
    // The token comes from .env: the panel did not encrypt it, a new one it would.
    expect(within(cloudflare).getByText(/Comes from \.env or config\/shieldon\.php, not stored here\./)).toBeInTheDocument();
    expect(within(cloudflare).queryByText(/^Write-only/)).not.toBeInTheDocument();
  });

  it('switches providers on and off and saves the fields and credentials typed', async () => {
    const { fetcher, calls } = api();
    await renderPanel('/edge', fetcher);

    const aws = await tab('AWS WAF');
    await userEvent.click(within(aws).getByRole('checkbox', { name: 'Push bans to AWS WAF' }));
    await userEvent.type(within(aws).getByRole('textbox', { name: 'Access key ID' }), 'AKIDEXAMPLE');
    await userEvent.type(within(aws).getByRole('textbox', { name: 'Region' }), 'eu-west-1');
    await userEvent.click(within(aws).getByRole('button', { name: 'Enter' }));
    const sessionToken = within(aws).getByLabelText('New value for Session token');
    expect(sessionToken).toHaveAttribute('type', 'password');
    expect(sessionToken).toHaveAttribute('autocomplete', 'new-password');
    await userEvent.type(sessionToken, 'session-secret');
    expect(screen.getByRole('link', { name: /^AWS WAF/ })).toHaveTextContent('AWS WAF(on)');

    // The changes on one tab are kept while another is open, and saved with the rest.
    const cloudflare = await tab('Cloudflare');
    await userEvent.click(within(cloudflare).getByRole('checkbox', { name: 'Push bans to Cloudflare' }));
    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Replace' }));
    await userEvent.type(within(cloudflare).getByLabelText('New value for API token'), 'new-token');

    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    expect(await screen.findByText('Settings saved.')).toBeInTheDocument();
    expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({
      values: {
        'edge.drivers': ['aws'],
        'edge.providers.aws.access_key_id': 'AKIDEXAMPLE',
        'edge.providers.aws.region': 'eu-west-1',
        'edge.providers.aws.session_token': 'session-secret',
        'edge.providers.cloudflare.api_token': 'new-token',
      },
      forget: [],
    });
    expect(calls.filter((call) => call.method === 'GET' && call.url.pathname === '/shieldon/api/edge')).toHaveLength(2);
  });

  it('clears a credential, or puts the configured one back', async () => {
    const { fetcher, calls } = api();
    await renderPanel('/edge/cloudflare', fetcher);

    const cloudflare = await card('Cloudflare');
    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Clear' }));
    expect(within(cloudflare).getByText('Will be cleared')).toBeInTheDocument();
    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Undo' }));
    expect(within(cloudflare).queryByText('Will be cleared')).not.toBeInTheDocument();
    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Clear' }));

    // Stored here, not in the configuration: "Use config value" leaves it unset.
    const aws = await tab('AWS WAF');
    const stored = within(aws).getByText('Secret access key').parentElement as HTMLElement;
    expect(within(stored).getByText('Set')).toBeInTheDocument();
    await userEvent.click(within(stored).getByRole('button', { name: 'Use config value' }));
    expect(within(stored).getByText('Not set')).toBeInTheDocument();
    expect(within(stored).queryByRole('button', { name: 'Replace' })).not.toBeInTheDocument();

    // A replacement left empty changes nothing.
    await userEvent.click(within(aws).getAllByRole('button', { name: 'Enter' })[0] as HTMLElement);
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    await waitFor(() => {
      expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({
        values: { 'edge.providers.cloudflare.api_token': null },
        forget: ['edge.providers.aws.secret_access_key'],
      });
    });
  });

  it('cancels a replacement', async () => {
    const { fetcher } = api();
    await renderPanel('/edge/cloudflare', fetcher);

    const cloudflare = await card('Cloudflare');
    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Replace' }));
    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Cancel' }));

    expect(within(cloudflare).queryByLabelText('New value for API token')).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    expect(screen.getByText('Nothing to save.')).toBeInTheDocument();
  });

  it('takes the Google key typed or from its file', async () => {
    const { fetcher, calls } = api();
    await renderPanel('/edge/google', fetcher);

    const google = await card('Google Cloud Armor');
    await userEvent.click(within(google).getByRole('button', { name: 'Enter' }));
    const key = within(google).getByLabelText('New value for Service account key (JSON)');
    expect(key.tagName).toBe('TEXTAREA');
    fireEvent.change(key, { target: { value: '{"typed": true}' } });

    const upload = within(google).getByLabelText('Load from a file');
    await userEvent.upload(upload, new File(['{"type": "service_account"}'], 'key.json', { type: 'application/json' }));
    await waitFor(() => {
      expect(key).toHaveValue('{"type": "service_account"}');
    });
    fireEvent.change(upload, { target: { files: [] } });

    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    await waitFor(() => {
      expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({
        values: { 'edge.providers.google.credentials': '{"type": "service_account"}' },
        forget: [],
      });
    });
  });

  it('brings the configured providers back', async () => {
    const { fetcher, calls } = api();
    await renderPanel('/edge', fetcher);

    const general = await card('All providers');
    await userEvent.click(within(general).getByRole('button', { name: 'Use config value' }));
    await userEvent.click(within(general).getByRole('button', { name: 'Keep this value' }));
    expect(within(general).getByText('Cloudflare', { selector: 'p' })).toBeInTheDocument();
    await userEvent.click(within(general).getByRole('button', { name: 'Use config value' }));

    // The configuration lists "gcp", read as Google.
    expect(within(general).getByText('Google Cloud Armor', { selector: 'p' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /^Google Cloud Armor/ })).toHaveTextContent('Google Cloud Armor(on)');
    const google = await tab('Google Cloud Armor');
    expect(within(google).getByRole('checkbox', { name: 'Push bans to Google Cloud Armor' })).toBeDisabled();

    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    await waitFor(() => {
      expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({ values: {}, forget: ['edge.drivers'] });
    });
  });

  it('shows where each value comes from and what the server refused', async () => {
    const { fetcher } = api(
      {
        'PUT /shieldon/api/settings': {
          status: 422,
          body: {
            message: 'Invalid.',
            errors: {
              'edge.providers.cloudflare.list_id': ['The Cloudflare list id must be 32 hexadecimal characters.'],
              'edge.providers.cloudflare.api_token': ['The token was refused.'],
              'edge.drivers': ['"akamai" is not an edge driver.'],
            },
          },
        },
      },
      edgeSettings({ 'edge.drivers': { value: [], default: null, stored: false } }),
      overview({ trusted_proxy: 'cloudflare', problems: { cloudflare: 'Not used.' } }),
    );
    await renderPanel('/edge', fetcher);

    const general = await card('All providers');
    expect(within(general).getByText('None: nothing is pushed.')).toBeInTheDocument();
    expect(await within(general).findByText('Cloudflare', { selector: 'p' })).toBeInTheDocument();

    const cloudflare = await tab('Cloudflare');
    await userEvent.click(within(cloudflare).getByRole('checkbox', { name: 'Push bans to Cloudflare' }));
    await userEvent.type(within(cloudflare).getByRole('textbox', { name: 'IP list ID' }), 'nope');
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('"akamai" is not an edge driver.');
    expect(within(cloudflare).getByRole('textbox', { name: 'IP list ID' })).toHaveAccessibleDescription(
      /must be 32 hexadecimal characters/,
    );
    expect(within(cloudflare).getByText('The token was refused.')).toBeInTheDocument();
    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Replace' }));
    expect(within(cloudflare).getByLabelText('New value for API token')).toHaveAccessibleDescription(/The token was refused\./);
    // A problem the server reports for a provider that is on.
    expect(within(cloudflare).getByText('Not used.')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('link', { name: 'Overview' }));
    const overviewCard = await card('All providers');
    expect(within(overviewCard).getByText('"akamai" is not an edge driver.', { selector: 'p.text-bad' })).toBeInTheDocument();
  });

  it('names a provider it does not know as it is listed', async () => {
    const { fetcher } = api({}, edgeSettings({ 'edge.drivers': { value: ['akamai', 'aws'] } }));
    await renderPanel('/edge', fetcher);

    const general = await card('All providers');
    expect(within(general).getByText('akamai, AWS WAF', { selector: 'p' })).toBeInTheDocument();
  });

  it('marks the fields refused and says why a save failed', async () => {
    let answer: { status: number; body: unknown } = {
      status: 422,
      body: { message: 'Invalid.', errors: { 'edge.max_entries': ['Too many.'] } },
    };
    const { fetcher } = api({ 'PUT /shieldon/api/settings': () => answer });
    await renderPanel('/edge', fetcher);

    const general = await card('All providers');
    await userEvent.click(within(general).getByRole('checkbox', { name: 'Dry run: only report what a sync would change' }));
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Some settings were not saved.');

    answer = { status: 500, body: { message: 'Server Error' } };
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();
  });

  it('tests a provider with its saved settings', async () => {
    const results = [
      { body: { ok: true, provider: 'Cloudflare', held: 1234 } },
      { body: { ok: false, provider: 'Cloudflare', message: 'Cloudflare answered with HTTP 403.' } },
      { status: 429, body: { message: 'Too Many Attempts.' } },
    ];
    const { fetcher, calls } = api({ 'POST /shieldon/api/edge/test/cloudflare': () => results.shift() });
    await renderPanel('/edge/cloudflare', fetcher);

    const cloudflare = await card('Cloudflare');
    expect(within(cloudflare).getByText(/Reads the list with the saved settings/)).toBeInTheDocument();

    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Test connection' }));
    expect(await within(cloudflare).findByText('Connected: Cloudflare holds 1,234 entries.')).toBeInTheDocument();

    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Test connection' }));
    expect(await within(cloudflare).findByText('Test failed: Cloudflare answered with HTTP 403.')).toBeInTheDocument();

    await userEvent.click(within(cloudflare).getByRole('button', { name: 'Test connection' }));
    expect(await within(cloudflare).findByText('Test failed: Something went wrong: Too Many Attempts.')).toBeInTheDocument();

    expect(calls.filter((call) => call.method === 'POST').every((call) => call.headers['X-CSRF-TOKEN'] === 'csrf-token')).toBe(true);
  });

  it('queues a sync now and says what happened', async () => {
    const answers: { status?: number; body: unknown }[] = [
      { body: { queued: true, dry_run: false } },
      { body: { queued: true, dry_run: true } },
      { body: { queued: false, dry_run: false } },
      { status: 422, body: { message: 'No edge firewall is switched on.' } },
      { status: 500, body: { message: 'Server Error' } },
    ];
    const { fetcher } = api({ 'POST /shieldon/api/edge/sync': () => answers.shift() });
    await renderPanel('/edge', fetcher);

    const button = await screen.findByRole('button', { name: 'Sync now' });

    for (const expected of [
      'A sync is queued. The status above updates once it has run.',
      'A dry-run sync is queued: it only reports what it would change.',
      'A sync is queued already and has not started yet.',
      'No edge firewall is switched on.',
      'Something went wrong: Server Error',
    ]) {
      await userEvent.click(button);
      expect(await screen.findByText(expected)).toBeInTheDocument();
    }
  });

  it('says why the settings did not load, and shows the providers a server without the settings has', async () => {
    let answer: { status: number; body: unknown } = { status: 500, body: { message: 'Server Error' } };
    const { fetcher } = api({ 'GET /shieldon/api/settings': () => answer });
    await renderPanel('/edge/cloudflare', fetcher);

    expect(await screen.findByText('Something went wrong: Server Error', {}, { timeout: 3000 })).toBeInTheDocument();

    answer = { status: 200, body: { settings: [] } };
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));

    const cloudflare = await card('Cloudflare');
    expect(within(cloudflare).getByRole('checkbox', { name: 'Push bans to Cloudflare' })).toBeDisabled();
    expect(within(cloudflare).queryByRole('textbox')).not.toBeInTheDocument();
  });

  it('goes back to the first tab for a provider it does not know', async () => {
    const { fetcher } = api();
    await renderPanel('/edge/akamai', fetcher);

    expect(await card('All providers')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Overview' })).toHaveAttribute('aria-current', 'page');
  });

  it('names the edge in front in every language', async () => {
    const { fetcher } = api({}, edgeSettings(), overview({ trusted_proxy: 'akamai' }));
    await renderPanel('/edge', fetcher, 'ja');

    expect(await screen.findByRole('heading', { level: 1, name: 'エッジファイアウォール' })).toBeInTheDocument();
    expect(await screen.findByText('akamai')).toBeInTheDocument();
  });
});

describe('credentials and names on the Settings page', () => {
  it('shows a credential an app added as set or not, and a list of names one per line', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/settings': {
        body: {
          settings: [
            secret('app.token', { set: false, default_set: false }),
            setting({ key: 'app.names', type: 'names', value: ['one'], default: [] }),
            setting({ key: 'edge.dry_run', type: 'bool', value: false, default: false }),
          ],
        },
      },
      'PUT /shieldon/api/settings': { body: { settings: [] } },
    });
    await renderPanel('/settings', fetcher);

    expect(await screen.findByText('Not set')).toBeInTheDocument();
    // The edge settings have a page of their own.
    expect(screen.queryByRole('checkbox', { name: 'Dry run: only report what a sync would change' })).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Enter' }));
    await userEvent.type(screen.getByLabelText('New value for app.token'), 'abc');
    await userEvent.type(screen.getByRole('textbox', { name: 'app.names' }), '{Enter}Two');
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    await waitFor(() => {
      expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({
        values: { 'app.token': 'abc', 'app.names': ['one', 'Two'] },
        forget: [],
      });
    });
  });

  it('shows a Viewer the options without a way to change them, sync or test', async () => {
    const { fetcher } = api({ 'GET /shieldon/api/auth/session': { body: viewer() } });
    await renderPanel('/edge/cloudflare', fetcher);

    const cloudflare = await card('Cloudflare');
    expect(screen.getByText('You can see the settings, but not change them.')).toBeInTheDocument();
    expect(within(cloudflare).getByLabelText('Account ID')).toBeDisabled();
    expect(within(cloudflare).getByRole('checkbox', { name: 'Push bans to Cloudflare' })).toBeDisabled();
    expect(within(cloudflare).queryByRole('button', { name: 'Test connection' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Sync now' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Save changes' })).toBeNull();
  });

  it('keeps the credentials closed to someone who may change settings but not credentials', async () => {
    const permissions = ['dashboard:view', 'edge:view', 'settings:view', 'settings:update', 'edge_credentials:view'];
    const { fetcher } = api({ 'GET /shieldon/api/auth/session': { body: session({ user: account({ role: 'operator', permissions }) }) } });
    await renderPanel('/edge/cloudflare', fetcher);

    const cloudflare = await card('Cloudflare');
    expect(within(cloudflare).getByLabelText('Account ID')).toBeEnabled();
    expect(screen.queryByText('You can see the settings, but not change them.')).toBeNull();
    expect(within(cloudflare).getByRole('button', { name: 'Replace' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Save changes' })).toBeInTheDocument();
  });
});
