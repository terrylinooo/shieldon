import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Setting } from '../src/api/types';
import { fakeFetch, renderPanel, setting, viewer } from './helpers';

const settings: Setting[] = [
  setting({ key: 'rules.ip.allow', type: 'ip_ranges', value: ['192.0.2.0/24'], default: [], stored: true }),
  setting({ key: 'rules.ip.deny_all', type: 'bool', value: false, default: false }),
  setting({ key: 'filters.frequency.per_minute', type: 'nullable_int', min: 1, value: 60, default: 60 }),
  setting({ key: 'filters.cookie.limit', type: 'int', min: 1, value: 5, default: 5 }),
  setting({ key: 'captcha.driver', type: 'string', value: 'image', default: 'image', choices: ['image', 'recaptcha', 'turnstile'] }),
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
  it('leaves a stage\'s options to its card on the Rule components page', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/settings': {
        body: {
          settings: [
            setting({ key: 'filters.frequency.per_minute', type: 'nullable_int', value: 60, default: 60, stage: 'frequency' }),
            setting({ key: 'captcha.driver', type: 'string', value: 'image', default: 'image', stage: null }),
          ],
        },
      },
    });
    await renderPanel('/settings', fetcher);

    expect(await screen.findByRole('textbox', { name: 'Driver' })).toBeInTheDocument();
    expect(screen.queryByRole('spinbutton', { name: 'Requests per minute' })).toBeNull();
  });

  it('gives a group of four or more numbers a whole row, its fields side by side', async () => {
    const limits = ['per_second', 'per_minute', 'per_hour', 'per_day'].map((name) =>
      setting({ key: `filters.frequency.${name}`, type: 'nullable_int', min: 1, value: 10, default: 10 }),
    );
    const flags = ['one', 'two', 'three', 'four'].map((name) => setting({ key: `app.${name}`, type: 'bool', value: false, default: false }));
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/settings': { body: { settings: [...limits, ...flags] } } });
    await renderPanel('/settings', fetcher);

    const frequency = (await screen.findByRole('heading', { name: 'Request frequency' })).closest('section') as HTMLElement;
    expect(frequency).toHaveClass('lg:col-span-2');
    expect(within(frequency).getAllByRole('spinbutton')).toHaveLength(4);

    const app = screen.getByRole('heading', { name: 'app' }).closest('section') as HTMLElement;
    expect(app).not.toHaveClass('lg:col-span-2');
  });

  it('shows each setting with the input its type needs, grouped', async () => {
    const { fetcher } = api();
    await renderPanel('/settings', fetcher);

    const ip = await screen.findByRole('heading', { name: 'IP addresses' });
    const group = ip.closest('section') as HTMLElement;

    expect(within(group).getByRole('textbox', { name: 'Allowed addresses and ranges' })).toHaveValue('192.0.2.0/24');
    expect(within(group).getByRole('checkbox', { name: 'Deny every address not allowed' })).not.toBeChecked();
    expect(within(group).getByText('Changed here')).toBeInTheDocument();
    expect(screen.getByRole('spinbutton', { name: 'Requests per minute' })).toHaveValue(60);
    expect(screen.getByRole('spinbutton', { name: 'Requests per minute' })).toHaveAccessibleDescription(
      'Config value: 60 · Leave empty to turn it off. · At least 1.',
    );
    expect(screen.getByRole('combobox', { name: 'Driver' })).toHaveValue('image');
    expect(screen.getByRole('group', { name: 'Notify me when' })).toBeInTheDocument();
    expect(screen.getByRole('checkbox', { name: 'A temporary ban becomes permanent' })).toBeChecked();
    // A setting an app added has no translation; its key stands in.
    expect(screen.getByRole('checkbox', { name: 'app.custom_flag' })).toBeChecked();
  });

  it('saves only what changed, typed', async () => {
    const { fetcher, calls } = api();
    await renderPanel('/settings', fetcher);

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
    await renderPanel('/settings', fetcher);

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
    await renderPanel('/settings', fetcher);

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
    await renderPanel('/settings', fetcher);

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
    await renderPanel('/settings', fetcher);

    await userEvent.selectOptions(await screen.findByRole('combobox', { name: 'Driver' }), 'turnstile');
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('The CAPTCHA driver "hcaptcha" cannot be used.');
  });

  it('offers the CAPTCHA drivers in a select, keeping one in force that is no longer offered', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/settings': {
        body: { settings: settings.map((item) => (item.key === 'captcha.driver' ? { ...item, value: 'hcaptcha', default: 'hcaptcha' } : item)) },
      },
    });
    await renderPanel('/settings', fetcher);

    const driver = await screen.findByRole('combobox', { name: 'Driver' });
    expect(driver.tagName).toBe('SELECT');
    expect(driver).toHaveValue('hcaptcha');
    expect(within(driver).getAllByRole('option').map((option) => option.textContent)).toEqual([
      'Image CAPTCHA (image)',
      'Google reCAPTCHA v2 (recaptcha)',
      'Cloudflare Turnstile (turnstile)',
      'hcaptcha',
    ]);
    expect(screen.getByText(/Config value: hcaptcha/)).toBeInTheDocument();

    await userEvent.selectOptions(driver, 'recaptcha');
    expect(driver).toHaveValue('recaptcha');
  });

  it('says why the settings did not save', async () => {
    const { fetcher } = api({ status: 500, body: { message: 'Server Error' } });
    await renderPanel('/settings', fetcher);

    await userEvent.click(await screen.findByRole('checkbox', { name: 'Deny every address not allowed' }));
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Something went wrong: Server Error');
    expect(screen.getByRole('checkbox', { name: 'Deny every address not allowed' })).toBeChecked();
  });

  it('says why the settings did not load and loads them again when asked', async () => {
    let answer: { status: number; body: unknown } = { status: 403, body: { message: 'Forbidden' } };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/settings': () => answer });
    await renderPanel('/settings', fetcher);

    expect(await screen.findByRole('alert')).toHaveTextContent('You do not have permission to do this.');

    answer = { status: 200, body: { settings } };
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));

    expect(await screen.findByRole('heading', { name: 'IP addresses' })).toBeInTheDocument();
  });

  it('keeps a stored value after all when asked to', async () => {
    const { fetcher, calls } = api();
    await renderPanel('/settings', fetcher);

    const field = await screen.findByRole('textbox', { name: 'Allowed addresses and ranges' });
    await userEvent.click(screen.getByRole('button', { name: 'Use config value' }));
    await userEvent.click(screen.getByRole('button', { name: 'Keep this value' }));

    expect(field).toBeEnabled();
    expect(field).toHaveValue('192.0.2.0/24');
    expect(screen.queryByText('Goes back to the config value')).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    expect(screen.getByRole('status')).toHaveTextContent('Nothing to save.');
    expect(calls.some((call) => call.method === 'PUT')).toBe(false);
  });
});

describe('SettingsPage with settings an app added', () => {
  const custom: Setting[] = [
    setting({ key: 'app.timeout', type: 'nullable_int', value: null, default: null }),
    setting({ key: 'app.retries', type: 'int', min: 1, max: 10, value: 3, default: 3 }),
    setting({ key: 'app.tags', type: 'strings', value: null, default: ['a', 'b'] }),
    setting({
      key: 'app.events',
      type: 'strings',
      choices: ['ban_escalated', 'custom_event'],
      value: ['ban_escalated', 'custom_event'],
      default: ['custom_event'],
    }),
    setting({ key: 'app.note', type: 'nullable_string', value: 'hello', default: null }),
    setting({ key: 'app.label', type: 'nullable_string', value: null, default: null }),
  ];

  function customApi() {
    return fakeFetch({
      'GET /shieldon/api/settings': { body: { settings: custom } },
      'PUT /shieldon/api/settings': { body: { settings: custom } },
    });
  }

  it('describes each one from its type, with untranslated names as they are', async () => {
    const { fetcher } = customApi();
    await renderPanel('/settings', fetcher);

    expect(await screen.findByRole('heading', { name: 'app' })).toBeInTheDocument();

    const timeout = screen.getByRole('spinbutton', { name: 'app.timeout' });
    expect(timeout).toHaveValue(null);
    expect(timeout).toHaveAccessibleDescription('Config value: Off · Leave empty to turn it off.');
    expect(screen.getByRole('spinbutton', { name: 'app.retries' })).toHaveAccessibleDescription('Config value: 3 · From 1 to 10.');

    const tags = screen.getByRole('textbox', { name: 'app.tags' });
    expect(tags).toHaveValue('');
    expect(tags).toHaveAccessibleDescription('Config value: a, b · One per line.');

    const events = screen.getByRole('group', { name: 'app.events' });
    expect(events).toHaveAccessibleDescription('Config value: custom_event');
    expect(within(events).getByRole('checkbox', { name: 'custom_event' })).toBeChecked();
    expect(within(events).getByRole('checkbox', { name: 'A temporary ban becomes permanent' })).toBeChecked();

    expect(screen.getByRole('textbox', { name: 'app.note' })).toHaveValue('hello');
  });

  it('sends each value in the type the server expects', async () => {
    const { fetcher, calls } = customApi();
    await renderPanel('/settings', fetcher);

    await userEvent.type(await screen.findByRole('spinbutton', { name: 'app.timeout' }), '1.5');
    await userEvent.clear(screen.getByRole('spinbutton', { name: 'app.retries' }));
    await userEvent.type(screen.getByRole('textbox', { name: 'app.tags' }), 'x{Enter}y');
    await userEvent.click(screen.getByRole('checkbox', { name: 'custom_event' }));
    await userEvent.clear(screen.getByRole('textbox', { name: 'app.note' }));
    await userEvent.type(screen.getByRole('textbox', { name: 'app.label' }), 'Front door');
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Settings saved.');
    expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({
      values: {
        // Not a whole number, nor empty for a number that cannot be off:
        // sent as typed for the server to refuse.
        'app.timeout': '1.5',
        'app.retries': '',
        'app.tags': ['x', 'y'],
        'app.events': ['ban_escalated'],
        'app.note': null,
        'app.label': 'Front door',
      },
      forget: [],
    });
  });

  it('shows a Viewer the settings without a way to change them or the logo', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: viewer() }, 'GET /shieldon/api/settings': { body: { settings } } });
    await renderPanel('/settings', fetcher);

    expect(await screen.findByText('You can see the settings, but not change them.')).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Logo' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Save changes' })).toBeNull();
    for (const field of screen.getAllByRole('checkbox')) {
      expect(field).toBeDisabled();
    }
  });
});
