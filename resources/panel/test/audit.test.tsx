import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { AuditEntry } from '../src/api/types';
import { fakeFetch, fill, renderPanel, viewer } from './helpers';

const entry: AuditEntry = {
  id: 9,
  actor: { type: 'account', id: '1', name: 'admin' },
  event: 'users.update',
  resource: 'users',
  target: 'viewer',
  before: { name: 'Vic', role: 'viewer', two_factor: true, permissions: ['rules:view', 'logs:view'], kept: 'same' },
  after: { name: 'Victor', role: 'admin', two_factor: false, permissions: [], kept: 'same' },
  ip: '203.0.113.9',
  user_agent: 'Firefox/140',
  created_at: '2026-12-11T10:00:00+00:00',
};

const page = (data: AuditEntry[]) => ({ body: { data, meta: { total: data.length, page: 1, per_page: 25, last_page: 1 } } });

describe('AuditPage', () => {
  it('lists who changed what, with the values before and after', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/audit': page([entry]) });
    await renderPanel('/audit', fetcher);

    const row = within(await screen.findByRole('table', { name: 'Audit log entries' })).getAllByRole('row')[1] as HTMLElement;

    expect(row).toHaveTextContent('admin');
    expect(row).not.toHaveTextContent('Panel account');
    expect(row).toHaveTextContent('Account changed');
    expect(row).toHaveTextContent('Users');
    expect(row).toHaveTextContent('viewer');
    expect(row).toHaveTextContent('203.0.113.9');
    expect(row).toHaveTextContent('Firefox/140');
    // Cut to one line; the whole of it is in the tooltip.
    expect(within(row).getByTitle('Firefox/140')).toHaveClass('truncate');

    await userEvent.click(within(row).getByText('Show the changes'));

    const changes = row.querySelector('dl') as HTMLElement;
    expect(changes).toHaveTextContent(/name\s*Vic\s*→\s*becomes\s*Victor/);
    expect(changes).toHaveTextContent(/two_factor\s*yes\s*→\s*becomes\s*no/);
    expect(changes).toHaveTextContent(/permissions\s*rules:view, logs:view\s*→\s*becomes\s*—/);
    // A value kept shows once.
    expect(changes).toHaveTextContent(/kept\s*same$/);
  });

  it('shows what was added or removed alone, and entries with nothing to show', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/audit': page([
        {
          ...entry,
          id: 1,
          actor: { type: 'app_user', id: '7', name: 'ops@example.com' },
          event: 'settings.update',
          resource: 'settings',
          target: 'edge.max_entries',
          before: null,
          after: { 'edge.max_entries': 50, 'edge.never_block': { a: 1 }, 'pages.contact_url': '' },
        },
        {
          ...entry,
          id: 2,
          actor: { type: 'console', id: null, name: 'artisan shieldon:ban' },
          event: 'rules.delete',
          resource: 'rules',
          before: { type: 'deny', expires_at: '2026-12-11T19:10:02+00:00' },
          after: null,
          ip: null,
          user_agent: null,
        },
        { ...entry, id: 3, actor: { type: 'guest', id: null, name: 'guest' }, event: 'session.login_failed', resource: 'session', target: null, before: null, after: null },
        { ...entry, id: 4, event: 'robots.dance', resource: 'robots', before: null, after: null },
      ]),
    });
    await renderPanel('/audit', fetcher);

    const rows = within(await screen.findByRole('table', { name: 'Audit log entries' })).getAllByRole('row');

    expect(rows[1]).toHaveTextContent('App user');
    expect(rows[1]).toHaveTextContent('Settings changed');
    await userEvent.click(within(rows[1] as HTMLElement).getByText('Show the changes'));
    expect(rows[1]).toHaveTextContent('Most bans per provider50');
    expect(rows[1]).toHaveTextContent('{"a":1}');
    expect(rows[1]).not.toHaveTextContent('becomes');

    expect(rows[2]).toHaveTextContent('Command line');
    expect(rows[2]).toHaveTextContent('On the server');
    await userEvent.click(within(rows[2] as HTMLElement).getByText('Show the changes'));
    expect(rows[2]).toHaveTextContent('typedeny');
    expect(rows[2]).toHaveTextContent(`expires_at${new Intl.DateTimeFormat('en', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date('2026-12-11T19:10:02Z'))}`);

    expect(rows[3]).toHaveTextContent('Not signed in');
    expect(rows[3]).toHaveTextContent('Sign-in failed');
    expect(rows[3]).toHaveTextContent('Signing in');
    expect(within(rows[3] as HTMLElement).queryByText('Show the changes')).toBeNull();

    // An event or an area a newer server records shows as it is.
    expect(rows[4]).toHaveTextContent('robots.dance');
    expect(rows[4]).toHaveTextContent('robots');
  });

  it('sends the filters, keeps the events to the area picked, and clears them', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/audit': ({ url }) => (url.searchParams.has('actor') ? page([]) : page([entry])),
    });
    await renderPanel('/audit', fetcher);

    await screen.findByText('Firefox/140');
    const area = screen.getByRole('combobox', { name: 'Area' });
    const event = screen.getByRole('combobox', { name: 'Event' });

    await userEvent.selectOptions(event, 'users.delete');
    // The area of the event picked keeps it; another lets it go.
    await userEvent.selectOptions(area, 'users');
    expect(event).toHaveValue('users.delete');
    expect(within(event).queryByRole('option', { name: 'Rule added' })).toBeNull();
    await userEvent.selectOptions(area, 'session');
    expect(event).toHaveValue('');
    await userEvent.selectOptions(event, 'session.login_failed');
    await userEvent.selectOptions(area, '');
    expect(event).toHaveValue('session.login_failed');
    await userEvent.selectOptions(area, 'session');

    await fill(screen.getByRole('textbox', { name: 'Who' }), ' ada ');
    await userEvent.type(screen.getByLabelText('From'), '2026-12-01T08:30');
    await userEvent.type(screen.getByLabelText('Until'), '2026-12-02T08:30');
    await userEvent.click(screen.getByRole('button', { name: 'Apply' }));

    await waitFor(() => {
      const params = calls.at(-1)?.url.searchParams;
      expect(params?.get('actor')).toBe('ada');
      expect(params?.get('resource')).toBe('session');
      expect(params?.get('event')).toBe('session.login_failed');
      expect(params?.get('since')).toBe(new Date('2026-12-01T08:30').toISOString());
      expect(params?.get('until')).toBe(new Date('2026-12-02T08:30').toISOString());
    });

    expect(await screen.findByText('Nothing recorded.')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Clear' }));

    expect(await screen.findByText('Firefox/140')).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'Who' })).toHaveValue('');
    expect(screen.getByRole('combobox', { name: 'Area' })).toHaveValue('');
  });

  it('shows the filters the server refused, and loads again after an error', async () => {
    let answer: { status: number; body: unknown } = { status: 403, body: { message: 'Forbidden' } };
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/audit': ({ url }) =>
        url.searchParams.has('actor') ? { status: 422, body: { message: 'Invalid.', errors: { actor: ['The actor field is too long.'] } } } : answer,
    });
    await renderPanel('/audit', fetcher);

    expect(await screen.findByRole('alert')).toHaveTextContent('You do not have permission to do this.');
    answer = { status: 200, ...page([entry]) };
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByText('Firefox/140')).toBeInTheDocument();

    // A blank name is no filter.
    await fill(screen.getByRole('textbox', { name: 'Who' }), '   ');
    await userEvent.click(screen.getByRole('button', { name: 'Apply' }));
    expect(screen.getByText('Firefox/140')).toBeInTheDocument();

    await userEvent.clear(screen.getByRole('textbox', { name: 'Who' }));
    await fill(screen.getByRole('textbox', { name: 'Who' }), 'x');
    await userEvent.click(screen.getByRole('button', { name: 'Apply' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('The actor field is too long.');
  });

  it('is in the menu for accounts with audit:view', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/audit': page([]) });
    await renderPanel('/audit', fetcher);

    expect(within(screen.getByRole('navigation', { name: 'Main' })).getByRole('link', { name: 'Audit log' })).toHaveAttribute('aria-current', 'page');
    expect(document.title).toBe('Audit log · Shieldon');
  });

  it('is closed to accounts without audit:view', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: viewer() } });
    await renderPanel('/audit', fetcher);

    expect(within(screen.getByRole('navigation', { name: 'Main' })).queryByRole('link', { name: 'Audit log' })).toBeNull();
    expect(screen.getByRole('alert')).toHaveTextContent('You do not have permission to see this page.');
  });
});
