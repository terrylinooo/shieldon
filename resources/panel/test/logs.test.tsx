import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { LogEntry } from '../src/api/types';
import { fakeFetch, renderPanel } from './helpers';

const entry: LogEntry = {
  id: 7,
  ip: '192.0.2.1',
  action: 'challenge',
  reason: 'minutely_limit',
  detail: '61 requests in 60 seconds',
  method: 'POST',
  path: '/login',
  user_agent: 'curl/8',
  occurred_at: '2026-12-11T10:00:00+00:00',
};

describe('LogsPage', () => {
  it('lists what the firewall stopped', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/logs': { body: { data: [entry], meta: { total: 1, page: 1, per_page: 25, last_page: 1 } } },
    });
    await renderPanel('/logs', fetcher);

    const row = within(await screen.findByRole('table', { name: 'Log entries' })).getAllByRole('row')[1] as HTMLElement;

    expect(row).toHaveTextContent('192.0.2.1');
    expect(row).toHaveTextContent('Challenged');
    expect(row).toHaveTextContent('Too many requests per minute');
    expect(row).toHaveTextContent('61 requests in 60 seconds');
    expect(row).toHaveTextContent('POST /login');
    expect(row).toHaveTextContent('curl/8');
  });

  it('wraps a long path only after its slashes and keeps the whole user agent in a tooltip', async () => {
    const userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/logs': {
        body: { data: [{ ...entry, path: '/checkout/746133c37/complete', user_agent: userAgent }], meta: { total: 1, page: 1, per_page: 25, last_page: 1 } },
      },
    });
    await renderPanel('/logs', fetcher);

    const row = within(await screen.findByRole('table', { name: 'Log entries' })).getAllByRole('row')[1] as HTMLElement;
    expect(row).toHaveTextContent('POST /checkout/746133c37/complete');
    // A break may come after each inner slash, never after the leading one.
    const cell = within(row).getByText('POST').parentElement as HTMLElement;
    expect(cell.querySelectorAll('wbr')).toHaveLength(2);
    expect(cell.innerHTML).toContain('/checkout/<wbr>746133c37/<wbr>complete');
    expect(within(row).getByTitle(userAgent)).toHaveTextContent(userAgent);
  });

  it('sends the filters, with times in ISO 8601, and clears them', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/logs': ({ url }) => {
        const data = url.searchParams.has('ip') ? [] : [entry];
        return { body: { data, meta: { total: data.length, page: 1, per_page: 25, last_page: 1 } } };
      },
    });
    await renderPanel('/logs', fetcher);

    await screen.findByRole('cell', { name: 'curl/8' });
    await userEvent.type(screen.getByRole('textbox', { name: 'IP address' }), '2001:db8::1');
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Action' }), 'deny');
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Reason' }), 'fake_trusted_bot');
    await userEvent.type(screen.getByLabelText('From'), '2026-12-01T08:30');
    await userEvent.click(screen.getByRole('button', { name: 'Apply' }));

    await waitFor(() => {
      const params = calls.at(-1)?.url.searchParams;
      expect(params?.get('ip')).toBe('2001:db8::1');
      expect(params?.get('action')).toBe('deny');
      expect(params?.get('reason')).toBe('fake_trusted_bot');
      expect(params?.get('since')).toBe(new Date('2026-12-01T08:30').toISOString());
      expect(params?.has('until')).toBe(false);
    });

    expect(await screen.findByText('Nothing logged.')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Clear' }));

    expect(await screen.findByRole('cell', { name: 'curl/8' })).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'IP address' })).toHaveValue('');
  });

  it('shows the filters the server refused', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/logs': ({ url }) =>
        url.searchParams.has('ip')
          ? { status: 422, body: { message: 'Invalid.', errors: { ip: ['The ip field must be a valid IP address.'] } } }
          : { body: { data: [], meta: { total: 0, page: 1, per_page: 25, last_page: 1 } } },
    });
    await renderPanel('/logs', fetcher);

    await screen.findByText('Nothing logged.');
    await userEvent.type(screen.getByRole('textbox', { name: 'IP address' }), 'nope');
    await userEvent.click(screen.getByRole('button', { name: 'Apply' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('The ip field must be a valid IP address.');
  });

  it('lists an entry with no id, reason or detail', async () => {
    const bare: LogEntry = { ...entry, id: null, action: 'deny', reason: null, detail: null };
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/logs': { body: { data: [bare, { ...bare, ip: '192.0.2.2' }], meta: { total: 2, page: 1, per_page: 25, last_page: 1 } } },
    });
    await renderPanel('/logs', fetcher);

    const rows = within(await screen.findByRole('table', { name: 'Log entries' })).getAllByRole('row');

    expect(rows).toHaveLength(3);
    expect(rows[1]).toHaveTextContent('Denied');
    expect(rows[1]?.children[3]).toHaveTextContent(/^—$/);
  });

  it('sends a time range without an address', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/logs': { body: { data: [], meta: { total: 0, page: 1, per_page: 25, last_page: 1 } } },
    });
    await renderPanel('/logs', fetcher);

    await screen.findByText('Nothing logged.');
    await userEvent.type(screen.getByRole('textbox', { name: 'IP address' }), '   ');
    await userEvent.type(screen.getByLabelText('Until'), '2026-12-02T18:00');
    await userEvent.click(screen.getByRole('button', { name: 'Apply' }));

    await waitFor(() => {
      expect(calls.at(-1)?.url.search).toBe(`?until=${encodeURIComponent(new Date('2026-12-02T18:00').toISOString())}&page=1&per_page=25`);
    });
  });

  it('says what went wrong and loads again when asked', async () => {
    let answer: { status: number; body: unknown } = { status: 403, body: { message: 'Forbidden' } };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/logs': () => answer });
    await renderPanel('/logs', fetcher);

    expect(await screen.findByRole('alert')).toHaveTextContent('You do not have permission to do this.');

    answer = { status: 200, body: { data: [entry], meta: { total: 1, page: 1, per_page: 25, last_page: 1 } } };
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));

    expect(await screen.findByRole('cell', { name: 'curl/8' })).toBeInTheDocument();
  });
});
