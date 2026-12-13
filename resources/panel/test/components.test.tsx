import { cleanup, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Pipeline, PipelineComponent, PipelineStage, Setting } from '../src/api/types';
import { blankCondition, describeCondition, validateComponent } from '../src/components/ComponentForm';
import { banText, parseHeaders } from '../src/components/PipelineTrial';
import { createI18n } from '../src/i18n';
import { stageName } from '../src/pages/ComponentsPage';
import { account, type Call, fakeFetch, fill, renderPanel, session, setting, viewer } from './helpers';

function stage(id: string, overrides: Partial<PipelineStage> = {}): PipelineStage {
  return {
    id,
    name: id,
    description: `What ${id} does.`,
    kind: 'rule',
    source: 'builtin',
    class: `Shieldon\\Core\\Inspection\\Rules\\${id}`,
    component: null,
    enabled: true,
    described: true,
    verdicts: ['deny'],
    cost: 'memory',
    settings: [],
    translations: {},
    ...overrides,
  };
}

const adminArea: PipelineComponent = {
  id: 7,
  stage: 'component:7',
  name: 'Admin area',
  description: 'Only the office opens /admin.',
  match: 'all',
  action: 'deny',
  conditions: [
    { field: 'path', operator: 'prefix', value: '/admin', header: null, negate: false },
    { field: 'ip', operator: 'in_range', value: '192.0.2.0/24', header: null, negate: true },
    { field: 'header', operator: 'present', value: '', header: 'X-Office', negate: false },
  ],
  enabled: true,
};

const RULES: Pipeline['conditions'] = {
  fields: {
    path: ['prefix', 'equals', 'glob'],
    method: ['equals'],
    header: ['present', 'equals', 'contains'],
    user_agent: ['contains', 'equals'],
    ip: ['in_range'],
  },
  methods: ['GET', 'POST', 'PUT', 'DELETE'],
  limits: { name: 100, description: 500, conditions: 3, value: 512, stars: 8, components: 100 },
};

function pipeline(overrides: Partial<Pipeline> = {}): Pipeline {
  return {
    stages: [
      stage('ip', { verdicts: ['allow', 'deny'], settings: ['rules.ip.allow', 'rules.ip.deny_all'] }),
      stage('rule_list', { verdicts: ['allow', 'deny', 'challenge'], cost: 'database' }),
      stage('component:7', { name: 'Admin area', kind: 'custom', source: 'panel', class: null, component: 7 }),
      stage('App\\Firewall\\GeoRule', {
        name: 'GeoRule',
        description: '',
        kind: 'custom',
        source: 'app',
        class: 'App\\Firewall\\GeoRule',
        described: false,
        verdicts: [],
        cost: null,
      }),
      stage('frequency', {
        kind: 'filter',
        verdicts: ['challenge'],
        cost: 'counters',
        enabled: false,
        settings: ['filters.frequency.per_minute'],
      }),
    ],
    components: [adminArea],
    findings: [],
    stored: false,
    differs: false,
    moved: false,
    overrides: { enabled: [], disabled: [] },
    unknown: [],
    broken: [],
    conditions: RULES,
    version: 'v1',
    ...overrides,
  };
}

const settings: Setting[] = [
  setting({ key: 'rules.ip.allow', type: 'ip_ranges', value: ['192.0.2.0/24'], default: [], stored: true, stage: 'ip' }),
  setting({ key: 'rules.ip.deny_all', type: 'bool', value: false, default: false, stage: 'ip' }),
  setting({ key: 'filters.frequency.per_minute', type: 'nullable_int', min: 1, value: 60, default: 60, stage: 'frequency' }),
  setting({ key: 'captcha.driver', type: 'string', value: 'image', default: 'image', choices: ['image'] }),
];

type Handlers = Parameters<typeof fakeFetch>[0];

function api(handlers: Handlers = {}, data: Pipeline = pipeline()) {
  return fakeFetch({
    'GET /shieldon/api/components': { body: data },
    'GET /shieldon/api/settings': { body: { settings } },
    'POST /shieldon/api/components/pipeline/check': { body: { findings: [] } },
    ...handlers,
  });
}

const last = (calls: Call[], method: string, path: string) =>
  calls.filter((call) => call.method === method && call.url.pathname === `/shieldon/api${path}`).at(-1);

async function card(name: string): Promise<HTMLElement> {
  return screen.findByRole('listitem', { name });
}


const tabs = () => screen.getByRole('navigation', { name: 'Rule components sections' });

describe('ComponentsPage', () => {
  it('shows every stage in order with what it decides and costs, and how the pipeline works', async () => {
    const { fetcher } = api({}, pipeline({ unknown: ['component:9'], findings: [{ problem: 'nothing_enabled', severity: 'warning', stage: null, other: null }] }));
    await renderPanel('/components', fetcher);

    expect(screen.getByRole('heading', { level: 1, name: 'Rule components' })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'How the pipeline works' })).toBeNull();

    const list = await screen.findByRole('list', { name: 'Inspection pipeline' });
    expect(within(list).getAllByRole('heading', { level: 3 }).map((heading) => heading.textContent)).toEqual([
      'IP addresses',
      'Stored rules',
      'Admin area',
      'GeoRule',
      'Request frequency',
    ]);

    const ip = await card('IP addresses');
    expect(ip).toHaveTextContent('Allows the addresses and ranges on its allow list');
    expect(ip).toHaveTextContent('Can decide: Allowed, Denied');
    expect(ip).toHaveTextContent('Checked in memory');
    expect(within(ip).getByText('Position 1 of 5')).toHaveClass('sr-only');
    expect(within(ip).getByRole('checkbox', { name: 'Run IP addresses' })).toBeChecked();
    expect(within(ip).getByRole('button', { name: 'Move IP addresses up' })).toBeDisabled();

    const geo = await card('GeoRule');
    expect(geo).toHaveTextContent('Your app');
    expect(geo).toHaveTextContent('Not described');
    expect(geo).toHaveTextContent('App\\Firewall\\GeoRule');
    expect(geo).not.toHaveTextContent('Can decide');

    const admin = await card('Admin area');
    expect(admin).toHaveTextContent('Built here');
    expect(admin).toHaveTextContent('Every condition is met');
    expect(admin).toHaveTextContent('Path starts with /admin');
    expect(admin).toHaveTextContent('not: IP address is in 192.0.2.0/24');
    expect(admin).toHaveTextContent('Header X-Office is sent');
    expect(admin).toHaveTextContent('Then: deny the request.');

    const frequency = await card('Request frequency');
    expect(within(frequency).getByRole('checkbox', { name: 'Run Request frequency' })).not.toBeChecked();
    expect(within(frequency).getByRole('button', { name: 'Move Request frequency down' })).toBeDisabled();
    expect(frequency).toHaveTextContent('Filter');

    expect(screen.getByRole('alert')).toHaveTextContent('The saved order or switches name components that are gone (component:9)');
    expect(screen.getByText('The order is the one in config/shieldon.php until you save one here.')).toBeInTheDocument();
    await userEvent.click(within(tabs()).getByRole('link', { name: /^About/ }));
    expect(screen.getByText(/Every component is switched off/)).toBeInTheDocument();
  });

  it('keeps how the pipeline works and the order check under About, marked when the order has findings', async () => {
    const { fetcher } = api({}, pipeline({ findings: [{ problem: 'nothing_enabled', severity: 'warning', stage: null, other: null }] }));
    await renderPanel('/components', fetcher);

    await screen.findByRole('list', { name: 'Inspection pipeline' });
    const about = within(tabs()).getByRole('link', { name: /^About/ });
    expect(within(about).getByText('the order has warnings')).toHaveClass('sr-only');
    await userEvent.click(about);
    expect(screen.getByRole('heading', { name: 'How the pipeline works' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Order check' })).toBeInTheDocument();
    expect(screen.queryByRole('list', { name: 'Inspection pipeline' })).toBeNull();

    await userEvent.click(within(tabs()).getByRole('link', { name: 'Rule components' }));
    expect(screen.getByRole('list', { name: 'Inspection pipeline' })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'How the pipeline works' })).toBeNull();
  });

  it('opens About from its own address, and sends an unknown tab back to the pipeline', async () => {
    const { fetcher } = api();
    await renderPanel('/components/about', fetcher);
    expect(await screen.findByText('Nothing to fix in this order.')).toBeInTheDocument();
    expect(within(tabs()).getByRole('link', { name: 'About' })).toHaveAttribute('aria-current', 'page');

    cleanup();
    await renderPanel('/components/nope', fetcher);
    expect(await screen.findByRole('list', { name: 'Inspection pipeline' })).toBeInTheDocument();
  });

  it('names an app stage in the panel\'s language when it says how', async () => {
    const translated = pipeline();
    translated.stages[3] = { ...(translated.stages[3] as PipelineStage), translations: { ja: { name: '国別', description: '国で拒否します。' } } };
    const { fetcher } = api({}, translated);
    await renderPanel('/components', fetcher, 'ja');

    const geo = await card('国別');
    expect(geo).toHaveTextContent('国で拒否します。');
    expect(screen.getByRole('heading', { level: 3, name: 'IP アドレス' })).toBeInTheDocument();
  });

  it('says the order was saved here, and that nothing is wrong with it', async () => {
    const { fetcher } = api({}, pipeline({ stored: true }));
    await renderPanel('/components', fetcher);

    expect(await screen.findByText('Saved here over config/shieldon.php: the order, if it moved, and the switches marked “Set here”. Everything else follows the configuration.')).toBeInTheDocument();
    await userEvent.click(within(tabs()).getByRole('link', { name: 'About' }));
    expect(screen.getByText('Nothing to fix in this order.')).toBeInTheDocument();
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('says when the pipeline cannot be read, and reads it again', async () => {
    let fail = true;
    const { fetcher } = api({
      // A refusal is not asked again on its own.
      'GET /shieldon/api/components': () => (fail ? { status: 403, body: { message: 'Forbidden' } } : { body: pipeline() }),
    });
    await renderPanel('/components', fetcher);

    expect(await screen.findByText('You do not have permission to do this.')).toBeInTheDocument();
    fail = false;
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await card('IP addresses')).toBeInTheDocument();
  });

  describe('the order', () => {
    it('moves a stage, says so, keeps the focus on the button and checks the draft', async () => {
      const { fetcher, calls } = api({
        'POST /shieldon/api/components/pipeline/check': {
          body: { findings: [{ problem: 'allow_after_filter', severity: 'error', stage: 'ip', other: 'frequency' }] },
        },
      });
      await renderPanel('/components', fetcher);

      // Down into the middle: the focus stays on the button pressed.
      await userEvent.click(within(await card('IP addresses')).getByRole('button', { name: 'Move IP addresses down' }));
      expect(screen.getByText('IP addresses moved to position 2 of 5.')).toBeInTheDocument();
      expect(within(await card('IP addresses')).getByRole('button', { name: 'Move IP addresses down' })).toHaveFocus();

      await waitFor(() => {
        expect(last(calls, 'POST', '/components/pipeline/check')?.body).toEqual({
          order: ['rule_list', 'ip', 'component:7', 'App\\Firewall\\GeoRule', 'frequency'],
          disabled: ['frequency'],
        });
      });
      expect(await screen.findByText('The order check found 1 error(s) and 0 warning(s).')).toBeInTheDocument();
      expect(screen.getByText('Fix the order check’s errors (under About) before saving this order.')).toBeInTheDocument();
      expect(screen.getByRole('button', { name: 'Save order' })).toBeDisabled();
      await userEvent.click(screen.getByRole('link', { name: 'See them under About' }));
      expect(screen.getByText(/IP addresses can let a request through, but runs below the filter Request frequency/)).toBeInTheDocument();
      expect(screen.getByText('Error:')).toBeInTheDocument();
      await userEvent.click(within(tabs()).getByRole('link', { name: 'Rule components' }));

      // Up in the middle keeps the up button; up to the top hands the focus to down.
      await userEvent.click(within(await card('Admin area')).getByRole('button', { name: 'Move Admin area up' }));
      expect(within(await card('Admin area')).getByRole('button', { name: 'Move Admin area up' })).toHaveFocus();
      await userEvent.click(within(await card('Admin area')).getByRole('button', { name: 'Move Admin area up' }));
      expect(within(await card('Admin area')).getByRole('button', { name: 'Move Admin area down' })).toHaveFocus();
      expect(screen.getByText('Admin area moved to position 1 of 5.')).toBeInTheDocument();

      // Down to the bottom hands the focus to up.
      await userEvent.click(within(await card('GeoRule')).getByRole('button', { name: 'Move GeoRule down' }));
      expect(within(await card('GeoRule')).getByRole('button', { name: 'Move GeoRule up' })).toHaveFocus();

      await userEvent.click(screen.getByRole('button', { name: 'Undo changes' }));
      expect(screen.queryByRole('button', { name: 'Save order' })).toBeNull();
      expect(screen.getByRole('list', { name: 'Inspection pipeline' }).querySelector('h3')).toHaveTextContent('IP addresses');
    });

    it('switches a stage on and off, and saves the order', async () => {
      const saved = pipeline({ stored: true });
      const { fetcher, calls } = api({ 'PUT /shieldon/api/components/pipeline': { body: saved } });
      await renderPanel('/components', fetcher);

      const frequency = within(await card('Request frequency')).getByRole('checkbox', { name: 'Run Request frequency' });
      await userEvent.click(frequency);
      expect(screen.getByText('Request frequency switched on.')).toBeInTheDocument();
      await userEvent.click(frequency);
      expect(screen.getByText('Request frequency switched off.')).toBeInTheDocument();
      // Back as saved: nothing to save.
      expect(screen.queryByRole('button', { name: 'Save order' })).toBeNull();

      await userEvent.click(within(await card('Stored rules')).getByRole('checkbox', { name: 'Run Stored rules' }));
      expect(screen.getByText('The order has changes that are not saved yet.')).toBeInTheDocument();
      await waitFor(() => {
        expect(screen.getByRole('button', { name: 'Save order' })).toBeEnabled();
      });
      await userEvent.click(screen.getByRole('button', { name: 'Save order' }));

      expect(await screen.findByText('Order saved. It applies from the next request.')).toBeInTheDocument();
      expect(last(calls, 'PUT', '/components/pipeline')?.body).toEqual({
        order: ['ip', 'rule_list', 'component:7', 'App\\Firewall\\GeoRule', 'frequency'],
        disabled: ['rule_list', 'frequency'],
        version: 'v1',
      });
      expect(screen.getByText('Saved here over config/shieldon.php: the order, if it moved, and the switches marked “Set here”. Everything else follows the configuration.')).toBeInTheDocument();
    });

    it('shows why the server refused an order, and any other failure', async () => {
      let refuse = true;
      let offline = false;
      const { fetcher } = api({
        'PUT /shieldon/api/components/pipeline': () => {
          if (offline) {
            throw new TypeError('Failed to fetch');
          }

          return refuse
            ? {
                status: 422,
                body: {
                  message: 'refused',
                  errors: { order: ['refused'] },
                  findings: [{ problem: 'manual_rules_shadowed', severity: 'error', stage: 'rule_list', other: 'gone' }],
                },
              }
            : { status: 500, body: { message: 'Server Error' } };
        },
      });
      await renderPanel('/components', fetcher);

      await userEvent.click(within(await card('Stored rules')).getByRole('checkbox', { name: 'Run Stored rules' }));
      await waitFor(() => {
        expect(screen.getByRole('button', { name: 'Save order' })).toBeEnabled();
      });
      await userEvent.click(screen.getByRole('button', { name: 'Save order' }));

      expect(await screen.findByText('The order was not saved: fix the errors in the order check.')).toBeInTheDocument();
      // A stage the page does not know is named by its id.
      await userEvent.click(screen.getByRole('link', { name: 'See them under About' }));
      expect(screen.getByText(/Stored rules runs below gone, which can block a request first/)).toBeInTheDocument();
      await userEvent.click(within(tabs()).getByRole('link', { name: 'Rule components' }));

      refuse = false;
      await userEvent.click(within(await card('IP addresses')).getByRole('checkbox', { name: 'Run IP addresses' }));
      await waitFor(() => {
        expect(screen.getByRole('button', { name: 'Save order' })).toBeEnabled();
      });
      await userEvent.click(screen.getByRole('button', { name: 'Save order' }));
      expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();

      offline = true;
      await userEvent.click(screen.getByRole('button', { name: 'Save order' }));
      expect(await screen.findByText('Something went wrong: Failed to fetch')).toBeInTheDocument();
    });
  });

  it('shows a Viewer the pipeline without anything that changes it', async () => {
    const { fetcher, calls } = api({ 'GET /shieldon/api/auth/session': { body: viewer() } });
    await renderPanel('/components', fetcher);

    const ip = await card('IP addresses');
    expect(within(ip).getByRole('checkbox', { name: 'Run IP addresses' })).toBeDisabled();
    expect(within(ip).getByRole('button', { name: 'Move IP addresses down' })).toBeDisabled();
    expect(screen.queryByRole('button', { name: 'Build a component' })).toBeNull();
    expect(within(await card('Admin area')).queryByRole('button', { name: 'Edit' })).toBeNull();

    await userEvent.click(await within(ip).findByText('Options (2)'));
    expect(within(ip).getByRole('textbox', { name: 'Allowed addresses and ranges' })).toBeDisabled();
    expect(within(ip).queryByRole('button', { name: 'Save options' })).toBeNull();
    expect(calls.some((call) => call.method !== 'GET')).toBe(false);
  });

  it('shows no options to someone who may not see the settings', async () => {
    const operator = session({ user: account({ role: 'operator', permissions: ['components:view', 'components:delete'] }) });
    const { fetcher, calls } = api({ 'GET /shieldon/api/auth/session': { body: operator } });
    await renderPanel('/components', fetcher);

    const admin = await card('Admin area');
    expect(within(admin).queryByRole('button', { name: 'Edit' })).toBeNull();
    expect(within(admin).getByRole('button', { name: 'Delete' })).toBeInTheDocument();
    expect(screen.queryByText(/^Options/)).toBeNull();
    expect(calls.some((call) => call.url.pathname === '/shieldon/api/settings')).toBe(false);
  });

  it('shows neither edit nor delete to someone who may only look', async () => {
    const looker = session({ user: account({ role: 'viewer', permissions: ['components:view'] }) });
    const { fetcher } = api({ 'GET /shieldon/api/auth/session': { body: looker } });
    await renderPanel('/components', fetcher);

    const admin = await card('Admin area');
    expect(within(admin).queryByRole('button', { name: 'Edit' })).toBeNull();
    expect(within(admin).queryByRole('button', { name: 'Delete' })).toBeNull();
  });

  describe('a stage\'s options', () => {
    it('saves what changed, from the stage\'s card', async () => {
      let answer: { status?: number; body?: unknown } = { body: { settings } };
      const { fetcher, calls } = api({ 'PUT /shieldon/api/settings': () => answer });
      await renderPanel('/components', fetcher);

      const ip = await card('IP addresses');
      await userEvent.click(await within(ip).findByText('Options (2)'));
      await userEvent.click(within(ip).getByRole('button', { name: 'Save options' }));
      expect(await within(ip).findByText('Nothing to save.')).toBeInTheDocument();

      await userEvent.click(within(ip).getByRole('checkbox', { name: 'Deny every address not allowed' }));
      await userEvent.click(within(ip).getByRole('button', { name: 'Use config value' }));
      await userEvent.click(within(ip).getByRole('button', { name: 'Keep this value' }));
      await userEvent.click(within(ip).getByRole('button', { name: 'Use config value' }));
      await userEvent.click(within(ip).getByRole('button', { name: 'Save options' }));

      expect(await within(ip).findByText('Settings saved.')).toBeInTheDocument();
      expect(last(calls, 'PUT', '/settings')?.body).toEqual({ values: { 'rules.ip.deny_all': true }, forget: ['rules.ip.allow'] });

      answer = { status: 422, body: { message: 'invalid', errors: { 'rules.ip.allow': ['Not a range.'] } } };
      await userEvent.click(within(ip).getByRole('checkbox', { name: 'Deny every address not allowed' }));
      await userEvent.click(within(ip).getByRole('button', { name: 'Save options' }));
      expect(await within(ip).findByText('Some settings were not saved. Check the fields marked below.')).toBeInTheDocument();
      expect(within(ip).getByText('Not a range.')).toBeInTheDocument();

      answer = { status: 500, body: { message: 'Server Error' } };
      await userEvent.click(within(ip).getByRole('button', { name: 'Save options' }));
      expect(await within(ip).findByText('Something went wrong: Server Error')).toBeInTheDocument();
    });
  });

  describe('a component', () => {
    it('is built from the form, checked as the server checks it, and starts switched off', async () => {
      const built: PipelineComponent = { ...adminArea, id: 8, stage: 'component:8', name: 'Scanners', enabled: false };
      const { fetcher, calls } = api({ 'POST /shieldon/api/components': { status: 201, body: { data: built } } });
      await renderPanel('/components', fetcher);

      await userEvent.click(await screen.findByRole('button', { name: 'Build a component' }));
      const form = screen.getByRole('form', { name: 'Build a component' });
      expect(screen.queryByRole('button', { name: 'Build a component' })).toBeNull();

      await userEvent.click(within(form).getByRole('button', { name: 'Build component' }));
      expect(within(form).getByRole('alert')).toHaveTextContent('The component was not saved.');
      expect(within(form).getByRole('textbox', { name: 'Name' })).toHaveAccessibleDescription(
        'Shown on this page and in the logs as the reason. Fill this in.',
      );
      expect(within(form).getByRole('textbox', { name: 'Value' })).toHaveAccessibleDescription(
        'Starts with "/", as the app sees it (no "/" at the end). Matches whole segments: /webhooks matches /webhooks/github, not /webhooksevil. Letter case counts. Fill this in.',
      );

      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Compares' }), 'equals');
      expect(within(form).getByRole('textbox', { name: 'Value' })).toHaveAccessibleDescription(
        'Starts with "/", as the app sees it; a "/" at the end of the request is ignored. Letter case counts. Fill this in.',
      );
      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Compares' }), 'glob');
      expect(within(form).getByRole('textbox', { name: 'Value' })).toHaveAccessibleDescription(
        'Starts with "/"; "*" stands for any run of characters, at most 8 of them. Fill this in.',
      );
      await fill(within(form).getByRole('textbox', { name: 'Name' }), 'Scanners');
      await fill(within(form).getByRole('textbox', { name: 'What it is for (optional)' }), 'Bad bots.');
      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Then' }), 'challenge');
      expect(within(form).getByRole('combobox', { name: 'Then' })).toHaveAccessibleDescription(
        'The visitor must pass a CAPTCHA; failing it bans them for a while.',
      );
      await userEvent.click(within(form).getByRole('radio', { name: 'Any condition is met' }));

      // A header: its name, then whether it is sent.
      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Reads' }), 'header');
      await fill(within(form).getByRole('textbox', { name: 'Header name' }), 'X Bad');
      expect(within(form).queryByRole('textbox', { name: 'Value' })).toBeNull();
      await userEvent.click(within(form).getByRole('button', { name: 'Build component' }));
      expect(within(form).getByText('Letters, digits and "-", up to 64.')).toBeInTheDocument();
      await userEvent.clear(within(form).getByRole('textbox', { name: 'Header name' }));
      await fill(within(form).getByRole('textbox', { name: 'Header name' }), 'X-Scanner');
      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Compares' }), 'contains');
      await fill(within(form).getByRole('textbox', { name: 'Value' }), 'sqlmap');
      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Compares' }), 'present');
      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Compares' }), 'contains');
      await fill(within(form).getByRole('textbox', { name: 'Value' }), 'sqlmap');

      // A second and a third condition: the limit is three.
      await userEvent.click(within(form).getByRole('button', { name: 'Add a condition' }));
      await userEvent.click(within(form).getByRole('button', { name: 'Add a condition' }));
      expect(within(form).getByRole('button', { name: 'Add a condition' })).toBeDisabled();
      await userEvent.click(within(form).getByRole('button', { name: 'Remove condition 3' }));

      const second = within(form).getByRole('group', { name: 'Condition 2' });
      await userEvent.selectOptions(within(second).getByRole('combobox', { name: 'Reads' }), 'method');
      expect(within(second).getByRole('combobox', { name: 'Value' })).toHaveValue('POST');
      expect(within(second).getByRole('combobox', { name: 'Value' })).toHaveAccessibleDescription('GET also matches HEAD.');
      await userEvent.selectOptions(within(second).getByRole('combobox', { name: 'Value' }), 'PUT');
      await userEvent.click(within(second).getByRole('checkbox', { name: 'Matches when this is not so' }));

      await userEvent.click(within(form).getByRole('button', { name: 'Build component' }));

      expect(await screen.findByText('Scanners is built, switched off. Try a request below, then switch it on and save the order.')).toBeInTheDocument();
      expect(last(calls, 'POST', '/components')?.body).toEqual({
        name: 'Scanners',
        description: 'Bad bots.',
        match: 'any',
        action: 'challenge',
        conditions: [
          { field: 'header', operator: 'contains', value: 'sqlmap', header: 'X-Scanner', negate: false },
          { field: 'method', operator: 'equals', value: 'PUT', header: null, negate: true },
        ],
      });
      expect(screen.queryByRole('form', { name: 'Build a component' })).toBeNull();
      expect(calls.filter((call) => call.method === 'GET' && call.url.pathname === '/shieldon/api/components')).toHaveLength(2);
    });

    it('shows what the server refused, field by field, and any other failure', async () => {
      let answer: { status?: number; body?: unknown } = {
        status: 422,
        body: {
          message: 'invalid',
          errors: {
            'conditions.0.value': ['"10.0.0.0/33" is not a valid range.'],
            'conditions.0.operator': ['No.'],
            description: ['Too long.'],
            conditions: ['Too many.'],
          },
        },
      };
      let offline = false;
      const { fetcher } = api({
        'POST /shieldon/api/components': () => {
          if (offline) {
            throw new TypeError('Failed to fetch');
          }

          return answer;
        },
      });
      await renderPanel('/components', fetcher);

      await userEvent.click(await screen.findByRole('button', { name: 'Build a component' }));
      const form = screen.getByRole('form', { name: 'Build a component' });
      await fill(within(form).getByRole('textbox', { name: 'Name' }), 'Office');
      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Reads' }), 'ip');
      expect(within(form).getByRole('textbox', { name: 'Value' })).toHaveAccessibleDescription(
        'An address or a range, such as 203.0.113.0/24 or 2001:db8::/32.',
      );
      await fill(within(form).getByRole('textbox', { name: 'Value' }), '10.0.0.0/33');
      await userEvent.click(within(form).getByRole('button', { name: 'Build component' }));

      expect(await within(form).findByText('"10.0.0.0/33" is not a valid range.')).toBeInTheDocument();
      expect(within(form).getByText('No.')).toBeInTheDocument();
      expect(within(form).getByRole('textbox', { name: 'What it is for (optional)' })).toHaveAccessibleDescription('Too long.');
      expect(within(form).getByText('Too many.')).toBeInTheDocument();

      answer = { status: 500, body: { message: 'Server Error' } };
      await userEvent.click(within(form).getByRole('button', { name: 'Build component' }));
      expect(await within(form).findByText('Something went wrong: Server Error')).toBeInTheDocument();

      offline = true;
      await userEvent.click(within(form).getByRole('button', { name: 'Build component' }));
      expect(await within(form).findByText('Something went wrong: Failed to fetch')).toBeInTheDocument();

      await userEvent.click(within(form).getByRole('button', { name: 'Cancel' }));
      expect(screen.queryByRole('form', { name: 'Build a component' })).toBeNull();
    });

    it('is changed in the same form, and refused when the order would break', async () => {
      let refuse = true;
      let stale = false;
      const { fetcher, calls } = api({
        'PUT /shieldon/api/components/7': () =>
          stale
            ? { status: 409, body: { message: 'stale', stale: true } }
            : refuse
            ? {
                status: 422,
                body: {
                  message: 'refused',
                  errors: { order: ['refused'] },
                  findings: [{ problem: 'allow_after_filter', severity: 'error', stage: 'component:7', other: 'frequency' }],
                },
              }
            : { body: { data: { ...adminArea, action: 'allow' } } },
      });
      await renderPanel('/components', fetcher);

      await userEvent.click(within(await card('Admin area')).getByRole('button', { name: 'Edit' }));
      const form = screen.getByRole('form', { name: 'Change Admin area' });
      expect(within(form).getByRole('textbox', { name: 'Name' })).toHaveValue('Admin area');
      expect(within(form).getAllByRole('group', { name: /Condition/ })).toHaveLength(3);
      expect(within(form).getByRole('textbox', { name: 'Header name' })).toHaveValue('X-Office');

      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Then' }), 'allow');
      await userEvent.click(within(form).getByRole('button', { name: 'Save component' }));
      expect(await within(form).findByText(/This change was refused: this component is switched on/)).toBeInTheDocument();
      expect(within(form).getByText(/Admin area can let a request through, but runs below the filter Request frequency/)).toBeInTheDocument();
      expect(within(form).queryByText('refused')).toBeNull();

      stale = true;
      await userEvent.click(within(form).getByRole('button', { name: 'Save component' }));
      expect(
        await within(form).findByText('Someone else changed the pipeline meanwhile. It has been reloaded with your changes kept: check them and save again.'),
      ).toBeInTheDocument();
      expect(within(form).queryByText(/Admin area can let a request through/)).toBeNull();

      stale = false;
      refuse = false;
      await userEvent.click(within(form).getByRole('button', { name: 'Save component' }));
      expect(await screen.findByText('Admin area is saved.')).toBeInTheDocument();
      expect(last(calls, 'PUT', '/components/7')?.body).toMatchObject({ action: 'allow', name: 'Admin area', version: 'v1' });
    });

    it('is deleted once confirmed', async () => {
      let fail = true;
      let stale = false;
      const { fetcher, calls } = api({
        'DELETE /shieldon/api/components/7': () =>
          stale
            ? { status: 409, body: { message: 'Someone else changed the pipeline meanwhile. Reload it and try again.', stale: true } }
            : fail
              ? { status: 500, body: { message: 'Server Error' } }
              : { status: 204 },
      });
      await renderPanel('/components', fetcher);

      const admin = await card('Admin area');
      await userEvent.click(within(admin).getByRole('button', { name: 'Delete' }));
      expect(within(admin).getByRole('group', { name: 'Delete Admin area' })).toHaveTextContent('Delete Admin area? Requests it matches are no longer stopped by it.');
      await userEvent.click(within(admin).getByRole('button', { name: 'Cancel' }));
      expect(calls.some((call) => call.method === 'DELETE')).toBe(false);

      await userEvent.click(within(admin).getByRole('button', { name: 'Delete' }));
      await userEvent.click(within(admin).getByRole('button', { name: 'Confirm' }));
      expect(await within(admin).findByText('Something went wrong: Server Error')).toBeInTheDocument();

      // Changed by someone else meanwhile: loaded again.
      stale = true;
      const loads = calls.filter((call) => call.method === 'GET' && call.url.pathname === '/shieldon/api/components').length;
      await userEvent.click(within(admin).getByRole('button', { name: 'Confirm' }));
      await waitFor(() => {
        expect(calls.filter((call) => call.method === 'GET' && call.url.pathname === '/shieldon/api/components')).toHaveLength(loads + 1);
      });

      stale = false;
      fail = false;
      // The confirmation stays open over the reload.
      await userEvent.click(within(await card('Admin area')).getByRole('button', { name: 'Confirm' }));
      expect(await screen.findByText('Admin area is deleted.')).toBeInTheDocument();
      expect(last(calls, 'DELETE', '/components/7')?.body).toEqual({ version: 'v1' });
    });

    it('cannot be built past the most a site may have', async () => {
      const { fetcher } = api({}, pipeline({ conditions: { ...RULES, limits: { ...RULES.limits, components: 1 } } }));
      await renderPanel('/components', fetcher);

      await card('IP addresses');
      expect(screen.queryByRole('button', { name: 'Build a component' })).toBeNull();
    });
  });

  describe('trying a request', () => {
    it('says which stage decides it, and which were skipped', async () => {
      const { fetcher, calls } = api({
        'POST /shieldon/api/components/trial': {
          body: {
            verdict: { action: 'deny', reason: 'custom_rule', detail: 'Admin area', ban: null },
            stage: 'component:7',
            skipped: ['rule_list'],
            steps: [
              { stage: 'ip', outcome: 'passed', action: null, reason: null, detail: null },
              { stage: 'rule_list', outcome: 'skipped', action: null, reason: null, detail: null },
              { stage: 'component:7', outcome: 'decided', action: 'deny', reason: 'custom_rule', detail: 'Admin area' },
              { stage: 'frequency', outcome: 'off', action: null, reason: null, detail: null },
            ],
          },
        },
      });
      await renderPanel('/components', fetcher);

      const form = await screen.findByRole('form', { name: 'Try a request' });
      await fill(within(form).getByRole('textbox', { name: 'IP address' }), ' 203.0.113.9 ');
      await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Method' }), 'POST');
      await userEvent.clear(within(form).getByRole('textbox', { name: 'Path' }));
      await fill(within(form).getByRole('textbox', { name: 'Path' }), '/admin/users');
      await fill(within(form).getByRole('textbox', { name: 'User agent' }), 'curl/8.0');
      await fill(within(form).getByRole('textbox', { name: 'Headers' }), 'Accept: text/html\nno colon here\nX-Test:  yes ');
      // No order is being edited: there is nothing else to try.
      expect(within(form).queryByRole('checkbox')).toBeNull();
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));

      expect(await screen.findByText('Denied by Admin area: Custom rule.')).toBeInTheDocument();
      expect(screen.getByText('Skipped, as they count, store or look up: Stored rules. They could still decide this request.')).toBeInTheDocument();
      expect(screen.queryByText(/would also ban/)).toBeNull();
      const steps = screen.getByRole('list', { name: 'Each component, in order' });
      expect(within(steps).getAllByRole('listitem').map((item) => item.textContent)).toEqual([
        '1IP addressesPassed',
        '2Stored rulesSkipped',
        '3Admin areaDecided',
        '4Request frequencyOff',
      ]);
      expect(last(calls, 'POST', '/components/trial')?.body).toEqual({
        ip: '203.0.113.9',
        method: 'POST',
        path: '/admin/users',
        user_agent: 'curl/8.0',
        headers: { Accept: 'text/html', 'X-Test': 'yes' },
      });
    });

    it('tries the order being edited unless told not to, and says when every stage lets it through', async () => {
      const { fetcher, calls } = api({
        'POST /shieldon/api/components/trial': {
          body: { verdict: { action: 'allow', reason: null, detail: null, ban: null }, stage: null, skipped: [], steps: [] },
        },
      });
      await renderPanel('/components', fetcher);

      await userEvent.click(within(await card('Request frequency')).getByRole('checkbox', { name: 'Run Request frequency' }));
      const form = screen.getByRole('form', { name: 'Try a request' });
      await fill(within(form).getByRole('textbox', { name: 'IP address' }), '192.0.2.1');
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));

      expect(await screen.findByText('Every component that ran lets this request through.')).toBeInTheDocument();
      expect(last(calls, 'POST', '/components/trial')?.body).toMatchObject({
        order: ['ip', 'rule_list', 'component:7', 'App\\Firewall\\GeoRule', 'frequency'],
        disabled: [],
      });

      await userEvent.click(within(form).getByRole('checkbox', { name: 'Try the order being edited' }));
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));
      await waitFor(() => {
        expect(last(calls, 'POST', '/components/trial')?.body).not.toHaveProperty('order');
      });
    });

    it('says the ban the deciding stage would ask for, which the trial does not store', async () => {
      let ban: { seconds: number | null; after: number; within: number | null } = { seconds: 86400, after: 1, within: null };
      const { fetcher } = api({
        'POST /shieldon/api/components/trial': () => ({
          body: { verdict: { action: 'deny', reason: 'honeypot', detail: '/api/v2/x/y', ban }, stage: 'honeypot', skipped: [], steps: [] },
        }),
      });
      await renderPanel('/components', fetcher);

      const form = await screen.findByRole('form', { name: 'Try a request' });
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));
      expect(await screen.findByText('It would also ban the address for 86400 seconds; the trial stores no ban.')).toBeInTheDocument();

      ban = { seconds: null, after: 1, within: null };
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));
      expect(await screen.findByText('It would also ban the address for good; the trial stores no ban.')).toBeInTheDocument();
    });

    it('says when a ban needs several such requests first', async () => {
      let ban: { seconds: number | null; after: number; within: number | null } = { seconds: 86400, after: 3, within: 600 };
      const { fetcher } = api({
        'POST /shieldon/api/components/trial': () => ({
          body: { verdict: { action: 'deny', reason: 'scan_probe', detail: '/.env', ban }, stage: 'probes', skipped: [], steps: [] },
        }),
      });
      await renderPanel('/components', fetcher);

      const form = await screen.findByRole('form', { name: 'Try a request' });
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));
      expect(
        await screen.findByText('Once the address has made 3 such requests within 600 seconds, it would also be banned for 86400 seconds; the trial stores no ban.'),
      ).toBeInTheDocument();
      expect(screen.getByText('Denied by probes: Probed a path scanners try.')).toBeInTheDocument();

      ban = { seconds: null, after: 3, within: 600 };
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));
      expect(
        await screen.findByText('Once the address has made 3 such requests within 600 seconds, it would also be banned for good; the trial stores no ban.'),
      ).toBeInTheDocument();
    });

    it('words a ban at once when no window comes with it', () => {
      const i18n = createI18n('en');

      expect(banText({ seconds: 60, after: 1, within: null }, i18n)).toBe('It would also ban the address for 60 seconds; the trial stores no ban.');
      expect(banText({ seconds: null, after: 4, within: null }, i18n)).toBe('It would also ban the address for good; the trial stores no ban.');
    });

    it('says a decision without a reason, a request it refused and any other failure', async () => {
      let answer: { status?: number; body?: unknown } = {
        body: { verdict: { action: 'deny', reason: null, detail: null, ban: null }, stage: 'App\\Firewall\\GeoRule', skipped: [], steps: [] },
      };
      const { fetcher } = api({ 'POST /shieldon/api/components/trial': () => answer });
      await renderPanel('/components', fetcher);

      const form = await screen.findByRole('form', { name: 'Try a request' });
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));
      expect(await screen.findByText('Denied by GeoRule: —.')).toBeInTheDocument();

      answer = { status: 422, body: { message: 'invalid', errors: { ip: ['The ip field is required.'], headers: ['Bad header.'] } } };
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));
      expect(await screen.findByText('Check the fields marked above.')).toBeInTheDocument();
      expect(within(form).getByRole('textbox', { name: 'IP address' })).toHaveAccessibleDescription(/The ip field is required\./);
      expect(within(form).getByRole('textbox', { name: 'Headers' })).toHaveAccessibleDescription(/Bad header\./);

      answer = { status: 500, body: { message: 'Server Error' } };
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));
      expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();
      expect(within(form).getByRole('textbox', { name: 'IP address' })).not.toHaveAttribute('aria-invalid', 'true');

      // A reason a newer server gives is shown as it is.
      answer = { body: { verdict: { action: 'challenge', reason: 'brand_new', detail: null, ban: null }, stage: 'ip', skipped: [], steps: [] } };
      await userEvent.click(within(form).getByRole('button', { name: 'Try it' }));
      expect(await screen.findByText('Challenged by IP addresses: brand_new.')).toBeInTheDocument();
    });

    it('says when the request could not be sent', async () => {
      const { fetcher } = api({
        'POST /shieldon/api/components/trial': () => {
          throw new TypeError('Failed to fetch');
        },
      });
      await renderPanel('/components', fetcher);

      await userEvent.click(within(await screen.findByRole('form', { name: 'Try a request' })).getByRole('button', { name: 'Try it' }));
      expect(await screen.findByText('Something went wrong: Failed to fetch')).toBeInTheDocument();
    });
  });
});

describe('what was saved over the configuration', () => {
  it('marks the switches set here, and puts everything back to the configuration once confirmed', async () => {
    let fail = true;
    const { fetcher, calls } = api(
      {
        'DELETE /shieldon/api/components/pipeline': () => (fail ? { status: 500, body: { message: 'Server Error' } } : { body: pipeline() }),
      },
      pipeline({ stored: true, overrides: { enabled: [], disabled: ['frequency'] } }),
    );
    await renderPanel('/components', fetcher);

    expect(within(await card('Request frequency')).getByText('Set here')).toBeInTheDocument();
    expect(within(await card('IP addresses')).queryByText('Set here')).toBeNull();

    await userEvent.click(screen.getByRole('button', { name: 'Back to the configuration' }));
    expect(screen.getByText('Forget the order and the switches saved here? config/shieldon.php decides them again from the next request.')).toBeInTheDocument();
    expect(screen.queryByText(/It also switches off/)).toBeNull();
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(calls.some((call) => call.method === 'DELETE')).toBe(false);

    await userEvent.click(screen.getByRole('button', { name: 'Back to the configuration' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();

    fail = false;
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('The pipeline follows config/shieldon.php again, from the next request.')).toBeInTheDocument();
    expect(last(calls, 'DELETE', '/components/pipeline')?.body).toEqual({ version: 'v1' });
    expect(screen.getByText('The order is the one in config/shieldon.php until you save one here.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Back to the configuration' })).toBeNull();
    expect(screen.queryByText('Set here')).toBeNull();
  });

  it('says how many components built here a reset switches off', async () => {
    const { fetcher } = api({}, pipeline({ stored: true, overrides: { enabled: ['component:7', 'rdns'], disabled: [] } }));
    await renderPanel('/components', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Back to the configuration' }));
    expect(screen.getByText(/It also switches off the components built here that are on: 1\./)).toBeInTheDocument();
  });

  it('reloads the pipeline when someone else changed it meanwhile', async () => {
    let data = pipeline({ stored: true });
    const stale = { status: 409, body: { message: 'Someone else changed the pipeline meanwhile. Reload it and try again.', stale: true } };
    const { fetcher, calls } = api({
      'GET /shieldon/api/components': () => ({ body: data }),
      'PUT /shieldon/api/components/pipeline': stale,
      'DELETE /shieldon/api/components/pipeline': stale,
    });
    await renderPanel('/components', fetcher);

    await userEvent.click(within(await card('IP addresses')).getByRole('button', { name: 'Move IP addresses down' }));
    data = pipeline({ stored: true, version: 'v2' });
    await userEvent.click(screen.getByRole('button', { name: 'Save order' }));

    const text = 'Someone else changed the pipeline meanwhile. It has been reloaded with your changes kept: check them and save again.';
    expect(await screen.findByText(text)).toBeInTheDocument();
    await waitFor(() => {
      expect(calls.filter((call) => call.method === 'GET' && call.url.pathname === '/shieldon/api/components')).toHaveLength(2);
    });
    // The edit is kept, and is sent with the new version.
    await userEvent.click(screen.getByRole('button', { name: 'Save order' }));
    await waitFor(() => {
      expect(last(calls, 'PUT', '/components/pipeline')?.body).toMatchObject({ version: 'v2' });
    });

    await userEvent.click(screen.getByRole('button', { name: 'Undo changes' }));
    await userEvent.click(screen.getByRole('button', { name: 'Back to the configuration' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    await waitFor(() => {
      expect(calls.filter((call) => call.method === 'GET' && call.url.pathname === '/shieldon/api/components').length).toBeGreaterThanOrEqual(3);
    });
    expect(screen.getByText(text)).toBeInTheDocument();
  });

  it('hides the marks while the order is being edited, and the way back from a Viewer', async () => {
    const stored = pipeline({ stored: true, overrides: { enabled: [], disabled: ['frequency'] } });
    const { fetcher } = api({ 'GET /shieldon/api/auth/session': { body: viewer() } }, stored);
    await renderPanel('/components', fetcher);

    expect(within(await card('Request frequency')).getByText('Set here')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Back to the configuration' })).toBeNull();
  });

  it('drops the mark from a stage while the order is being edited', async () => {
    const { fetcher } = api({}, pipeline({ stored: true, overrides: { enabled: [], disabled: ['frequency'] } }));
    await renderPanel('/components', fetcher);

    await userEvent.click(within(await card('IP addresses')).getByRole('button', { name: 'Move IP addresses down' }));
    expect(within(await card('Request frequency')).queryByText('Set here')).toBeNull();
  });
});

describe('a stored component that does not fit', () => {
  const broken = pipeline({
    broken: [
      { id: 50, stage: 'component:50', message: 'Component 50 in the components table does not fit: Choose how the condition compares.', enabled: true },
      { id: 51, stage: 'component:51', message: 'Component 51 in the components table does not fit: A component needs 1 to 20 conditions.', enabled: false },
    ],
  });

  it('is shown with what is wrong, and deleted once confirmed', async () => {
    let fail = true;
    let data = broken;
    const { fetcher, calls } = api({
      'GET /shieldon/api/components': () => ({ body: data }),
      'DELETE /shieldon/api/components/50': () => {
        if (fail) {
          return { status: 500, body: { message: 'Server Error' } };
        }

        data = pipeline({ broken: broken.broken.slice(1) });
        return { status: 204 };
      },
    });
    await renderPanel('/components', fetcher);

    expect(await screen.findByText('component:50 is stored but does not fit, and it is switched on: every request fails until it is deleted.')).toBeInTheDocument();
    expect(screen.getByText('component:51 is stored but does not fit. It is switched off, so it does not run; delete it.')).toBeInTheDocument();
    expect(screen.getByText(/Choose how the condition compares\./)).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Delete component:50' }));
    expect(screen.getByText('Delete component:50? It cannot be repaired here.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(calls.some((call) => call.method === 'DELETE')).toBe(false);

    await userEvent.click(screen.getByRole('button', { name: 'Delete component:50' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();

    fail = false;
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('component:50 is deleted.')).toBeInTheDocument();
    expect(screen.queryByText(/component:50 is stored/)).toBeNull();
  });

  it('cannot be deleted by someone without components:delete', async () => {
    const { fetcher } = api({ 'GET /shieldon/api/auth/session': { body: viewer() } }, broken);
    await renderPanel('/components', fetcher);

    expect(await screen.findByText(/component:50 is stored but does not fit/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Delete component:50' })).toBeNull();
  });
});

describe('the order being edited', () => {
  it('takes in a component built meanwhile, and leaves out one that is gone', async () => {
    const built = stage('component:8', { name: 'Scanners', kind: 'custom', source: 'panel', class: null, component: 8, enabled: false });
    let data = pipeline();
    const { fetcher, calls } = api({
      'GET /shieldon/api/components': () => ({ body: data }),
      'POST /shieldon/api/components': () => {
        const stages = data.stages.filter((one) => one.id !== 'App\\Firewall\\GeoRule');
        stages.splice(3, 0, built);
        // Another, built elsewhere meanwhile, saved first.
        stages.unshift(stage('component:9', { name: 'Elsewhere', kind: 'custom', source: 'panel', class: null, component: 9, enabled: false }));
        data = pipeline({ stages, components: [adminArea, { ...adminArea, id: 8, stage: 'component:8', name: 'Scanners', enabled: false }] });
        return { status: 201, body: { data: data.components[1] } };
      },
    });
    await renderPanel('/components', fetcher);

    await userEvent.click(within(await card('IP addresses')).getByRole('button', { name: 'Move IP addresses down' }));
    await userEvent.click(screen.getByRole('button', { name: 'Build a component' }));
    const form = screen.getByRole('form', { name: 'Build a component' });
    await fill(within(form).getByRole('textbox', { name: 'Name' }), 'Scanners');
    await fill(within(form).getByRole('textbox', { name: 'Value' }), '/wp-admin');
    await userEvent.click(within(form).getByRole('button', { name: 'Build component' }));

    expect(await card('Scanners')).toBeInTheDocument();
    await waitFor(() => {
      expect(last(calls, 'POST', '/components/pipeline/check')?.body).toEqual({
        order: ['component:9', 'rule_list', 'ip', 'component:7', 'component:8', 'frequency'],
        disabled: ['component:9', 'component:8', 'frequency'],
      });
    });
    expect(screen.getByRole('button', { name: 'Save order' })).toBeEnabled();
  });

  it('sums up warnings alone over the pipeline, and still lets the order be saved', async () => {
    const { fetcher } = api({
      'POST /shieldon/api/components/pipeline/check': {
        body: { findings: [{ problem: 'nothing_enabled', severity: 'warning', stage: null, other: null }] },
      },
    });
    await renderPanel('/components', fetcher);

    await userEvent.click(within(await card('IP addresses')).getByRole('button', { name: 'Move IP addresses down' }));
    const summary = await screen.findByText('The order check found 0 error(s) and 1 warning(s).');
    expect(summary).toHaveClass('text-warn');
    expect(within(tabs()).getByText('the order has warnings')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Save order' })).toBeEnabled();
  });

  it('says why the server could not check it or save it', async () => {
    const { fetcher } = api({
      'POST /shieldon/api/components/pipeline/check': {
        status: 422,
        body: { message: 'invalid', errors: { order: ['The order must name every stage of the pipeline once.'] } },
      },
      'PUT /shieldon/api/components/pipeline': { status: 422, body: { message: 'Not now.', errors: {} } },
    });
    await renderPanel('/components', fetcher);

    await userEvent.click(within(await card('IP addresses')).getByRole('button', { name: 'Move IP addresses down' }));
    expect(await screen.findByText('The order must name every stage of the pipeline once.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('link', { name: 'See them under About' }));
    // Said on both tabs: in the summary over the pipeline, and in the order check.
    expect(screen.getAllByText('The order must name every stage of the pipeline once.')).toHaveLength(2);
    await userEvent.click(within(tabs()).getByRole('link', { name: 'Rule components' }));

    await userEvent.click(screen.getByRole('button', { name: 'Save order' }));
    expect(await screen.findByText('Not now.')).toBeInTheDocument();
  });

  it('says the same move again when it is made again', async () => {
    const { fetcher } = api();
    await renderPanel('/components', fetcher);

    const ip = await card('IP addresses');
    const region = document.querySelector('p[aria-live="polite"].sr-only') as HTMLElement;
    await userEvent.click(within(ip).getByRole('button', { name: 'Move IP addresses down' }));
    const first = region.textContent;
    await userEvent.click(screen.getByRole('button', { name: 'Undo changes' }));
    await userEvent.click(within(await card('IP addresses')).getByRole('button', { name: 'Move IP addresses down' }));

    expect(first.trim()).toBe('IP addresses moved to position 2 of 5.');
    // The same words, told apart so a screen reader reads them again.
    expect(region.textContent).not.toBe(first);
    expect(region.textContent.trim()).toBe(first.trim());
  });
});

describe('the component form\'s checks', () => {
  const i18n = createI18n('en');
  const input = (conditions = [blankCondition()], overrides = {}) => ({
    name: 'A',
    description: '',
    match: 'all' as const,
    action: 'deny' as const,
    conditions,
    ...overrides,
  });

  it('holds a component to the limits the server holds it to', () => {
    const value = (field: 'path' | 'ip' | 'user_agent', text: string, operator: 'prefix' | 'glob' | 'in_range' | 'contains' = 'prefix') =>
      validateComponent(input([{ ...blankCondition(), field, operator, value: text }]), RULES, i18n)['conditions.0.value'];

    expect(validateComponent(input(), RULES, i18n)).toEqual({ 'conditions.0.value': 'Fill this in.' });
    expect(validateComponent(input([], { name: 'a'.repeat(101) }), RULES, i18n)).toEqual({
      name: 'Up to 100 characters, on one line.',
      conditions: 'Add at least one condition.',
    });
    expect(validateComponent(input([], { name: 'a\nb', description: 'd'.repeat(501) }), RULES, i18n)).toMatchObject({
      name: 'Up to 100 characters, on one line.',
      description: 'Up to 500 characters, without control characters.',
    });
    expect(value('path', '/a')).toBeUndefined();
    expect(value('path', '/')).toBeUndefined();
    expect(value('path', '/admin/')).toBe('Write the path as the app sees it: no %-escapes, no “//”, “.” or “..”, and no “/” at the end.');
    expect(value('path', '//admin')).toBe('Write the path as the app sees it: no %-escapes, no “//”, “.” or “..”, and no “/” at the end.');
    expect(value('path', '/x/../admin')).toBe('Write the path as the app sees it: no %-escapes, no “//”, “.” or “..”, and no “/” at the end.');
    expect(value('path', '/%61dmin')).toBe('Write the path as the app sees it: no %-escapes, no “//”, “.” or “..”, and no “/” at the end.');
    expect(value('path', '/100%')).toBeUndefined();
    expect(value('path', 'admin')).toBe('A path starts with "/".');
    expect(value('path', `/${'*a'.repeat(9)}`, 'glob')).toBe('At most 8 "*".');
    expect(value('path', `/${'é'.repeat(300)}`)).toBe('Up to 512 characters, without control characters.');
    expect(value('user_agent', 'bot\u0007', 'contains')).toBe('Up to 512 characters, without control characters.');
    expect(value('ip', '2001:db8::/32', 'in_range')).toBeUndefined();
    expect(value('ip', 'example.com', 'in_range')).toBe('Enter an IP address or a range, such as 203.0.113.0/24.');
    expect(validateComponent(input([{ field: 'header', operator: 'present', value: '', header: null, negate: false }]), RULES, i18n)).toEqual({
      'conditions.0.header': 'Letters, digits and "-", up to 64.',
    });
  });

  it('puts a condition in words', () => {
    expect(describeCondition({ field: 'header', operator: 'present', value: '', header: 'X-Key', negate: false }, i18n)).toBe('Header X-Key is sent');
    expect(describeCondition({ field: 'header', operator: 'equals', value: 'a', header: null, negate: false }, i18n)).toBe('Header  is a');
    expect(describeCondition({ field: 'method', operator: 'equals', value: 'POST', header: null, negate: true }, i18n)).toBe('not: Method is POST');
  });

  it('reads headers as a request shows them', () => {
    expect(parseHeaders('A: 1\n: none\nB:2:3\n\n')).toEqual({ A: '1', B: '2:3' });
  });

  it('names a stage in the panel\'s language, else as it names itself', () => {
    expect(stageName({ ...stage('rdns') }, createI18n('zh_TW'))).toBe('反向 DNS');
    expect(stageName(stage('new_builtin', { name: 'New' }), i18n)).toBe('New');
  });
});

describe('the scanner probes card', () => {
  const probeSettings: Setting[] = [
    setting({
      key: 'probes.disabled_groups',
      type: 'strings',
      choices: ['dotfiles', 'wordpress', 'brand_new'],
      value: ['wordpress'],
      default: [],
      stage: 'probes',
    }),
    setting({ key: 'probes.enabled_groups', type: 'strings', choices: ['php_files'], value: [], default: [], stage: 'probes' }),
    setting({ key: 'probes.ban_cross_site', type: 'bool', value: false, default: false, stage: 'probes' }),
  ];

  const catalogue = {
    enabled: true,
    groups: [
      { name: 'dotfiles', patterns: ['**/.env', '**/.git/'], enabled: true },
      { name: 'wordpress', patterns: ['**/wp-login.php'], enabled: false },
      { name: 'php_files', patterns: ['**/*.php'], enabled: false },
      { name: 'brand_new', patterns: ['/new'], enabled: true },
    ],
    custom: ['/old-admin/'],
    exceptions: [],
  };

  function probesApi(handlers: Handlers = {}) {
    return fakeFetch({
      'GET /shieldon/api/components': {
        body: pipeline({
          stages: [
            stage('ip', { verdicts: ['allow', 'deny'] }),
            stage('probes', { settings: ['probes.disabled_groups', 'probes.enabled_groups', 'probes.ban_cross_site'] }),
            stage('probes', { name: 'App probes', source: 'app', class: 'App\\Probes' }),
          ].map((entry, index) => (index === 2 ? { ...entry, id: 'App\\Probes' } : entry)),
          components: [],
        }),
      },
      'GET /shieldon/api/settings': { body: { settings: [...settings, ...probeSettings] } },
      'GET /shieldon/api/components/probes': { body: catalogue },
      'POST /shieldon/api/components/pipeline/check': { body: { findings: [] } },
      ...handlers,
    });
  }

  it('lists the groups with their patterns and switches, and the switches as options', async () => {
    const { fetcher } = probesApi();
    await renderPanel('/components', fetcher);

    const probes = await card('Scanner probes');
    expect(within(probes).getByText(/whatever the method, when no route of your app answers it/)).toBeInTheDocument();
    expect(within(probes).getByText('Paths it looks for, and a tester')).toBeInTheDocument();
    const groups = await within(probes).findByRole('list', { name: 'Groups of the catalogue' });
    const items = within(groups).getAllByRole('listitem').filter((item) => item.parentElement === groups);
    expect(items.map((item) => item.querySelector('summary')?.textContent)).toEqual([
      'Dotfiles and secrets (.env, .git, .aws…)OnPatterns: 2',
      'WordPress (wp-login.php, xmlrpc.php, wp-admin…)OffPatterns: 1',
      'Any .php, .asp or .jsp URL (for an app that serves none)OffPatterns: 1',
      'brand_newOnPatterns: 1',
    ]);
    expect(within(within(probes).getByRole('list', { name: 'Patterns of Dotfiles and secrets (.env, .git, .aws…)' })).getAllByRole('listitem').map((item) => item.textContent)).toEqual([
      '**/.env',
      '**/.git/',
    ]);
    expect(within(probes).getByText('Your own patterns: 1. Exceptions: 0.')).toBeInTheDocument();
    expect(within(probes).queryByText(/switched off in the pipeline/)).toBeNull();

    // The groups are switched off on the stage's options, with their labels.
    const off = within(probes).getByRole('group', { name: 'Groups switched off' });
    expect(within(off).getByRole('checkbox', { name: 'WordPress (wp-login.php, xmlrpc.php, wp-admin…)' })).toBeChecked();
    expect(within(off).getByRole('checkbox', { name: 'Dotfiles and secrets (.env, .git, .aws…)' })).not.toBeChecked();
    const on = within(probes).getByRole('group', { name: 'Off-by-default groups switched on' });
    expect(within(on).getByRole('checkbox', { name: 'Any .php, .asp or .jsp URL (for an app that serves none)' })).not.toBeChecked();
    expect(within(probes).getByRole('checkbox', { name: 'Ban requests made for other sites' })).not.toBeChecked();

    // Only Shieldon's own stage of that id shows the catalogue.
    expect(within(await card('App probes')).queryByText('Paths it looks for, and a tester')).toBeNull();
  });

  it('says the stage is switched off, and asks again after a failure', async () => {
    let fail = true;
    const { fetcher } = probesApi({
      'GET /shieldon/api/components/probes': () => (fail ? { status: 500, body: { message: 'Server Error' } } : { body: { ...catalogue, enabled: false } }),
    });
    await renderPanel('/components', fetcher);

    const probes = await card('Scanner probes');
    // The query asks once more before it gives up.
    expect(await within(probes).findByRole('alert', {}, { timeout: 3000 })).toHaveTextContent('Server Error');

    fail = false;
    await userEvent.click(within(probes).getByRole('button', { name: 'Try again' }));
    expect(
      await within(probes).findByText('The stage is switched off in the pipeline, so it denies nothing. Switch it on above to use the paths below.'),
    ).toBeInTheDocument();
  });

  it('asks for the catalogue again once the options are saved', async () => {
    const { fetcher, calls } = probesApi({
      'PUT /shieldon/api/settings': { body: { settings: [...settings, ...probeSettings] } },
    });
    await renderPanel('/components', fetcher);

    const probes = await card('Scanner probes');
    await within(probes).findByRole('list', { name: 'Groups of the catalogue' });
    const asked = calls.filter((call) => call.url.pathname === '/shieldon/api/components/probes').length;
    await userEvent.click(within(probes).getByRole('checkbox', { name: 'Ban requests made for other sites' }));
    await userEvent.click(within(probes).getByRole('button', { name: 'Save options' }));

    await waitFor(() => {
      expect(calls.filter((call) => call.url.pathname === '/shieldon/api/components/probes').length).toBe(asked + 1);
    });
  });

  it('tests a path: a probe, an exception, a route, nothing, a refused path and a failure', async () => {
    let answer: { status?: number; body?: unknown } = {
      body: { path: '/.env', match: { group: 'dotfiles', pattern: '**/.env' }, exception: null, route: null, lookup: false, probe: true, enabled: true },
    };
    const { fetcher, calls } = probesApi({ 'POST /shieldon/api/components/probes/test': () => answer });
    await renderPanel('/components', fetcher);

    const probes = await card('Scanner probes');
    const form = within(probes).getByRole('form', { name: 'Test a path' });
    const path = within(form).getByRole('textbox', { name: 'Path' });
    expect(path).toHaveValue('/.env');
    await userEvent.clear(path);
    await fill(path, ' /%2eenv ');
    await userEvent.selectOptions(within(form).getByRole('combobox', { name: 'Method' }), 'POST');
    await userEvent.click(within(form).getByRole('button', { name: 'Test' }));

    expect(await within(form).findByText('/.env is a probe: Dotfiles and secrets (.env, .git, .aws…) lists it (**/.env). A request for it is denied.')).toBeInTheDocument();
    expect(last(calls, 'POST', '/components/probes/test')?.body).toEqual({ path: '/%2eenv', method: 'POST' });

    answer = { body: { path: '/wp-content/x', match: { group: 'wordpress', pattern: '**/wp-content/' }, exception: '/wp-content/', route: null, lookup: false, probe: false, enabled: true } };
    await userEvent.click(within(form).getByRole('button', { name: 'Test' }));
    expect(await within(form).findByText('/wp-content/x passes: the exception /wp-content/ covers it.')).toBeInTheDocument();

    answer = { body: { path: '/info.php', match: { group: 'server_info', pattern: '**/info.php' }, exception: null, route: 'info', lookup: false, probe: false, enabled: true } };
    await userEvent.click(within(form).getByRole('button', { name: 'Test' }));
    expect(await within(form).findByText('/info.php passes: your app answers it (info), and a route always wins.')).toBeInTheDocument();

    answer = { body: { path: '/backup', match: { group: 'backups', pattern: '/backup/' }, exception: null, route: '/{slug}', lookup: true, probe: false, enabled: true } };
    await userEvent.click(within(form).getByRole('button', { name: 'Test' }));
    expect(await within(form).findByText('/backup passes while your route /{slug} serves it; if that route answers 404, the request is denied as a probe.')).toBeInTheDocument();

    answer = { body: { path: '/about', match: null, exception: null, route: null, lookup: false, probe: false, enabled: true } };
    await userEvent.click(within(form).getByRole('button', { name: 'Test' }));
    expect(await within(form).findByText('/about passes: no pattern in force lists it.')).toBeInTheDocument();

    answer = { body: { path: '/.env', match: { group: 'dotfiles', pattern: '**/.env' }, exception: null, route: null, lookup: false, probe: true, enabled: false } };
    await userEvent.click(within(form).getByRole('button', { name: 'Test' }));
    const off = await within(form).findByText('/.env would be a probe (Dotfiles and secrets (.env, .git, .aws…) lists it: **/.env), but the stage is switched off, so a request for it passes.');
    expect(off.closest('[role]')).toHaveAttribute('role', 'status');

    answer = { status: 422, body: { message: 'invalid', errors: { path: ['The path must start with "/".'] } } };
    await userEvent.click(within(form).getByRole('button', { name: 'Test' }));
    expect(await within(form).findByText('Check the fields marked above.')).toBeInTheDocument();
    expect(path).toHaveAttribute('aria-invalid', 'true');
    expect(path).toHaveAccessibleDescription(/The path must start with "\/"\./);

    answer = { status: 500, body: { message: 'Server Error' } };
    await userEvent.click(within(form).getByRole('button', { name: 'Test' }));
    expect(await within(form).findByText('Something went wrong: Server Error')).toBeInTheDocument();
    expect(path).toHaveAttribute('aria-invalid', 'false');
  });
});
