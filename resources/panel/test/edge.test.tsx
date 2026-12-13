import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { EdgeOverview, EdgeSync, Rule, RuleEdge } from '../src/api/types';
import { dashboard, fakeFetch, renderPanel } from './helpers';

const sync = (name: string, provider: string, extra: Partial<EdgeSync> = {}): EdgeSync => ({
  name,
  provider,
  synced_at: '2026-12-11T09:30:00+00:00',
  succeeded: true,
  added: 0,
  removed: 0,
  unchanged: 0,
  duplicates: 0,
  excluded: {},
  over_cap: 0,
  held: 0,
  error: null,
  ...extra,
});

const overview = (extra: Partial<EdgeOverview> = {}): EdgeOverview => ({
  drivers: [],
  dry_run: false,
  max_entries: 1000,
  problems: {},
  syncs: [],
  ...extra,
});

async function edgeCard(edge: { status?: number; body?: unknown }, locale = 'en') {
  const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard }, 'GET /shieldon/api/edge': edge });
  await renderPanel('/', fetcher, locale);

  return (await screen.findByRole('heading', { name: locale === 'en' ? 'Edge firewalls' : '邊緣防火牆' })).closest('section') as HTMLElement;
}

describe('the edge firewalls on the dashboard', () => {
  it('shows the last sync of each configured provider', async () => {
    const card = await edgeCard({
      body: overview({
        drivers: ['cloudflare', 'aws', 'azure'],
        dry_run: true,
        max_entries: 2500,
        problems: { azure: 'shieldon.edge.providers.azure is empty.' },
        syncs: [
          sync('aws', 'AWS WAF', { succeeded: false, error: 'AWS WAF answered with HTTP 403.', held: null }),
          sync('cloudflare', 'Cloudflare', { added: 3, removed: 1, held: 12, excluded: { reserved: 2, never_block: 1 }, over_cap: 4 }),
          sync('google', 'Google Cloud Armor', { held: 5 }),
        ],
      }),
    });

    expect(await within(card).findByText('Dry run: nothing is changed at the edge')).toBeInTheDocument();
    expect(within(card).getByText('At most 2,500 bans per provider')).toBeInTheDocument();

    const rows = within(card).getAllByRole('row').slice(1);
    expect(rows.map((row) => within(row).getByRole('rowheader').textContent)).toEqual([
      'Cloudflarecloudflare',
      'AWS WAFaws',
      'Azure WAFazure',
      'Google Cloud Armorgoogle',
    ]);

    const [cloudflare, aws, azure, google] = rows as [HTMLElement, HTMLElement, HTMLElement, HTMLElement];
    expect(cloudflare).toHaveTextContent('Synced');
    expect(cloudflare).toHaveTextContent('12');
    expect(cloudflare).toHaveTextContent('+3 / −1');
    expect(cloudflare).toHaveTextContent('3 left out');
    expect(cloudflare).toHaveTextContent('4 over the cap');
    expect(aws).toHaveTextContent('Failed');
    expect(aws).toHaveTextContent('AWS WAF answered with HTTP 403.');
    expect(aws).toHaveTextContent('Unknown');
    expect(azure).toHaveTextContent('Not synced yet');
    expect(azure).toHaveTextContent('Failed');
    expect(azure).toHaveTextContent('shieldon.edge.providers.azure is empty.');
    expect(google).toHaveTextContent('Synced');
    expect(google).not.toHaveTextContent('left out');
    // The addresses of each provider switched on that could be built.
    expect(within(cloudflare).getByRole('link', { name: 'View the addresses Cloudflare blocks' })).toHaveAttribute('href', '/shieldon/edge/blocklist/cloudflare');
    expect(within(aws).getByRole('link', { name: 'View the addresses AWS WAF blocks' })).toHaveAttribute('href', '/shieldon/edge/blocklist/aws');
    expect(within(azure).queryByRole('link')).not.toBeInTheDocument();
    expect(within(google).queryByRole('link')).not.toBeInTheDocument();
  });

  it('opens the addresses of a provider not synced yet', async () => {
    const card = await edgeCard({ body: overview({ drivers: ['cloudflare'] }) });

    expect(await within(card).findByRole('link', { name: 'View the addresses Cloudflare blocks' })).toBeInTheDocument();
  });

  it('names each provider by its title before any sync, not by its key twice', async () => {
    const card = await edgeCard({ body: overview({ drivers: ['cloudflare', 'aws', 'google', 'azure', 'fastly'] }) });

    await within(card).findAllByText('Not synced yet');
    const headers = within(card).getAllByRole('rowheader');
    expect(headers.map((header) => header.textContent)).toEqual([
      'Cloudflarecloudflare',
      'AWS WAFaws',
      'Google Cloud Armorgoogle',
      'Azure WAFazure',
      // One the panel does not know is named once, by its key.
      'fastly',
    ]);
    expect(within(headers[0] as HTMLElement).getByText('cloudflare').tagName).toBe('CODE');
    expect(within(headers[4] as HTMLElement).queryByText('fastly', { selector: 'code' })).not.toBeInTheDocument();
  });

  it('says how to configure one when none is', async () => {
    const card = await edgeCard({ body: overview({ syncs: null }) });

    expect(await within(card).findByText(/No edge firewall is switched on/)).toBeInTheDocument();
    expect(within(card).queryByRole('table')).not.toBeInTheDocument();
  });

  it('still shows the last syncs once the drivers are taken out', async () => {
    const card = await edgeCard({ body: overview({ syncs: [sync('google', 'Google Cloud Armor', { held: 5 })] }) });

    expect(await within(card).findByRole('rowheader', { name: 'Google Cloud Armorgoogle' })).toBeInTheDocument();
    expect(within(card).queryByText(/No edge firewall is switched on/)).not.toBeInTheDocument();
  });

  it('says when the sync state or the section cannot be read', async () => {
    const card = await edgeCard({
      body: overview({ drivers: ['cloudflare'], syncs: null, problems: { edge: 'InvalidArgumentException' } }),
    });

    expect(await within(card).findByText('The sync state cannot be read. Run "php artisan migrate".')).toBeInTheDocument();
    expect(within(card).getByText('InvalidArgumentException')).toBeInTheDocument();
    expect(within(card).getAllByRole('row')[1]).toHaveTextContent('Not synced yet');
  });

  it('says when it could not be loaded, without hiding the rest of the dashboard', async () => {
    const card = await edgeCard({ status: 500, body: { message: 'Server Error' } });

    expect(await within(card).findByText(/The edge firewall state could not be loaded/, {}, { timeout: 3000 })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Active rules' })).toBeInTheDocument();
  });

  it('speaks the panel language', async () => {
    const card = await edgeCard({ body: overview({ drivers: ['cloudflare'], syncs: [sync('cloudflare', 'Cloudflare')] }) }, 'zh_TW');

    expect(await within(card).findByText('已同步')).toBeInTheDocument();
    expect(within(card).getByText('每個供應商最多 1,000 筆封鎖')).toBeInTheDocument();
  });
});

const rule = (ip: string, type: Rule['type'], edge: RuleEdge | null): Rule => ({
  ip,
  type,
  reason: 'manual_ban',
  created_at: '2026-12-11T10:00:00+00:00',
  expires_at: null,
  seconds_left: null,
  attempts: 0,
  last_attempt_at: null,
  edge,
});

describe('the edge state of each rule', () => {
  it('shows where each permanent ban stands at the edge', async () => {
    const rules = [
      rule('1.1.1.7', 'deny', { state: 'synced', reason: null, providers: { cloudflare: 'synced', aws: 'synced' } }),
      rule('1.1.1.8', 'deny', { state: 'partial', reason: null, providers: { cloudflare: 'synced', aws: 'pending' } }),
      rule('1.1.1.9', 'deny', { state: 'pending', reason: null, providers: {} }),
      rule('2.2.2.2', 'deny', { state: 'excluded', reason: 'never_block', providers: { cloudflare: 'excluded' } }),
      rule('3.3.3.3', 'allow', null),
    ];
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/rules': { body: { data: rules, meta: { total: 5, page: 1, per_page: 25, last_page: 1 } } },
    });
    await renderPanel('/rules', fetcher);

    const row = async (ip: string) => (await screen.findByRole('rowheader', { name: ip })).closest('tr') as HTMLElement;

    expect(within(await row('1.1.1.7')).getByTitle('Cloudflare: synced, AWS WAF: synced')).toHaveTextContent('At the edge');
    expect(within(await row('1.1.1.8')).getByTitle('Cloudflare: synced, AWS WAF: waiting')).toHaveTextContent('Partly at the edge');
    expect(await row('1.1.1.9')).toHaveTextContent('Waiting for the edge');
    expect(within(await row('2.2.2.2')).getByTitle('in never_block · Cloudflare: left out')).toHaveTextContent('Kept off the edge');
    expect(await row('3.3.3.3')).not.toHaveTextContent('edge');
  });
});
