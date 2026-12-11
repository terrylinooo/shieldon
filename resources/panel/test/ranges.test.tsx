import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { EdgeRangesSummary } from '../src/api/types';
import { fakeFetch, renderPanel, type Call, viewer } from './helpers';

const summary = (extra: Partial<EdgeRangesSummary> = {}): EdgeRangesSummary => ({
  edge: 'cloudflare',
  label: 'Cloudflare',
  active: true,
  refreshed: false,
  edited: null,
  updated: '2026-12-11',
  source: 'https://api.cloudflare.com/client/v4/ips',
  problem: null,
  ipv4: 15,
  ipv6: 7,
  refreshable: true,
  published: 'https://api.cloudflare.com/client/v4/ips',
  ...extra,
});

const list = (data: string[], edge = summary(), meta = {}) => ({
  body: { data, meta: { total: data.length, page: 1, per_page: 50, last_page: 1, edge, ...meta } },
});

const RANGES = ['103.21.244.0/22', '104.16.0.0/13'];

async function rangeTable() {
  return screen.findByRole('table', { name: 'Ranges' });
}

describe('the edge network ranges on the Edge firewalls page', () => {
  it('lists each edge, where its ranges come from and how many there are', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/settings': { body: { settings: [] } },
      'GET /shieldon/api/edge': { body: { drivers: [], dry_run: false, max_entries: 1000, problems: {}, syncs: [] } },
      'GET /shieldon/api/edge/ranges': {
        body: {
          preset: 'cloudflare',
          edges: [
            summary(),
            summary({ edge: 'aws', label: 'Amazon CloudFront', active: false, refreshed: true, updated: '2026-12-01', problem: 'The stored copy could not be used.' }),
            summary({ edge: 'google', label: 'Google Cloud Load Balancing', active: false, edited: '2026-12-10', ipv4: 1200 }),
          ],
        },
      },
    });
    await renderPanel('/edge', fetcher);

    const table = await screen.findByRole('table', { name: 'Edge network ranges' });
    const rows = within(table).getAllByRole('row').slice(1);

    expect(rows[0]).toHaveTextContent('CloudflarePreset in use');
    expect(rows[0]).toHaveTextContent('Shipped with Shieldon (2026-12-11)');
    expect(rows[1]).toHaveTextContent('Refreshed from the provider on 2026-12-01');
    expect(rows[1]).toHaveTextContent('The stored copy could not be used.');
    expect(rows[2]).toHaveTextContent('Edited by an administrator on 2026-12-10');
    expect(rows[2]).toHaveTextContent('1,200');
    expect(within(rows[1] as HTMLElement).getByRole('link', { name: 'View and edit the Amazon CloudFront ranges' })).toHaveAttribute(
      'href',
      '/shieldon/edge/ranges/aws',
    );
  });

  it('says when the ranges cannot be loaded', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/settings': { body: { settings: [] } },
      'GET /shieldon/api/edge': { body: { drivers: [], dry_run: false, max_entries: 1000, problems: {}, syncs: [] } },
      'GET /shieldon/api/edge/ranges': { status: 403, body: { message: 'Forbidden' } },
    });
    await renderPanel('/edge', fetcher);

    expect(await screen.findByText('The edge ranges could not be loaded: You do not have permission to do this.')).toBeInTheDocument();
  });
});

describe('EdgeRangesPage', () => {
  it('shows where the ranges come from and lists them, searched and paged on the server', async () => {
    const user = userEvent.setup();
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/edge/ranges/cloudflare': (call: Call) =>
        call.url.searchParams.get('search') === null ? list(RANGES, summary(), { total: 60, last_page: 2 }) : list([]),
    });
    await renderPanel('/edge/ranges/cloudflare', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'Cloudflare ranges' })).toBeInTheDocument();
    expect(await rangeTable()).toBeInTheDocument();
    expect(screen.getByText('Preset in use')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'https://api.cloudflare.com/client/v4/ips' })).toHaveAttribute('target', '_blank');
    expect(screen.getByRole('button', { name: 'Refresh from the Cloudflare list' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Reset to the ranges Shieldon ships' })).not.toBeInTheDocument();
    expect(calls[1]?.url.search).toBe('?page=1&per_page=50');

    await user.click(screen.getByRole('checkbox', { name: 'Select 104.16.0.0/13' }));
    await user.click(screen.getByRole('button', { name: 'Next' }));
    await waitFor(() => {
      expect(calls.at(-1)?.url.searchParams.get('page')).toBe('2');
    });

    await user.type(screen.getByLabelText('Address or part of one'), ' 2400 ');
    await user.click(screen.getByRole('button', { name: 'Find' }));
    expect(await screen.findByText('No range matches.')).toBeInTheDocument();
    expect(calls.at(-1)?.url.searchParams.get('search')).toBe('2400');

    await user.clear(screen.getByLabelText('Address or part of one'));
    await user.click(screen.getByRole('button', { name: 'Find' }));
    expect(await rangeTable()).toBeInTheDocument();
  });

  it('names an edge by its preset while its ranges load, and shows an error it can retry', async () => {
    const user = userEvent.setup();
    const answers = [{ status: 500, body: { message: 'Server Error' } }, { status: 500, body: { message: 'Server Error' } }, list(RANGES)];
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/edge/ranges/aws': () => answers.shift() });
    await renderPanel('/edge/ranges/aws', fetcher);

    expect(screen.getByRole('heading', { level: 1, name: 'Amazon CloudFront ranges' })).toBeInTheDocument();
    await user.click(await screen.findByRole('button', { name: 'Try again' }, { timeout: 3000 }));
    expect(await rangeTable()).toBeInTheDocument();
  });

  it('names an edge it does not know by its address', async () => {
    const { fetcher } = fakeFetch({});
    await renderPanel('/edge/ranges/akamai', fetcher);

    expect(screen.getByRole('heading', { level: 1, name: 'akamai ranges' })).toBeInTheDocument();
    expect(await screen.findByText('Something went wrong: Not Found')).toBeInTheDocument();
  });

  it('shows a refreshed, edited or unreadable copy, and the edges that cannot be refreshed here', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/edge/ranges/azure': list(
        RANGES,
        summary({
          edge: 'azure',
          label: 'Azure Front Door',
          active: false,
          refreshed: true,
          edited: '2026-12-10',
          refreshable: false,
          published: 'https://www.microsoft.com/download/details.aspx?id=56519',
          problem: 'not JSON',
        }),
      ),
      'GET /shieldon/api/edge/ranges/google': list(RANGES, summary({ edge: 'google', label: 'Google', refreshable: false, published: null })),
    });
    await renderPanel('/edge/ranges/azure', fetcher);

    expect(await screen.findByText('Not the preset in use')).toBeInTheDocument();
    expect(screen.getByText('Edited by an administrator on 2026-12-10')).toBeInTheDocument();
    expect(screen.getByText('The stored copy cannot be used, so the shipped ranges apply: not JSON')).toBeInTheDocument();
    expect(screen.getByText(/publishes its list at a new address every week/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Reset to the ranges Shieldon ships' })).toBeInTheDocument();
  });

  it('offers a reset when the stored copy cannot be used, so the bad copy can be deleted, and not otherwise', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/edge/ranges/google': list(RANGES, summary({ edge: 'google', label: 'Google', refreshable: false, published: null, problem: 'not JSON' })),
    });
    await renderPanel('/edge/ranges/google', fetcher);

    expect(await screen.findByText('The stored copy cannot be used, so the shipped ranges apply: not JSON')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Reset to the ranges Shieldon ships' })).toBeInTheDocument();
  });

  it('offers no reset while the shipped ranges apply', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/edge/ranges/cloudflare': list(RANGES) });
    await renderPanel('/edge/ranges/cloudflare', fetcher);
    await rangeTable();

    expect(screen.queryByRole('button', { name: 'Reset to the ranges Shieldon ships' })).not.toBeInTheDocument();
  });

  it('says an edge with no published list is edited by hand', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/edge/ranges/google': list(RANGES, summary({ edge: 'google', label: 'Google', refreshable: false, published: null })),
    });
    await renderPanel('/edge/ranges/google', fetcher);

    expect(await screen.findByText(/Google publishes no list/)).toBeInTheDocument();
  });

  it('checks whether an address is inside the ranges', async () => {
    const user = userEvent.setup();
    const answers = [
      { body: { ip: '104.16.0.9', inside: true, range: '104.16.0.0/13' } },
      { body: { ip: '8.8.8.8', inside: false, range: null } },
      { status: 422, body: { message: 'Invalid.', errors: { ip: ['"nope" is not a valid IP address.'] } } },
    ];
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/edge/ranges/cloudflare': list(RANGES),
      'GET /shieldon/api/edge/ranges/cloudflare/check': () => answers.shift(),
    });
    await renderPanel('/edge/ranges/cloudflare', fetcher);
    await rangeTable();
    const field = screen.getByLabelText('IP address');

    await user.type(field, ' 104.16.0.9 ');
    await user.click(screen.getByRole('button', { name: 'Check' }));
    expect(await screen.findByText('104.16.0.9 is inside the Cloudflare range 104.16.0.0/13.')).toBeInTheDocument();
    expect(calls.at(-1)?.url.searchParams.get('ip')).toBe('104.16.0.9');

    await user.click(screen.getByRole('button', { name: 'Check' }));
    expect(await screen.findByText('8.8.8.8 is not inside the Cloudflare ranges.')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Check' }));
    expect(await screen.findByText('"nope" is not a valid IP address.')).toBeInTheDocument();
    expect(field).toHaveAttribute('aria-invalid', 'true');
  });

  it('adds ranges, one per line, and shows a range refused', async () => {
    const user = userEvent.setup();
    const answers = [
      { status: 422, body: { message: 'Invalid.', errors: { ranges: ['"10.0.0.0/8" is a private or special-purpose range.'] } } },
      { body: { added: 2, edge: summary({ refreshed: true, edited: '2026-12-12' }) } },
    ];
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/edge/ranges/cloudflare': list(RANGES),
      'POST /shieldon/api/edge/ranges/cloudflare': () => answers.shift(),
    });
    await renderPanel('/edge/ranges/cloudflare', fetcher);
    await rangeTable();
    const add = screen.getByRole('button', { name: 'Add' });

    expect(add).toBeDisabled();
    await user.type(screen.getByLabelText('Ranges'), '10.0.0.0/8');
    await user.click(add);
    expect(await screen.findByText('"10.0.0.0/8" is a private or special-purpose range.')).toBeInTheDocument();

    await user.clear(screen.getByLabelText('Ranges'));
    await user.type(screen.getByLabelText('Ranges'), '45.60.0.0/16{enter} 2a02:e980::/29 , ');
    await user.click(add);

    expect(await screen.findByRole('status')).toHaveTextContent('2 ranges added to Cloudflare.');
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ ranges: ['10.0.0.0/8'] });
    expect(calls.filter((call) => call.method === 'POST').at(-1)?.body).toEqual({ ranges: ['45.60.0.0/16', '2a02:e980::/29'] });
    expect(screen.getByLabelText('Ranges')).toHaveValue('');
  });

  it('removes ranges after asking, one or a selection', async () => {
    const user = userEvent.setup();
    const answers = [
      { body: { removed: 2, edge: summary({ refreshed: true, edited: '2026-12-12' }) } },
      { status: 422, body: { message: 'Invalid.', errors: { ranges: ['At least one Cloudflare range must stay.'] } } },
    ];
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/edge/ranges/cloudflare': list(RANGES),
      'DELETE /shieldon/api/edge/ranges/cloudflare': () => answers.shift(),
    });
    await renderPanel('/edge/ranges/cloudflare', fetcher);
    await rangeTable();

    await user.click(screen.getByRole('checkbox', { name: 'Select all on this page' }));
    expect(screen.getByText('2 selected')).toBeInTheDocument();
    await user.click(screen.getByRole('checkbox', { name: 'Select all on this page' }));
    await user.click(screen.getByRole('checkbox', { name: 'Select 103.21.244.0/22' }));
    await user.click(screen.getByRole('checkbox', { name: 'Select 103.21.244.0/22' }));
    await user.click(screen.getByRole('checkbox', { name: 'Select 104.16.0.0/13' }));
    await user.click(screen.getByRole('button', { name: 'Clear selection' }));

    await user.click(screen.getByRole('checkbox', { name: 'Select all on this page' }));
    await user.click(screen.getByRole('button', { name: 'Remove…' }));
    expect(screen.getByRole('group', { name: 'Remove ranges' })).toHaveTextContent('Remove 2 Cloudflare ranges (103.21.244.0/22, 104.16.0.0/13)?');
    await user.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(screen.getByText('2 selected')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Remove…' }));
    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByRole('status')).toHaveTextContent('2 ranges removed from Cloudflare.');
    expect(calls.find((call) => call.method === 'DELETE')?.body).toEqual({ ranges: RANGES });

    await user.click(screen.getByRole('button', { name: 'Remove 104.16.0.0/13' }));
    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('At least one Cloudflare range must stay.');
  });

  it('refreshes from the provider and resets to the shipped ranges, after asking', async () => {
    const user = userEvent.setup();
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/edge/ranges/cloudflare': list(RANGES, summary({ refreshed: true })),
      'POST /shieldon/api/edge/ranges/cloudflare/refresh': { body: { edge: summary({ refreshed: true }) } },
      'POST /shieldon/api/edge/ranges/cloudflare/reset': { status: 502, body: { message: 'The ranges could not be deleted from the files table.' } },
    });
    await renderPanel('/edge/ranges/cloudflare', fetcher);
    await rangeTable();

    await user.click(screen.getByRole('button', { name: 'Refresh from the Cloudflare list' }));
    expect(screen.getByRole('group', { name: 'Refresh from the Cloudflare list' })).toHaveTextContent('Edits made here are lost.');
    await user.click(screen.getByRole('button', { name: 'Cancel' }));
    await user.click(screen.getByRole('button', { name: 'Refresh from the Cloudflare list' }));
    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByRole('status')).toHaveTextContent('The Cloudflare ranges are refreshed from its list.');
    expect(calls.some((call) => call.method === 'POST' && call.url.pathname.endsWith('/refresh'))).toBe(true);

    await user.click(screen.getByRole('button', { name: 'Reset to the ranges Shieldon ships' }));
    expect(screen.getByRole('group', { name: 'Reset to the ranges Shieldon ships' })).toHaveTextContent('The stored copy and its edits are deleted.');
    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('The ranges could not be deleted from the files table.');
  });

  it('says when a reset succeeded, and when the server failed otherwise', async () => {
    const user = userEvent.setup();
    const answers = [{ body: { edge: summary() } }, { status: 500, body: { message: 'Server Error' } }];
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/edge/ranges/cloudflare': list(RANGES, summary({ refreshed: true })),
      'POST /shieldon/api/edge/ranges/cloudflare/reset': () => answers.shift(),
    });
    await renderPanel('/edge/ranges/cloudflare', fetcher);
    await rangeTable();

    await user.click(screen.getByRole('button', { name: 'Reset to the ranges Shieldon ships' }));
    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByRole('status')).toHaveTextContent('The Cloudflare ranges Shieldon ships apply again.');

    await user.click(screen.getByRole('button', { name: 'Reset to the ranges Shieldon ships' }));
    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Something went wrong: Server Error');
  });

  it('shows a Viewer the ranges without a way to change them', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: viewer() },
      'GET /shieldon/api/edge/ranges/cloudflare': list(RANGES, summary({ refreshed: true })),
    });
    await renderPanel('/edge/ranges/cloudflare', fetcher);

    expect(await rangeTable()).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Refresh from the Cloudflare list' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Reset to the ranges Shieldon ships' })).toBeNull();
    expect(screen.queryByRole('heading', { name: 'Add ranges' })).toBeNull();
    expect(screen.queryByRole('checkbox')).toBeNull();
    expect(screen.queryByRole('button', { name: /^Remove/ })).toBeNull();
    // Checking an address changes nothing, so a Viewer may.
    expect(screen.getByRole('heading', { name: 'Check an address' })).toBeInTheDocument();
  });
});
