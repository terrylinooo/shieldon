import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Setting } from '../src/api/types';
import { fakeFetch, renderPanel, setting } from './helpers';

const settings: Setting[] = [
  setting({ key: 'rules.ip.allow', type: 'ip_ranges', value: ['192.0.2.0/24'], default: [], stored: true }),
  setting({ key: 'rules.ip.deny_all', type: 'bool', value: false, default: false }),
  setting({ key: 'filters.frequency.per_minute', type: 'nullable_int', min: 1, value: 60, default: 60 }),
  setting({ key: 'filters.cookie.limit', type: 'int', min: 1, value: 5, default: 5 }),
  setting({ key: 'captcha.driver', type: 'string', value: 'image', default: 'image', suggestions: ['image', 'turnstile'] }),
  setting({
    key: 'notifications.events',
    type: 'strings',
    choices: ['ban_escalated', 'temporary_ban', 'manual_ban'],
    value: ['ban_escalated'],
    default: ['ban_escalated'],
  }),
  setting({ key: 'app.custom_flag', type: 'bool', value: true, default: true }),
];

function api(update: Parameters<typeof fakeFetch>[0][string] = { body: { settings } }) {
  return fakeFetch({ 'GET /shieldon/api/settings': { body: { settings } }, 'PUT /shieldon/api/settings': update });
}

describe('SettingsPage', () => {
  it('shows each setting with the input its type needs, grouped', async () => {
    const { fetcher } = api();
    renderPanel('/settings', fetcher);

    const ip = await screen.findByRole('heading', { name: 'IP addresses' });
    const group = ip.closest('section') as HTMLElement;

    expect(within(group).getByRole('textbox', { name: 'Allowed addresses and ranges' })).toHaveValue('192.0.2.0/24');
    expect(within(group).getByRole('checkbox', { name: 'Deny every address not allowed' })).not.toBeChecked();
    expect(within(group).getByText('Changed here')).toBeInTheDocument();
    expect(screen.getByRole('spinbutton', { name: 'Requests per minute' })).toHaveValue(60);
    expect(screen.getByRole('spinbutton', { name: 'Requests per minute' })).toHaveAccessibleDescription(
      'Config value: 60 Leave empty to turn it off. At least 1.',
    );
    expect(screen.getByRole('combobox', { name: 'Driver' })).toHaveValue('image');
    expect(screen.getByRole('group', { name: 'Notify me when' })).toBeInTheDocument();
    expect(screen.getByRole('checkbox', { name: 'A temporary ban becomes permanent' })).toBeChecked();
    // A setting an app added has no translation; its key stands in.
    expect(screen.getByRole('checkbox', { name: 'app.custom_flag' })).toBeChecked();
  });

  it('saves only what changed, typed', async () => {
    const { fetcher, calls } = api();
    renderPanel('/settings', fetcher);

    const perMinute = await screen.findByRole('spinbutton', { name: 'Requests per minute' });
    await userEvent.clear(perMinute);
    await userEvent.click(screen.getByRole('checkbox', { name: 'An administrator bans an address' }));
    await userEvent.type(screen.getByRole('textbox', { name: 'Allowed addresses and ranges' }), '{Enter} 2001:db8::/32 {Enter}{Enter}');
    await userEvent.click(screen.getByRole('checkbox', { name: 'Deny every address not allowed' }));
    await userEvent.click(screen.getByRole('checkbox', { name: 'Deny every address not allowed' }));
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Settings saved.');
    expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({
      values: {
        'filters.frequency.per_minute': null,
        'notifications.events': ['ban_escalated', 'manual_ban'],
        'rules.ip.allow': ['192.0.2.0/24', '2001:db8::/32'],
      },
      forget: [],
    });
  });

  it('brings back the config value of a stored setting', async () => {
    const { fetcher, calls } = api();
    renderPanel('/settings', fetcher);

    const field = await screen.findByRole('textbox', { name: 'Allowed addresses and ranges' });
    await userEvent.click(screen.getByRole('button', { name: 'Use config value' }));

    expect(field).toBeDisabled();
    expect(field).toHaveValue('');
    expect(screen.getByText('Goes back to the config value')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    await waitFor(() => {
      expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({ values: {}, forget: ['rules.ip.allow'] });
    });
  });

  it('says when there is nothing to save', async () => {
    const { fetcher, calls } = api();
    renderPanel('/settings', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Save changes' }));

    expect(screen.getByRole('status')).toHaveTextContent('Nothing to save.');
    expect(calls.some((call) => call.method === 'PUT')).toBe(false);
  });

  it('marks the setting the server refused', async () => {
    const { fetcher } = api({
      status: 422,
      body: {
        message: 'Invalid.',
        errors: { 'filters.cookie.limit': ['Setting "filters.cookie.limit" must be at least 1, 0 given.'] },
      },
    });
    renderPanel('/settings', fetcher);

    const limit = await screen.findByRole('spinbutton', { name: 'Requests without the cookie' });
    await userEvent.clear(limit);
    await userEvent.type(limit, '0');
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Some settings were not saved.');
    expect(limit).toHaveAttribute('aria-invalid', 'true');
    expect(limit).toHaveAccessibleDescription(/must be at least 1, 0 given\./);
  });

  it('shows a refusal that names no setting at the top', async () => {
    const { fetcher } = api({
      status: 422,
      body: { message: 'Invalid.', errors: { values: ['The CAPTCHA driver "hcaptcha" cannot be used.'] } },
    });
    renderPanel('/settings', fetcher);

    const driver = await screen.findByRole('combobox', { name: 'Driver' });
    await userEvent.clear(driver);
    await userEvent.type(driver, 'hcaptcha');
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('The CAPTCHA driver "hcaptcha" cannot be used.');
  });
});
