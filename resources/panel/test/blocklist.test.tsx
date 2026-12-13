import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { BlocklistItem, BlocklistPage, Rule } from '../src/api/types';
import { fakeFetch, renderPanel, type Call, viewer } from './helpers';

const rule = (ip: string, extra: Partial<Rule> = {}): Rule => ({
  ip,
  type: 'deny',
  reason: 'manual_ban',
  created_at: '2026-12-11T10:00:00+00:00',
  expires_at: null,
  seconds_left: null,
  attempts: 0,
  last_attempt_at: null,
  ...extra,
});

const item = (cidr: string, status: BlocklistItem['status'], extra: Partial<BlocklistItem> = {}): BlocklistItem => ({
  cidr,
  address: cidr.replace('/32', ''),
  status,
  reason: null,
  rule: rule(cidr.replace('/32', '')),
  ...extra,
});

const meta = (extra: Partial<BlocklistPage['meta']> = {}): BlocklistPage['meta'] => ({
  total: 0,
  page: 1,
  per_page: 25,
  last_page: 1,
  name: 'cloudflare',
  provider: 'Cloudflare',
  view: 'held',
  counts: { held: 3, pending: 1, excluded: 1, removing: 2 },
  over_cap: 0,
  max_entries: 1000,
  dry_run: false,
  sync_on_change: true,
  sync_queued: false,
  sync: {
    name: 'cloudflare',
    provider: 'Cloudflare',
    synced_at: '2026-12-11T09:30:00+00:00',
    succeeded: true,
    added: 3,
    removed: 0,
    unchanged: 0,
    duplicates: 0,
    excluded: {},
    over_cap: 0,
    held: 3,
    error: null,
  },
  ...extra,
});

const held: BlocklistItem[] = [
  item('198.51.100.7/32', 'kept'),
  item('198.51.100.8/32', 'removing', { reason: 'never_block' }),
  item('203.0.113.0/24', 'removing', { address: '203.0.113.0/24', reason: 'no_ban', rule: null }),
];

const pages: Record<string, BlocklistPage> = {
  held: { data: held, meta: meta({ total: 3 }) },
  pending: { data: [item('198.51.100.9/32', 'pending')], meta: meta({ total: 1, view: 'pending' }) },
  excluded: { data: [], meta: meta({ view: 'excluded' }) },
};

function api(handlers: Parameters<typeof fakeFetch>[0] = {}) {
  return fakeFetch({
    'GET /shieldon/api/edge/blocklist/cloudflare': (call: Call) => ({ body: pages[call.url.searchParams.get('view') as string] }),
    ...handlers,
  });
}

async function table() {
  return screen.findByRole('table', { name: 'Addresses Cloudflare blocks' });
}

describe('EdgeBlocklistPage', () => {
  it('lists what the provider held after its last sync, with the ban behind each entry and a link to it', async () => {
    const { fetcher, calls } = api();
    await renderPanel('/edge/blocklist/cloudflare', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'Cloudflare: blocked addresses' })).toBeInTheDocument();
    const rows = within(await table()).getAllByRole('row').slice(1);

    expect(rows.map((row) => within(row).getByRole('rowheader').textContent)).toEqual(['198.51.100.7/32', '198.51.100.8/32', '203.0.113.0/24']);
    expect(rows[0]).toHaveTextContent('Held');
    expect(rows[0]).toHaveTextContent('Banned by an administrator');
    expect(within(rows[0] as HTMLElement).getByRole('link', { name: 'View on the Rules page' })).toHaveAttribute('href', '/shieldon/rules?ip=198.51.100.7');
    expect(rows[1]).toHaveTextContent('Removed at next sync');
    expect(rows[1]).toHaveTextContent('in never_block');
    expect(within(rows[1] as HTMLElement).queryByRole('checkbox')).not.toBeInTheDocument();
    expect(rows[2]).toHaveTextContent('no permanent ban any more');
    expect(rows[2]).toHaveTextContent('None');
    expect(screen.getByText('This list reflects the sync of', { exact: false })).toBeInTheDocument();
    expect(screen.getByText('3 changes wait for the next sync')).toBeInTheDocument();
    expect(screen.getByText('2 held entries no longer match a permanent ban the next sync pushes: it removes them.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: '← Edge firewalls' })).toHaveAttribute('href', '/shieldon/edge');
    expect(calls[1]?.url.search).toBe('?view=held&page=1&per_page=25');
  });

  it('switches between held, waiting and kept off, and searches on the server', async () => {
    const user = userEvent.setup();
    const { fetcher, calls } = api();
    await renderPanel('/edge/blocklist/cloudflare', fetcher);
    await table();

    await user.click(screen.getByRole('button', { name: 'Waiting 1' }));
    expect(await screen.findByRole('rowheader', { name: '198.51.100.9/32' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Waiting 1' })).toHaveAttribute('aria-pressed', 'true');

    await user.click(screen.getByRole('button', { name: 'Kept off 1' }));
    expect(await screen.findByText('No ban is kept off this provider.')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Held 3' }));
    await user.type(screen.getByLabelText('Address or part of one'), ' 198.51 ');
    await user.click(screen.getByRole('button', { name: 'Find' }));
    await waitFor(() => {
      expect(calls.at(-1)?.url.searchParams.get('search')).toBe('198.51');
    });

    // An empty search lists everything again.
    await user.clear(screen.getByLabelText('Address or part of one'));
    await user.click(screen.getByRole('button', { name: 'Find' }));
    expect(await screen.findByRole('rowheader', { name: '203.0.113.0/24' })).toBeInTheDocument();
  });

  it('shows a provider never synced, a dry run, a queued sync and bans past the cap', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/edge/blocklist/cloudflare': {
        body: { data: [], meta: meta({ sync: null, dry_run: true, sync_queued: true, over_cap: 4, counts: { held: 0, pending: 0, excluded: 0, removing: 0 } }) },
      },
    });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);

    expect(await screen.findByText('Not synced yet: the provider holds nothing Shieldon pushed.')).toBeInTheDocument();
    expect(screen.getByText('Dry run: nothing is changed at the edge')).toBeInTheDocument();
    expect(screen.getByText('A sync is queued')).toBeInTheDocument();
    expect(screen.getByText('4 over the cap')).toBeInTheDocument();
    expect(screen.queryByText('changes wait for the next sync', { exact: false })).not.toBeInTheDocument();
    expect(screen.getByText('Nothing matches among what this provider held after its last sync.')).toBeInTheDocument();
  });

  it('marks a sync that failed', async () => {
    const failed = meta();
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/edge/blocklist/cloudflare': { body: { data: [], meta: { ...failed, sync: { ...failed.sync, succeeded: false } } } },
    });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);

    expect(await screen.findByText('Failed')).toBeInTheDocument();
  });

  it('pages through the entries', async () => {
    const user = userEvent.setup();
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/edge/blocklist/cloudflare': { body: { data: held, meta: meta({ total: 60, last_page: 3 }) } },
    });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);
    await table();

    await user.click(screen.getByRole('checkbox', { name: 'Select 198.51.100.7' }));
    await user.click(screen.getByRole('button', { name: 'Next' }));

    await waitFor(() => {
      expect(calls.at(-1)?.url.searchParams.get('page')).toBe('2');
    });
    expect(screen.queryByText('1 selected')).not.toBeInTheDocument();
  });

  it('bans an address, which the next sync pushes', async () => {
    const user = userEvent.setup();
    const { fetcher, calls } = api({
      'POST /shieldon/api/edge/blocklist': { status: 201, body: { data: rule('192.0.2.44'), sync_on_change: true } },
    });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);
    await table();

    await user.type(screen.getByLabelText('IP address'), ' 192.0.2.44 ');
    await user.click(screen.getByRole('button', { name: 'Ban and push' }));

    expect(await screen.findByRole('status')).toHaveTextContent('192.0.2.44 is banned for good. A sync is queued; until it runs, the list shows the change as waiting.');
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ ip: '192.0.2.44' });
    expect(screen.getByLabelText('IP address')).toHaveValue('');
  });

  it('says when a ban waits for the scheduled sync', async () => {
    const user = userEvent.setup();
    const { fetcher } = api({
      'POST /shieldon/api/edge/blocklist': { status: 201, body: { data: rule('192.0.2.44'), sync_on_change: false } },
    });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);
    await table();

    await user.type(screen.getByLabelText('IP address'), '192.0.2.44');
    await user.click(screen.getByRole('button', { name: 'Ban and push' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Automatic syncs are off');
  });

  it('shows why an address was refused', async () => {
    const user = userEvent.setup();
    const answers = [
      { status: 422, body: { message: 'Invalid.', errors: { ip: ['"1.1.1.0/24" is a range.'] } } },
      { status: 422, body: { message: 'The ip field is required.', errors: {} } },
      { status: 409, body: { message: '1.1.1.9 already has a rule; change it on the Rules page.' } },
      { status: 500, body: { message: 'Server Error' } },
    ];
    const { fetcher } = api({ 'POST /shieldon/api/edge/blocklist': () => answers.shift() });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);
    await table();
    const field = screen.getByLabelText('IP address');

    await user.type(field, '1.1.1.0/24');
    await user.click(screen.getByRole('button', { name: 'Ban and push' }));
    expect(await screen.findByText('"1.1.1.0/24" is a range.')).toBeInTheDocument();
    expect(field).toHaveAttribute('aria-invalid', 'true');

    await user.click(screen.getByRole('button', { name: 'Ban and push' }));
    expect(await screen.findByText('The ip field is required.')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Ban and push' }));
    expect(await screen.findByText('1.1.1.9 already has a rule; change it on the Rules page.')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Ban and push' }));
    expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();
  });

  it('lifts the bans of the addresses selected, after asking', async () => {
    const user = userEvent.setup();
    const { fetcher, calls } = api({
      'GET /shieldon/api/edge/blocklist/cloudflare': (call: Call) => ({
        body:
          call.url.searchParams.get('view') === 'pending'
            ? pages.pending
            : { data: [item('198.51.100.7/32', 'kept'), item('198.51.100.6/32', 'kept')], meta: meta({ total: 2 }) },
      }),
      'POST /shieldon/api/edge/blocklist/remove': { body: { lifted: ['198.51.100.7'], missing: ['198.51.100.6'], sync_on_change: true } },
    });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);
    await table();

    await user.click(screen.getByRole('checkbox', { name: 'Select all on this page' }));
    expect(screen.getByText('2 selected')).toBeInTheDocument();
    await user.click(screen.getByRole('checkbox', { name: 'Select all on this page' }));
    expect(screen.queryByText('2 selected')).not.toBeInTheDocument();

    await user.click(screen.getByRole('checkbox', { name: 'Select 198.51.100.7' }));
    await user.click(screen.getByRole('checkbox', { name: 'Select 198.51.100.6' }));
    await user.click(screen.getByRole('checkbox', { name: 'Select 198.51.100.6' }));
    await user.click(screen.getByRole('checkbox', { name: 'Select 198.51.100.6' }));
    await user.click(screen.getByRole('button', { name: 'Clear selection' }));
    expect(screen.queryByText('selected', { exact: false })).not.toBeInTheDocument();

    await user.click(screen.getByRole('checkbox', { name: 'Select all on this page' }));
    await user.click(screen.getByRole('button', { name: 'Remove…' }));
    const ask = screen.getByRole('group', { name: 'Remove' });
    expect(ask).toHaveTextContent('Take 2 addresses off the edge firewalls (198.51.100.7, 198.51.100.6)?');
    expect(within(ask).getByRole('radio', { name: /Lift the ban/ })).toBeChecked();
    await user.click(within(ask).getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByRole('status')).toHaveTextContent('1 bans lifted. 1 had no ban any more. A sync is queued');
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ addresses: ['198.51.100.7', '198.51.100.6'], keep_ban: false });
    expect(screen.queryByRole('group', { name: 'Remove' })).not.toBeInTheDocument();
  });

  it('keeps a ban but takes the address off the edge, or changes its mind', async () => {
    const user = userEvent.setup();
    const { fetcher, calls } = api({
      'POST /shieldon/api/edge/blocklist/remove': { body: { kept_off: ['198.51.100.7'], never_block: ['198.51.100.7'], sync_on_change: false } },
    });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);
    await table();

    await user.click(screen.getByRole('button', { name: 'Remove 198.51.100.7' }));
    await user.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(screen.queryByRole('group', { name: 'Remove' })).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Remove 198.51.100.7' }));
    await user.click(screen.getByRole('radio', { name: /Keep the ban/ }));
    expect(screen.getByText(/applies only after “Use config value” on the Edge firewalls page/)).toBeInTheDocument();
    await user.click(screen.getByRole('radio', { name: /Lift the ban/ }));
    await user.click(screen.getByRole('radio', { name: /Keep the ban/ }));
    await user.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByRole('status')).toHaveTextContent('1 addresses added to never_block; their bans stay. Automatic syncs are off');
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ addresses: ['198.51.100.7'], keep_ban: true });
  });

  it('says why a removal was refused or failed', async () => {
    const user = userEvent.setup();
    const answers = [
      { status: 422, body: { message: 'Invalid.', errors: { 'edge.never_block': ['edge.never_block must be a list of strings.'] } } },
      { status: 500, body: { message: 'Server Error' } },
      { body: { lifted: ['198.51.100.7'], missing: [], sync_on_change: true } },
    ];
    const { fetcher } = api({ 'POST /shieldon/api/edge/blocklist/remove': () => answers.shift() });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);
    await table();

    await user.click(screen.getByRole('button', { name: 'Remove 198.51.100.7' }));
    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('edge.never_block must be a list of strings.');

    await user.click(screen.getByRole('button', { name: 'Remove 198.51.100.7' }));
    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Remove 198.51.100.7' }));
    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByRole('status')).toHaveTextContent(/^1 bans lifted\. A sync is queued/);
  });

  it('shows a search the server refused, and an error it can retry', async () => {
    const user = userEvent.setup();
    const answers = [
      { status: 422, body: { message: 'Invalid.', errors: { search: ['Search by an address or a part of one.'] } } },
      { status: 500, body: { message: 'Server Error' } },
      { status: 500, body: { message: 'Server Error' } },
      { body: pages.held },
    ];
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/edge/blocklist/cloudflare': () => answers.shift() });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);

    expect(await screen.findByText('Search by an address or a part of one.')).toBeInTheDocument();
    // The heading names the provider by its title, known in the panel, until its list comes.
    expect(screen.getByRole('heading', { level: 1, name: 'Cloudflare: blocked addresses' })).toBeInTheDocument();

    await user.type(screen.getByLabelText('Address or part of one'), '198');
    await user.click(screen.getByRole('button', { name: 'Find' }));
    await user.click(await screen.findByRole('button', { name: 'Try again' }, { timeout: 3000 }));
    expect(await table()).toBeInTheDocument();
  });

  it('cannot select anything on a page with no ban to remove', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/edge/blocklist/cloudflare': { body: { data: [held[2]], meta: meta({ total: 1 }) } },
    });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);

    expect(await screen.findByRole('checkbox', { name: 'Select all on this page' })).toBeDisabled();
  });

  it('shows a Viewer the list without a way to ban or remove', async () => {
    const { fetcher } = api({ 'GET /shieldon/api/auth/session': { body: viewer() } });
    await renderPanel('/edge/blocklist/cloudflare', fetcher);

    expect(await table()).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Add an address' })).toBeNull();
    expect(screen.queryByRole('button', { name: /^Remove/ })).toBeNull();
    expect(screen.queryByRole('checkbox', { name: /^Select [0-9]/ })).toBeNull();
    expect(screen.getByRole('checkbox', { name: 'Select all on this page' })).toBeDisabled();
  });
});
