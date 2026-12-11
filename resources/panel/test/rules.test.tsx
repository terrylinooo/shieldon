import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import type { Rule } from '../src/api/types';
import { fakeFetch, renderPanel } from './helpers';

const rule = (ip: string, type: Rule['type'], extra: Partial<Rule> = {}): Rule => ({
  ip,
  type,
  reason: type === 'allow' ? 'ip_allowed' : type === 'deny' ? 'manual_ban' : 'minutely_limit',
  created_at: '2026-12-11T10:00:00+00:00',
  expires_at: null,
  seconds_left: null,
  attempts: 0,
  last_attempt_at: null,
  ...extra,
});

const page = (data: Rule[], meta = {}) => ({
  body: { data, meta: { total: data.length, page: 1, per_page: 25, last_page: 1, ...meta } },
});

describe('RulesPage', () => {
  it('lists the rules with their type, reason and expiry', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/rules': page([
        rule('192.0.2.1', 'deny'),
        rule('2001:db8::1', 'temporary_deny', { expires_at: '2026-12-11T11:00:00+00:00', attempts: 3 }),
      ]),
    });
    await renderPanel('/rules', fetcher);

    const table = await screen.findByRole('table', { name: 'Stored rules' });
    const rows = within(table).getAllByRole('row');

    expect(rows).toHaveLength(3);
    expect(within(rows[1] as HTMLElement).getByRole('rowheader')).toHaveTextContent('192.0.2.1');
    expect(rows[1]).toHaveTextContent('Banned by an administrator');
    expect(rows[1]).toHaveTextContent('Never');
    expect(rows[2]).toHaveTextContent('Temporarily banned');
    expect(rows[2]).toHaveTextContent('Too many requests per minute');
  });

  it('filters by type and finds one address, starting from the first page', async () => {
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/rules': page([], { total: 60, last_page: 3 }) });
    await renderPanel('/rules', fetcher);

    await screen.findByText('No rules.');
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Show' }), 'temporary_deny');
    await userEvent.type(screen.getByRole('searchbox', { name: 'Find an IP address' }), '192.0.2.9');
    await userEvent.click(screen.getByRole('button', { name: 'Find' }));

    await waitFor(() => {
      expect(calls.at(-1)?.url.search).toBe('?type=temporary_deny&ip=192.0.2.9&page=1&per_page=25');
    });
  });

  it('finds the address a link names', async () => {
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/rules': page([rule('198.51.100.7', 'deny')]) });
    await renderPanel('/rules?ip=198.51.100.7', fetcher);

    await screen.findByRole('rowheader', { name: '198.51.100.7' });
    expect(screen.getByRole('searchbox', { name: 'Find an IP address' })).toHaveValue('198.51.100.7');
    expect(calls[1]?.url.search).toBe('?ip=198.51.100.7&page=1&per_page=25');
  });

  it('pages through the rules', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/rules': ({ url }) => page([rule(`192.0.2.${url.searchParams.get('page') ?? '0'}`, 'deny')], {
        total: 30,
        last_page: 2,
        page: Number(url.searchParams.get('page')),
      }),
    });
    await renderPanel('/rules', fetcher);

    await screen.findByText('192.0.2.1');
    expect(screen.getByRole('button', { name: 'Previous' })).toBeDisabled();

    await userEvent.click(screen.getByRole('button', { name: 'Next' }));

    expect(await screen.findByText('192.0.2.2')).toBeInTheDocument();
    expect(screen.getByText(/Page 2 of 2/)).toBeInTheDocument();
    expect(calls.at(-1)?.url.searchParams.get('page')).toBe('2');

    await userEvent.click(screen.getByRole('button', { name: 'Previous' }));

    expect(await screen.findByText('192.0.2.1')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Next' })).toBeEnabled();
  });

  it('adds a ban for a while and lists it', async () => {
    let rules: Rule[] = [];
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/rules': () => page(rules),
      'GET /shieldon/api/dashboard': { status: 500 },
      'POST /shieldon/api/rules': ({ body }) => {
        rules = [rule((body as { ip: string }).ip, 'deny', { expires_at: '2026-12-12T10:00:00+00:00' })];
        return { status: 201, body: { data: rules[0] } };
      },
    });
    await renderPanel('/rules', fetcher);

    await screen.findByText('No rules.');
    await userEvent.type(screen.getByRole('textbox', { name: 'IP address' }), ' 203.0.113.7 ');
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Duration' }), '1 day');
    await userEvent.click(screen.getByRole('button', { name: 'Add rule' }));

    expect(await screen.findByRole('status')).toHaveTextContent('The rule of 203.0.113.7 is saved.');
    expect(await screen.findByRole('rowheader', { name: '203.0.113.7' })).toBeInTheDocument();
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ ip: '203.0.113.7', type: 'deny', seconds: 86400 });
    expect(screen.getByRole('textbox', { name: 'IP address' })).toHaveValue('');
  });

  it('shows the field the server refused next to it', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/rules': page([]),
      'POST /shieldon/api/rules': { status: 422, body: { message: 'Invalid.', errors: { ip: ['The ip field must be a valid IP address.'] } } },
    });
    await renderPanel('/rules', fetcher);

    const field = await screen.findByRole('textbox', { name: 'IP address' });
    await userEvent.type(field, 'example.com');
    await userEvent.click(screen.getByRole('button', { name: 'Add rule' }));

    await waitFor(() => {
      expect(field).toHaveAttribute('aria-invalid', 'true');
    });
    expect(field).toHaveAccessibleDescription(/The ip field must be a valid IP address\./);
    expect(field).toHaveFocus();
  });

  it('says when the address has a rule already', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/rules': page([]),
      'POST /shieldon/api/rules': { status: 409, body: { message: '192.0.2.1 already has a rule.' } },
    });
    await renderPanel('/rules', fetcher);

    await userEvent.type(await screen.findByRole('textbox', { name: 'IP address' }), '192.0.2.1');
    await userEvent.click(screen.getByRole('button', { name: 'Add rule' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('192.0.2.1 already has a rule. Change that rule instead.');
  });

  it('changes a rule in place', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/rules': page([rule('192.0.2.1', 'deny')]),
      'PUT /shieldon/api/rules/192.0.2.1': { body: { data: rule('192.0.2.1', 'allow') } },
    });
    await renderPanel('/rules', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Edit 192.0.2.1' }));

    expect(screen.getByRole('heading', { name: 'Change the rule of 192.0.2.1' })).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'IP address' })).toHaveAttribute('readonly');

    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Rule' }), 'allow');
    await userEvent.click(screen.getByRole('button', { name: 'Save rule' }));

    expect(await screen.findByRole('status')).toHaveTextContent('The rule of 192.0.2.1 is saved.');
    expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({ type: 'allow', seconds: null });
    expect(screen.getByRole('heading', { name: 'Add a rule' })).toBeInTheDocument();
  });

  it('lifts a ban only once it is confirmed', async () => {
    let rules = [rule('192.0.2.1', 'temporary_deny')];
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/rules': () => page(rules),
      'DELETE /shieldon/api/rules/192.0.2.1': () => {
        rules = [];
        return { status: 204 };
      },
    });
    await renderPanel('/rules', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Lift ban' }));
    expect(screen.getByText('Lift the ban of 192.0.2.1?')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Confirm' })).toHaveFocus();

    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(calls.some((call) => call.method === 'DELETE')).toBe(false);

    await userEvent.click(screen.getByRole('button', { name: 'Lift ban' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByRole('status')).toHaveTextContent('The rule of 192.0.2.1 is removed.');
    expect(await screen.findByText('No rules.')).toBeInTheDocument();
    expect(calls.find((call) => call.method === 'DELETE')?.url.search).toBe('?reset_counters=1');
  });

  it('says so when the rule was gone already', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/rules': page([rule('192.0.2.1', 'allow')]),
      'DELETE /shieldon/api/rules/192.0.2.1': { status: 404, body: { message: 'Not Found' } },
    });
    await renderPanel('/rules', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Remove allow' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('That rule is no longer there.');
  });

  it('takes focus to the form of the rule edited', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/rules': page([rule('192.0.2.1', 'deny')]) });
    await renderPanel('/rules', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Edit 192.0.2.1' }));

    expect(screen.getByRole('heading', { name: 'Change the rule of 192.0.2.1' })).toHaveFocus();
  });

  it('keeps the expiry of a rule that has one unless another duration is picked', async () => {
    const expiring = rule('192.0.2.1', 'temporary_deny', { expires_at: '2026-12-11T11:00:00+00:00', seconds_left: 1_234 });
    // The time left is counted when the form is sent, not when the rules
    // were loaded.
    const now = vi.spyOn(Date, 'now').mockReturnValue(Date.parse('2026-12-11T10:40:00Z'));
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/rules': page([expiring]),
      'PUT /shieldon/api/rules/192.0.2.1': { body: { data: rule('192.0.2.1', 'allow') } },
    });
    await renderPanel('/rules', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Edit 192.0.2.1' }));

    const duration = screen.getByRole('combobox', { name: 'Duration' });
    expect(duration).toHaveDisplayValue(/^As it is, until /);
    expect(screen.getByRole('combobox', { name: 'Rule' })).toHaveAccessibleDescription(
      'Saving replaces this temporary ban: passing the CAPTCHA will no longer lift it.',
    );

    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Rule' }), 'allow');
    await userEvent.click(screen.getByRole('button', { name: 'Save rule' }));

    await screen.findByRole('status');
    expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({ type: 'allow', seconds: 1_200 });
    now.mockRestore();
  });

  it('refuses an address that is not valid in the search', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/rules': ({ url }) =>
        url.searchParams.has('ip')
          ? { status: 422, body: { message: 'Invalid.', errors: { ip: ['The ip field must be a valid IP address.'] } } }
          : page([]),
    });
    await renderPanel('/rules', fetcher);

    await screen.findByText('No rules.');
    await userEvent.type(screen.getByRole('searchbox', { name: 'Find an IP address' }), 'nonsense');
    await userEvent.click(screen.getByRole('button', { name: 'Find' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('The ip field must be a valid IP address.');
  });

  it('goes back a page when the only rule of the last one is removed, and focuses the message', async () => {
    let rules = [rule('192.0.2.26', 'deny')];
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/rules': ({ url }) =>
        url.searchParams.get('page') === '2'
          ? page(rules, { total: 25 + rules.length, page: 2, last_page: rules.length === 0 ? 1 : 2 })
          : page([rule('192.0.2.1', 'deny')], { total: 25 + rules.length, last_page: rules.length === 0 ? 1 : 2 }),
      'DELETE /shieldon/api/rules/192.0.2.26': () => {
        rules = [];
        return { status: 204 };
      },
    });
    await renderPanel('/rules', fetcher);

    await screen.findByText('192.0.2.1');
    await userEvent.click(screen.getByRole('button', { name: 'Next' }));
    await userEvent.click(await screen.findByRole('button', { name: 'Lift ban' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    const status = await screen.findByRole('status');
    expect(status).toHaveTextContent('The rule of 192.0.2.26 is removed.');
    await waitFor(() => {
      expect(status.parentElement).toHaveFocus();
    });
    expect(await screen.findByText('192.0.2.1')).toBeInTheDocument();
    expect(calls.at(-1)?.url.searchParams.get('page')).toBe('1');
  });

  it('goes back to all rules and every address', async () => {
    const all = [rule('192.0.2.1', 'deny'), rule('192.0.2.9', 'allow')];
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/rules': ({ url }) => {
        const matches = (name: string, value: string) => [null, value].includes(url.searchParams.get(name));
        return page(all.filter((item) => matches('type', item.type) && matches('ip', item.ip)));
      },
    });
    await renderPanel('/rules', fetcher);

    await screen.findByRole('rowheader', { name: '192.0.2.1' });
    const search = screen.getByRole('searchbox', { name: 'Find an IP address' });
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Show' }), 'allow');
    await userEvent.type(search, '192.0.2.9');
    await userEvent.click(screen.getByRole('button', { name: 'Find' }));

    await waitFor(() => {
      expect(screen.queryByRole('rowheader', { name: '192.0.2.1' })).not.toBeInTheDocument();
    });
    expect(calls.at(-1)?.url.search).toBe('?type=allow&ip=192.0.2.9&page=1&per_page=25');

    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Show' }), 'All rules');
    await userEvent.clear(search);
    await userEvent.type(search, '  ');
    await userEvent.click(screen.getByRole('button', { name: 'Find' }));

    expect(await screen.findByRole('rowheader', { name: '192.0.2.1' })).toBeInTheDocument();
    expect(screen.getByRole('rowheader', { name: '192.0.2.9' })).toBeInTheDocument();
  });

  it('edits an allow rule into a ban, or leaves it alone', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/rules': page([rule('192.0.2.1', 'allow')]),
      'PUT /shieldon/api/rules/192.0.2.1': { body: { data: rule('192.0.2.1', 'deny') } },
    });
    await renderPanel('/rules', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Edit 192.0.2.1' }));
    const type = screen.getByRole('combobox', { name: 'Rule' });
    expect(type).toHaveValue('allow');
    expect(screen.getByRole('combobox', { name: 'Duration' })).toHaveDisplayValue('For good');

    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(screen.getByRole('heading', { name: 'Add a rule' })).toBeInTheDocument();
    expect(calls.some((call) => call.method === 'PUT')).toBe(false);

    await userEvent.click(screen.getByRole('button', { name: 'Edit 192.0.2.1' }));
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Rule' }), 'deny');
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Duration' }), '1 hour');
    await userEvent.click(screen.getByRole('button', { name: 'Save rule' }));

    expect(await screen.findByRole('status')).toHaveTextContent('The rule of 192.0.2.1 is saved.');
    expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({ type: 'deny', seconds: 3600 });
  });

  it('shows each refused field next to it', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/rules': page([]),
      'POST /shieldon/api/rules': {
        status: 422,
        body: { message: 'Invalid.', errors: { type: ['The selected type is invalid.'], seconds: ['The seconds field must be at least 1.'] } },
      },
    });
    await renderPanel('/rules', fetcher);

    await userEvent.type(await screen.findByRole('textbox', { name: 'IP address' }), '192.0.2.1');
    await userEvent.click(screen.getByRole('button', { name: 'Add rule' }));

    const type = screen.getByRole('combobox', { name: 'Rule' });
    await waitFor(() => {
      expect(type).toHaveAttribute('aria-invalid', 'true');
    });
    expect(type).toHaveAccessibleDescription('The selected type is invalid.');
    expect(screen.getByRole('combobox', { name: 'Duration' })).toHaveAccessibleDescription('The seconds field must be at least 1.');
    expect(screen.getByRole('textbox', { name: 'IP address' })).toHaveAttribute('aria-invalid', 'false');
  });

  it('says what went wrong when a rule cannot be saved', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/rules': page([]),
      'POST /shieldon/api/rules': { status: 500, body: { message: 'Server Error' } },
    });
    await renderPanel('/rules', fetcher);

    await userEvent.type(await screen.findByRole('textbox', { name: 'IP address' }), '192.0.2.1');
    await userEvent.click(screen.getByRole('button', { name: 'Add rule' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Something went wrong: Server Error');
    expect(screen.getByRole('textbox', { name: 'IP address' })).toHaveValue('192.0.2.1');
  });

  it('says what went wrong when a rule cannot be removed', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/rules': page([rule('192.0.2.1', 'deny')]),
      'DELETE /shieldon/api/rules/192.0.2.1': { status: 419, body: { message: 'CSRF token mismatch.' } },
    });
    await renderPanel('/rules', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Lift ban' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Your session has expired.');
    expect(screen.getByRole('rowheader', { name: '192.0.2.1' })).toBeInTheDocument();
  });

  it('says why the rules did not load and loads them again when asked', async () => {
    let answer: { status: number; body: unknown } = { status: 403, body: { message: 'Forbidden' } };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/rules': () => answer });
    await renderPanel('/rules', fetcher);

    expect(await screen.findByRole('alert')).toHaveTextContent('You do not have permission to do this.');

    answer = { status: 200, body: page([rule('192.0.2.1', 'deny')]).body };
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));

    expect(await screen.findByRole('rowheader', { name: '192.0.2.1' })).toBeInTheDocument();
  });
});
