import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { ApiDocs, McpDocs, OpenApiDocument } from '../src/api/types';
import { listToolsExample } from '../src/components/McpReference';
import { curlExample, sample } from '../src/components/OpenApiView';
import { typeLabel } from '../src/components/SchemaView';
import { account, dashboard, fakeFetch, renderPanel, session, viewer } from './helpers';

const BASE = 'https://waf.example.com/shieldon/api/v1';

/** The committed document, as an install at waf.example.com serves it. */
function committed(): OpenApiDocument {
  const doc = JSON.parse(readFileSync(resolve(process.cwd(), '../../docs/3.x/openapi.json'), 'utf8')) as OpenApiDocument;

  return { ...doc, servers: [{ url: BASE }] };
}

function mcp(overrides: Partial<McpDocs> = {}): McpDocs {
  return {
    status: 'available',
    url: 'https://waf.example.com/shieldon/mcp',
    installed: true,
    transport: 'streamable-http',
    instructions: 'Shieldon is the web application firewall of this site.',
    schemas: true,
    hard_limits: ['reserved', 'never_block', 'something_new'],
    tools: [
      {
        name: 'get_dashboard',
        title: 'Get the dashboard',
        description: 'How much the firewall blocked lately.',
        scopes: ['dashboard:view'],
        writes: false,
        dry_run: false,
        approval: false,
        input_schema: { type: 'object', properties: [] },
      },
      {
        name: 'ban_ip',
        title: 'Ban an IP address',
        description: 'Ban an IP address. Needs rules:create.',
        scopes: ['rules:create'],
        writes: true,
        dry_run: true,
        approval: true,
        input_schema: {
          type: 'object',
          properties: {
            ip: { type: 'string', description: 'The IPv4 or IPv6 address.' },
            seconds: { type: 'integer', minimum: 1, maximum: 31_536_000, description: 'How long the ban lasts; leave it out for good.' },
            dry_run: { type: 'boolean' },
          },
          required: ['ip'],
        },
      },
    ],
    ...overrides,
  };
}

function docs(overrides: Partial<ApiDocs['api']> = {}, agent: McpDocs = mcp()): ApiDocs {
  return { api: { status: 'available', url: BASE, version: '1.0.0', ...overrides }, mcp: agent };
}

function endpoint(method: string, path: string): HTMLElement {
  const code = screen.getAllByText(path, { selector: 'summary code' }).find((element) => element.closest('summary')?.textContent.startsWith(method) === true);

  return code?.closest('details') as HTMLElement;
}

afterEach(() => {
  Reflect.deleteProperty(navigator, 'clipboard');
});

describe('the API docs link', () => {
  it('sits at the top right for an account that may see the API keys', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/dashboard': { body: dashboard },
      'GET /shieldon/api/docs': { body: docs() },
      'GET /shieldon/api/docs/openapi.json': { body: committed() },
    });
    await renderPanel('/', fetcher);

    const link = within(screen.getByRole('banner')).getByRole('link', { name: 'API docs' });
    expect(link).toHaveAttribute('href', '/shieldon/api-docs');

    await userEvent.click(link);

    expect(await screen.findByRole('heading', { level: 1, name: 'API docs' })).toHaveFocus();
    expect(link).toHaveAttribute('aria-current', 'page');
    expect(screen.getByRole('banner')).toHaveTextContent('Shieldon/API docs');
    expect(document.title).toBe('API docs · Shieldon');
  });

  it('is not there for an account without api_keys:view, nor in gate mode', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: viewer() }, 'GET /shieldon/api/dashboard': { body: dashboard } });
    const { unmount } = await renderPanel('/', fetcher);
    expect(screen.queryByRole('link', { name: 'API docs' })).toBeNull();
    unmount();

    const { fetcher: gate } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ mode: 'gate', user: null }) },
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    await renderPanel('/', gate);
    expect(screen.queryByRole('link', { name: 'API docs' })).toBeNull();
  });

  it('says the page is closed to an account without api_keys:view', async () => {
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: viewer() } });
    await renderPanel('/api-docs', fetcher);

    expect(screen.getByRole('alert')).toHaveTextContent('You do not have permission to see this page.');
    expect(calls.some((call) => call.url.pathname.startsWith('/shieldon/api/docs'))).toBe(false);
  });

  it('says why there is nothing to read in gate mode', async () => {
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: session({ mode: 'gate', user: null }) } });
    await renderPanel('/api-docs/mcp', fetcher);

    expect(await screen.findByRole('alert')).toHaveTextContent('In gate mode there are none');
    expect(calls.some((call) => call.url.pathname.startsWith('/shieldon/api/docs'))).toBe(false);
  });
});

describe('the docs\' language', () => {
  it('asks for the docs in the panel\'s language, and again when it changes; the download stays English', async () => {
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs() }, 'GET /shieldon/api/docs/openapi.json': { body: committed() } });
    await renderPanel('/api-docs', fetcher, 'ja');

    expect(await screen.findByRole('heading', { level: 2, name: 'Shieldon REST API' })).toBeInTheDocument();
    const asked = () => calls.filter((call) => call.url.pathname.startsWith('/shieldon/api/docs')).map((call) => `${call.url.pathname}?${call.url.searchParams.toString()}`);
    expect(asked()).toEqual(['/shieldon/api/docs?locale=ja', '/shieldon/api/docs/openapi.json?locale=ja']);
    expect(screen.getByRole('link', { name: 'openapi.json をダウンロード' })).toHaveAttribute('href', '/shieldon/api/docs/openapi.json');

    await userEvent.click(screen.getByRole('button', { name: /^アカウントメニュー/ }));
    await userEvent.click(screen.getByRole('menuitem', { name: /^言語/ }));
    await userEvent.click(screen.getByRole('menuitemradio', { name: '繁體中文' }));

    await waitFor(() => {
      expect(asked()).toContain('/shieldon/api/docs/openapi.json?locale=zh_TW');
    });
    expect(asked()).toContain('/shieldon/api/docs?locale=zh_TW');
  });
});

describe('the REST API tab', () => {
  it('shows the base URL, the download, sign-in, pages, errors and every endpoint by tag', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs() }, 'GET /shieldon/api/docs/openapi.json': { body: committed() } });
    await renderPanel('/api-docs', fetcher);

    expect(await screen.findByRole('heading', { level: 2, name: 'Shieldon REST API' })).toBeInTheDocument();
    const tabs = screen.getByRole('navigation', { name: 'API docs sections' });
    expect(within(tabs).getByRole('link', { name: 'REST API' })).toHaveAttribute('aria-current', 'page');
    expect(screen.getByLabelText('Base URL')).toHaveValue(BASE);
    expect(screen.getByText('Version 1.0.0 · OpenAPI 3.1.0')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Download openapi.json' })).toHaveAttribute('href', '/shieldon/api/docs/openapi.json');
    expect(screen.getByRole('link', { name: 'Download openapi.json' })).toHaveAttribute('download', 'openapi.json');
    // The document's own words, with its `code`.
    expect(screen.getByText('Authorization: Bearer shd_...', { selector: 'code' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Manage API keys' })).toHaveAttribute('href', '/shieldon/api-keys');

    const errors = screen.getByRole('heading', { name: 'Errors' }).closest('section') as HTMLElement;
    expect(within(errors).getByText('approval_required')).toBeInTheDocument();
    expect(within(errors).getByText('Throttled')).toBeInTheDocument();
    const paging = screen.getByRole('heading', { name: 'Pagination' }).closest('section') as HTMLElement;
    expect(within(paging).getByRole('rowheader', { name: 'per_page' }).closest('tr')).toHaveTextContent('min 1 · max 100 · default 25');
    expect(within(paging).getByText('last_page')).toBeInTheDocument();

    const jump = screen.getByRole('navigation', { name: 'Endpoints by tag' });
    expect(within(jump).getByRole('link', { name: 'rules' })).toHaveAttribute('href', '#api-tag-rules');
    expect(document.getElementById('api-tag-rules')).toHaveTextContent('Stored allows and bans.');

    const create = endpoint('POST', '/rules');
    expect(create).not.toHaveAttribute('open');
    expect(within(create).getByText('rules:create', { selector: 'summary span' })).toBeInTheDocument();
    await userEvent.click(within(create).getByText('/rules'));
    expect(create).toHaveAttribute('open');
    expect(within(create).getByText('Request body')).toBeInTheDocument();
    expect(within(create).getAllByText('Required').length).toBeGreaterThan(0);
    expect(within(create).getByText('409')).toBeInTheDocument();
    expect(within(create).getByText(/^The address has a rule already\./)).toBeInTheDocument();
    // A shared answer points to the Errors card rather than spelling the shape out again.
    expect(within(create).getByRole('link', { name: 'Conflict' })).toHaveAttribute('href', '#api-errors');
    expect(document.getElementById('api-errors')).toHaveTextContent('Errors');
    // The document's own examples: the request curl sends, and the answer.
    expect(within(create).getByLabelText('Example (curl)')).toHaveTextContent(
      `curl -X POST '${BASE}/rules' \\ -H 'Authorization: Bearer shd_YOUR_KEY' \\ -H 'Accept: application/json' \\ -H 'Content-Type: application/json' \\ -d '{"ip":"203.0.113.7","type":"deny","seconds":86400}'`,
    );
    expect(JSON.parse(within(create).getByLabelText('Request example').textContent)).toEqual({ ip: '203.0.113.7', type: 'deny', seconds: 86400 });
    const created = within(create).getByLabelText('Response example (201)');
    expect(created.textContent).toContain('\n  "data": {\n    "ip": "203.0.113.7",');
    expect(JSON.parse(created.textContent)).toMatchObject({ data: { type: 'deny', reason: 'manual_ban', expires_at: '2026-12-02T08:30:00+00:00', seconds_left: 86400 } });
    expect(within(create).getByRole('button', { name: 'Copy: Response example (201)' })).toBeInTheDocument();
    // A shared error has no example of its own here, only its link.
    expect(within(create).queryByLabelText('Response example (409)')).toBeNull();
    expect(JSON.parse(within(errors).getByLabelText('Example: Conflict').textContent)).toEqual({ error: { code: 'conflict', message: '203.0.113.7 already has a rule.' } });
    expect(JSON.parse(within(errors).getByLabelText('Example: Invalid').textContent)).toHaveProperty('error.fields.type', ['The selected type is invalid.']);
    expect(within(errors).getAllByRole('button', { name: /^Copy: Example: / })).toHaveLength(6);
    // An endpoint with two kinds of answer shows each, by its summary.
    const remove = endpoint('POST', '/edge/blocklist/remove');
    expect(JSON.parse(within(remove).getByLabelText('Response example (200) · With keep_ban false: the bans lifted.').textContent)).toEqual({
      lifted: ['198.51.100.77'],
      missing: ['192.0.2.15'],
      sync_on_change: true,
    });
    expect(JSON.parse(within(remove).getByLabelText('Response example (200) · With keep_ban true: the addresses kept off the edge.').textContent)).toHaveProperty('kept_off', ['198.51.100.77']);
    expect(JSON.parse(within(endpoint('POST', '/edge/test/{provider}')).getByLabelText('Response example (200) · It could not be read.').textContent)).toHaveProperty('ok', false);

    // A path parameter shared by the path's methods, from the components.
    const show = endpoint('GET', '/rules/{ip}');
    expect(within(show).getByRole('rowheader', { name: /^ip/ }).closest('tr')).toHaveTextContent('path');
    expect(within(show).getByLabelText('Example (curl)')).toHaveTextContent(`curl '${BASE}/rules/203.0.113.7'`);

    // An endpoint any valid key may call.
    expect(within(endpoint('GET', '/key')).getAllByText('Any valid key').length).toBe(2);
    expect(within(endpoint('POST', '/edge/test/{provider}')).getByLabelText('Example (curl)')).toHaveTextContent(`${BASE}/edge/test/cloudflare`);
  });

  it('copies the base URL', async () => {
    const writeText = vi.fn(() => Promise.resolve());
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs() }, 'GET /shieldon/api/docs/openapi.json': { body: committed() } });
    await renderPanel('/api-docs', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Copy: Base URL' }));

    expect(writeText).toHaveBeenCalledWith(BASE);
  });

  it('says when the API is off or not routed', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs({ status: 'disabled' }) }, 'GET /shieldon/api/docs/openapi.json': { body: committed() } });
    const { unmount } = await renderPanel('/api-docs', fetcher);
    expect(await screen.findByText(/turned off by shieldon.api.enabled/)).toBeInTheDocument();
    expect(screen.getByText('Turned off')).toBeInTheDocument();
    unmount();

    const { fetcher: stale } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs({ status: 'not_routed' }) }, 'GET /shieldon/api/docs/openapi.json': { body: committed() } });
    await renderPanel('/api-docs', stale);
    expect(await screen.findByText(/route:cache \(or optimize\) again/)).toBeInTheDocument();
  });

  it('reads a sparse document too', async () => {
    const sparse: OpenApiDocument = {
      openapi: '3.1.0',
      info: { title: 'Sparse', version: '0.1.0', description: 'A `note`.' },
      tags: [{ name: 'things' }, { name: 'empty' }],
      paths: {
        '/things': {
          get: { tags: ['things'], summary: 'List things.', description: 'Every `thing`.', 'x-shieldon-permission': 'things:view', responses: { '200': { description: 'OK.' }, '404': { $ref: '#/components/responses/Missing' } } },
          post: {
            tags: ['things'],
            requestBody: { content: { 'application/json': { schema: { type: 'object', description: 'A new thing.', properties: { name: { type: 'string' }, tree: { $ref: '#/components/schemas/Tree' } } } } } },
            parameters: [{ $ref: '#/components/parameters/Missing' }, { name: 'q', in: 'query' }],
            // Answers without an example: one is made from the schema, or null without one.
            responses: { '200': { description: 'Made.', content: { 'application/json': { schema: { type: 'object', properties: { id: { type: 'integer', minimum: 7 } } } } } }, '202': { description: 'Queued.', content: { 'application/json': {} } }, '203': { description: 'Named.', content: { 'application/json': { examples: { bare: {}, told: { summary: 'Told.', value: { a: 1 } } } } } } },
          },
        },
        '/other': {
          put: { tags: ['other'], summary: 'Under a tag the document does not declare.', requestBody: { content: { 'application/json': {} } } },
          delete: { tags: [], summary: 'Under no tag.' },
          patch: { summary: 'Under none either.' },
        },
      },
      components: {
        responses: { Missing: { description: 'Not there.' }, Teapot: { description: 'Short and stout.', content: { 'application/json': { schema: { type: 'object', properties: { tea: { type: 'boolean' } } } } } } },
        schemas: {
          Tree: { type: 'object', description: 'A tree.', properties: { children: { type: 'array', items: { $ref: '#/components/schemas/Tree' } }, gone: { $ref: '#/components/schemas/Gone' }, any: {} } },
        },
      },
    };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs() }, 'GET /shieldon/api/docs/openapi.json': { body: sparse } });
    await renderPanel('/api-docs', fetcher);

    expect(await screen.findByRole('heading', { level: 2, name: 'Sparse' })).toBeInTheDocument();
    // No server in the document: the install's own URL.
    expect(screen.getByLabelText('Base URL')).toHaveValue(BASE);
    expect(screen.queryByRole('heading', { name: 'empty' })).toBeNull();
    expect(within(screen.getByRole('navigation', { name: 'Endpoints by tag' })).getAllByRole('link').map((link) => link.textContent)).toEqual([
      'things',
      'empty',
      'other',
      'default',
    ]);
    expect(document.getElementById('api-tag-other')).toHaveTextContent('Under a tag the document does not declare.');
    expect(document.getElementById('api-tag-default')).toHaveTextContent('Under no tag.');
    expect(document.getElementById('api-tag-default')).toHaveTextContent('Under none either.');

    const list = endpoint('GET', '/things');
    await userEvent.click(within(list).getByText('/things'));
    expect(within(list).getByText('thing', { selector: 'code' })).toBeInTheDocument();
    expect(within(list).getByText('404')).toBeInTheDocument();

    const post = endpoint('POST', '/things');
    expect(within(post).getAllByText('Any valid key')).toHaveLength(2);
    // A tree names itself: shown once, not forever.
    expect(within(post).getAllByText('children')).toHaveLength(1);
    expect(within(post).getByText('Tree[]')).toBeInTheDocument();
    expect(within(post).getByText('Gone')).toBeInTheDocument();
    expect(within(post).getByText('q').closest('tr')).toHaveTextContent('qqueryany');
    expect(within(post).getByLabelText('Example (curl)')).toHaveTextContent(`-d '{}'`);
    expect(within(post).getByText('A new thing.')).toBeInTheDocument();
    expect(JSON.parse(within(post).getByLabelText('Request example').textContent)).toEqual({ name: 'name', tree: { children: [null], gone: null, any: null } });
    expect(JSON.parse(within(post).getByLabelText('Response example (200)').textContent)).toEqual({ id: 7 });
    expect(within(post).getByLabelText('Response example (202)')).toHaveTextContent('null');
    // A named example without a summary goes by its name; one without a value is null.
    expect(within(post).getByLabelText('Response example (203) · bare')).toHaveTextContent('null');
    expect(within(post).getByLabelText('Response example (203) · Told.')).toHaveTextContent('"a": 1');
    expect(within(endpoint('PUT', '/other')).getByLabelText('Request example')).toHaveTextContent('null');
    // A shared answer with a body has its example in the Errors card; one without, its words.
    const errors = document.getElementById('api-errors') as HTMLElement;
    expect(JSON.parse(within(errors).getByLabelText('Example: Teapot').textContent)).toEqual({ tea: false });
    expect(within(errors).getByText('Not there.')).toBeInTheDocument();
    expect(within(errors).queryByLabelText('Example: Missing')).toBeNull();
  });

  it('reads a document with nothing but an operation', async () => {
    const bare: OpenApiDocument = { openapi: '3.1.0', info: { title: 'Bare', version: '0' }, paths: { '/ping': { get: { tags: ['misc'] } } } };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs() }, 'GET /shieldon/api/docs/openapi.json': { body: bare } });
    await renderPanel('/api-docs', fetcher);

    expect(await screen.findByRole('heading', { level: 2, name: 'misc' })).toBeInTheDocument();
    const ping = endpoint('GET', '/ping');
    await userEvent.click(within(ping).getByText('/ping'));
    expect(within(ping).getByLabelText('Example (curl)')).toHaveTextContent(`curl '${BASE}/ping'`);
  });

  it('shows what went wrong, and tries again', async () => {
    let fail = true;
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/docs': () => (fail ? { status: 500, body: { message: 'Server Error' } } : { body: docs() }),
      'GET /shieldon/api/docs/openapi.json': { body: committed() },
    });
    await renderPanel('/api-docs', fetcher);

    expect(await screen.findByRole('alert', {}, { timeout: 3000 })).toHaveTextContent('Server Error');
    fail = false;
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByRole('heading', { level: 2, name: 'Shieldon REST API' })).toBeInTheDocument();
  });

  it('shows what went wrong with the document', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs() }, 'GET /shieldon/api/docs/openapi.json': { status: 403, body: { message: 'Forbidden' } } });
    await renderPanel('/api-docs', fetcher);

    expect(await screen.findByRole('alert')).toHaveTextContent('You do not have permission to do this.');
  });

  it('sends an unknown tab to the REST API', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs() }, 'GET /shieldon/api/docs/openapi.json': { body: committed() } });
    await renderPanel('/api-docs/nowhere', fetcher);

    await waitFor(() => {
      expect(window.location.pathname).toBe('/shieldon/api-docs');
    });
  });
});

describe('the MCP tab', () => {
  it('describes the endpoint, the setup, the guardrails and each tool from the server', async () => {
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs() } });
    await renderPanel('/api-docs', fetcher);

    await userEvent.click(screen.getByRole('link', { name: 'MCP' }));
    expect(window.location.pathname).toBe('/shieldon/api-docs/mcp');

    expect(await screen.findByRole('heading', { level: 2, name: 'MCP server' })).toBeInTheDocument();
    expect(screen.getByLabelText('MCP endpoint')).toHaveValue('https://waf.example.com/shieldon/mcp');
    expect(screen.getByText('Ready')).toBeInTheDocument();
    expect(screen.getByText(/Streamable HTTP: JSON-RPC 2.0/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Make a key and connect an agent on the API keys page' })).toHaveAttribute('href', '/shieldon/api-keys#connect-agent');
    expect(screen.getByRole('link', { name: 'Read the guide' })).toHaveAttribute('href', expect.stringContaining('AGENTS.md') as string);
    expect(screen.getByLabelText('Claude Code')).toHaveTextContent('claude mcp add --transport http shieldon https://waf.example.com/shieldon/mcp');
    expect(screen.getByText('Shieldon is the web application firewall of this site.')).toBeInTheDocument();
    expect(screen.getByText(/the server's own addresses/)).toBeInTheDocument();
    // A limit this panel has no words for yet is named as the server names it.
    expect(screen.getByText('something_new')).toBeInTheDocument();

    const ban = screen.getByRole('region', { name: 'ban_ip' });
    expect(ban).toHaveTextContent('Ban an IP address');
    expect(within(ban).getByText('Writes')).toBeInTheDocument();
    expect(within(ban).getByText('dry_run', { selector: 'span' })).toBeInTheDocument();
    expect(within(ban).getByText('May wait for approval')).toBeInTheDocument();
    expect(within(ban).getByText('rules:create')).toBeInTheDocument();
    const parameters = within(ban).getByRole('list', { name: 'Parameters' });
    expect(within(parameters).getAllByRole('listitem').map((item) => item.textContent)).toEqual([
      'ipstringRequiredThe IPv4 or IPv6 address.',
      'secondsintegerHow long the ban lasts; leave it out for good.min 1 · max 31536000',
      'dry_runboolean',
    ]);

    const dashboardTool = screen.getByRole('region', { name: 'get_dashboard' });
    expect(within(dashboardTool).getByText('Read only')).toBeInTheDocument();
    expect(within(dashboardTool).getByText('No parameters.')).toBeInTheDocument();
    expect(screen.getByLabelText('List the tools a key may use (curl)')).toHaveTextContent('"method":"tools/list"');
    // Read once for both tabs.
    await userEvent.click(screen.getByRole('link', { name: 'REST API' }));
    expect(calls.filter((call) => call.url.pathname === '/shieldon/api/docs')).toHaveLength(1);
  });

  it('says what is missing when laravel/mcp is not installed or the schemas cannot be built', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs({}, mcp({ status: 'not_installed', installed: false, schemas: false, transport: 'carrier-pigeon' })) } });
    await renderPanel('/api-docs/mcp', fetcher);

    expect(await screen.findByText('Not installed')).toBeInTheDocument();
    expect(screen.getByLabelText('Install laravel/mcp')).toHaveTextContent('composer require laravel/mcp');
    expect(screen.getByText(/no JSON Schema builder/)).toBeInTheDocument();
    expect(screen.queryByRole('list', { name: 'Parameters' })).toBeNull();
    expect(screen.queryByText('No parameters.')).toBeNull();
    expect(screen.getByText('carrier-pigeon')).toBeInTheDocument();
    // The tools are still there, from the server's definitions.
    expect(screen.getByRole('region', { name: 'ban_ip' })).toHaveTextContent('Ban an IP address. Needs rules:create.');
  });

  it('lists a tool with no input schema at all', async () => {
    const first = mcp().tools[0] as McpDocs['tools'][number];
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': { body: docs({}, mcp({ tools: [{ ...first, input_schema: null }] })) } });
    await renderPanel('/api-docs/mcp', fetcher);

    expect(await within(await screen.findByRole('region', { name: 'get_dashboard' })).findByText('No parameters.')).toBeInTheDocument();
  });

  it('shows what went wrong, and tries again', async () => {
    let fail = true;
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/docs': () => (fail ? { status: 500, body: { message: 'Server Error' } } : { body: docs() }) });
    await renderPanel('/api-docs/mcp', fetcher);

    expect(await screen.findByRole('alert', {}, { timeout: 3000 })).toHaveTextContent('Server Error');
    fail = false;
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByRole('heading', { level: 2, name: 'MCP server' })).toBeInTheDocument();
  });

  it('is in the language picked, but the server\'s own words stay as written', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ user: account() }) },
      'GET /shieldon/api/docs': { body: docs() },
    });
    await renderPanel('/api-docs/mcp', fetcher, 'zh_TW');

    expect(await screen.findByRole('heading', { level: 2, name: 'MCP 伺服器' })).toBeInTheDocument();
    expect(screen.getByRole('region', { name: 'ban_ip' })).toHaveTextContent('Ban an IP address. Needs rules:create.');
    expect(screen.getByRole('link', { name: 'API 文件' })).toBeInTheDocument();
  });
});

describe('the examples', () => {
  it('fills in values that fit each schema', () => {
    expect(sample({ enum: ['a', 'b'] }, 'x')).toBe('a');
    expect(sample({ type: ['integer', 'null'], minimum: 5 }, 'seconds')).toBe(5);
    expect(sample({ type: 'number' }, 'n')).toBe(1);
    expect(sample({ type: 'boolean' }, 'keep_ban')).toBe(false);
    expect(sample({ type: 'array', items: { type: 'string', description: 'An IPv4 or IPv6 address.' } }, 'addresses')).toEqual(['203.0.113.7']);
    expect(sample({ type: 'array' }, 'list')).toEqual([null]);
    expect(sample({ type: 'string' }, 'name')).toBe('name');
    expect(sample({}, 'thing')).toBeNull();
    // The schema's own words first: its example, its examples, its default, then a value it allows.
    expect(sample({ type: 'string', example: 'given', examples: ['listed'], default: 'fallback' }, 'x')).toBe('given');
    expect(sample({ type: 'string', examples: ['listed'], default: 'fallback' }, 'x')).toBe('listed');
    expect(sample({ type: 'string', enum: ['held', 'pending'], default: 'pending' }, 'view')).toBe('pending');
    expect(sample({ type: ['string', 'null'], enum: [null, 'synced'] }, 'state')).toBe('synced');
    expect(sample({ type: ['null'], enum: [null] }, 'nothing')).toBeNull();
    // A string by its format, or the address the examples use.
    expect(sample({ type: ['string', 'null'], format: 'date-time' }, 'expires_at')).toBe('2026-12-01T08:30:00+00:00');
    expect(sample({ type: 'string', format: 'ipv6' }, 'address')).toBe('2001:db8::1');
    expect(sample({ type: 'string', format: 'unheard-of' }, 'thing')).toBe('thing');
    expect(sample({ type: 'string' }, 'ip')).toBe('203.0.113.7');
    // Every property, the schemas named followed, a tree ended, a missing schema null.
    const schemas = {
      Rule: { type: 'object', properties: { ip: { type: 'string' }, type: { type: 'string', enum: ['allow', 'deny'] }, seconds_left: { type: ['integer', 'null'] } } },
      Tree: { properties: { name: { type: 'string' }, children: { type: 'array', items: { $ref: '#/components/schemas/Tree' } } } },
    };
    expect(sample({ type: 'object', properties: { data: { $ref: '#/components/schemas/Rule' }, gone: { $ref: '#/components/schemas/Gone' } } }, '', schemas)).toEqual({
      data: { ip: '203.0.113.7', type: 'allow', seconds_left: 1 },
      gone: null,
    });
    expect(sample({ $ref: '#/components/schemas/Tree' }, '', schemas)).toEqual({ name: 'name', children: [null] });
    // A map, as one entry; an object with nothing known of it, empty.
    expect(sample({ type: 'object', additionalProperties: { type: 'integer' } }, 'counts')).toEqual({ key: 1 });
    expect(sample({ type: 'object', additionalProperties: true }, 'open')).toEqual({});
    expect(sample({ type: 'object', properties: [] }, 'empty')).toEqual({});
    expect(typeLabel({ type: ['string', 'null'], format: 'date-time' })).toBe('string | null (date-time)');
    expect(typeLabel({ type: 'array' })).toBe('array');
  });

  it('builds a curl command for any method', () => {
    expect(curlExample(BASE, 'delete', '/rules/{ip}', [{ name: 'ip', in: 'path', schema: { type: 'string' } }, { in: 'path' }], undefined)).toBe(
      `curl -X DELETE '${BASE}/rules/203.0.113.7' \\\n  -H 'Authorization: Bearer shd_YOUR_KEY' \\\n  -H 'Accept: application/json'`,
    );
    expect(curlExample(BASE, 'put', '/x/{id}', [{ name: 'id', in: 'path' }], { schema: { type: 'object', required: ['seconds'] } })).toContain(`/x/null' \\`);
    // Without an example, the required fields; without a schema, nothing.
    expect(curlExample(BASE, 'post', '/rules', [], { schema: { type: 'object', required: ['ip'], properties: { ip: { type: 'string' } } } })).toContain(`-d '{"ip":"203.0.113.7"}'`);
    expect(curlExample(BASE, 'post', '/x', [], {})).toContain(`-d '{}'`);
    expect(listToolsExample('https://a.example/mcp')).toContain(`curl -X POST 'https://a.example/mcp'`);
  });
});
