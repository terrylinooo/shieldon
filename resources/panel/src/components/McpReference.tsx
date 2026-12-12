import { useId } from 'react';
import { Link } from 'react-router';
import type { JsonSchema, McpDocs, McpDocTool } from '../api/types';
import { useI18n } from '../i18n';
import { AgentSnippets, CodeBlock, CONNECT_AGENT_ID, CopyButton, KEY_PLACEHOLDER, MCP_DOCS, McpStatusNotice, preClass } from './AgentConnect';
import { propertiesOf, typeLabel, useConstraints } from './SchemaView';
import { Badge, Card, labelClass, linkClass } from './ui';

function Tool({ tool, schemas }: { tool: McpDocTool; schemas: boolean }) {
  const { t } = useI18n();
  const constraints = useConstraints();
  const input = tool.input_schema;
  const properties = input === null ? {} : propertiesOf(input);
  const required = input?.required ?? [];
  const names = Object.keys(properties);

  return (
    <section aria-labelledby={`mcp-tool-${tool.name}`} className="grid gap-3 border-t border-line px-5 py-5 first:border-t-0 sm:px-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h3 id={`mcp-tool-${tool.name}`} className="font-mono text-sm font-semibold text-ink">
            {tool.name}
          </h3>
          <p className="text-sm font-medium text-ink">{tool.title}</p>
        </div>
        <p className="flex flex-wrap gap-1.5">
          {tool.writes ? <Badge tone="warn">{t('apiDocs.mcp.writes')}</Badge> : <Badge tone="good">{t('apiDocs.mcp.readOnly')}</Badge>}
          {tool.dry_run && <Badge tone="info">dry_run</Badge>}
          {tool.approval && <Badge tone="info">{t('apiDocs.mcp.approval')}</Badge>}
        </p>
      </div>
      <p className="text-sm text-muted">{tool.description}</p>
      <p className="flex flex-wrap items-center gap-2 text-sm">
        <span className="font-semibold text-ink">{t('apiKeys.scopes')}</span>
        {tool.scopes.map((scope) => (
          <Badge key={scope}>{scope}</Badge>
        ))}
      </p>
      {schemas &&
        (names.length === 0 ? (
          <p className="text-sm text-muted">{t('apiDocs.mcp.noParams')}</p>
        ) : (
          <ul aria-label={t('apiDocs.parameters')} className="grid gap-2 border-l border-line pl-3">
            {names.map((name) => {
              const property = properties[name] as JsonSchema;
              const notes = constraints(property);

              return (
                <li key={name} className="text-sm">
                  <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <code className="font-mono text-xs font-semibold text-ink">{name}</code>
                    <span className="font-mono text-xs text-muted">{typeLabel(property)}</span>
                    {required.includes(name) && <Badge tone="warn">{t('apiDocs.required')}</Badge>}
                  </p>
                  {property.description !== undefined && <p className="mt-0.5 text-muted">{property.description}</p>}
                  {notes.length > 0 && <p className="mt-0.5 font-mono text-xs text-muted">{notes.join(' · ')}</p>}
                </li>
              );
            })}
          </ul>
        ))}
    </section>
  );
}

/**
 * The MCP server, from its own tool definitions: where it is and whether
 * it is there, how a client connects, its guardrails and each tool with
 * its parameters and scopes.
 */
export function McpReference({ mcp }: { mcp: McpDocs }) {
  const { t, maybe } = useI18n();
  const id = useId();

  return (
    <div className="grid gap-6">
      <Card
        title={t('apiDocs.mcp.title')}
        intro={t('apiDocs.mcp.intro')}
        action={
          <a href={MCP_DOCS} target="_blank" rel="noreferrer" className={`${linkClass} text-sm whitespace-nowrap`}>
            {t('mcp.docs')}
          </a>
        }
      >
        <div className="grid gap-5">
          <McpStatusNotice mcp={mcp} />
          <div>
            <label htmlFor={`${id}-url`} className={labelClass}>
              {t('mcp.url')}
            </label>
            <div className="flex flex-wrap items-start gap-2">
              <input
                id={`${id}-url`}
                readOnly
                value={mcp.url}
                spellCheck={false}
                className="block min-h-10 min-w-0 flex-1 rounded-lg border border-field bg-subtle px-3 py-2 font-mono text-sm text-ink"
              />
              <CopyButton text={mcp.url} label={t('mcp.copyThis', { what: t('mcp.url') })} />
            </div>
          </div>
          <dl className="grid gap-2 text-sm sm:grid-cols-[max-content_1fr] sm:gap-x-4">
            <dt className="font-semibold text-ink">{t('apiDocs.mcp.transport')}</dt>
            <dd className="text-muted">{maybe(`apiDocs.mcp.transport.${mcp.transport}`) ?? mcp.transport}</dd>
            <dt className="font-semibold text-ink">{t('apiDocs.auth')}</dt>
            <dd className="text-muted">
              <code className="font-mono text-xs text-ink">Authorization: Bearer {KEY_PLACEHOLDER}</code>
              <span className="mt-0.5 block">{t('apiDocs.mcp.authText')}</span>
            </dd>
          </dl>
          <Link to={`/api-keys#${CONNECT_AGENT_ID}`} className={`${linkClass} text-sm`}>
            {t('apiDocs.mcp.connect')}
          </Link>
        </div>
      </Card>

      <Card title={t('mcp.setup')} intro={t('mcp.setupIntro', { key: KEY_PLACEHOLDER })}>
        <AgentSnippets mcp={mcp} apiKey={KEY_PLACEHOLDER} />
      </Card>

      <div className="grid gap-6">
        <Card title={t('apiDocs.mcp.guardrails')}>
          <div className="grid gap-3 text-sm text-muted">
            <p>{t('apiDocs.mcp.dryRunText')}</p>
            <p>{t('apiDocs.mcp.approvalText')}</p>
            <p>{t('apiDocs.mcp.limitsText')}</p>
            <ul className="ml-5 grid list-disc gap-1 marker:text-ink">
              {mcp.hard_limits.map((limit) => (
                <li key={limit}>{maybe(`apiDocs.mcp.limit.${limit}`) ?? limit}</li>
              ))}
            </ul>
          </div>
        </Card>
        <Card title={t('apiDocs.mcp.instructions')} intro={t('apiDocs.mcp.instructionsIntro')}>
          <pre className={preClass}>{mcp.instructions}</pre>
        </Card>
      </div>

      <Card title={t('mcp.tools')} intro={t('mcp.toolsIntro')} flush>
        {!mcp.schemas && (
          <div className="px-5 pb-4 sm:px-6">
            <p className="rounded-xl border border-warn/25 bg-warn-soft px-4 py-3 text-sm text-ink">{t('apiDocs.mcp.noSchemas')}</p>
          </div>
        )}
        <div className="border-t border-line">
          {mcp.tools.map((tool) => (
            <Tool key={tool.name} tool={tool} schemas={mcp.schemas} />
          ))}
        </div>
      </Card>

      <CodeBlock title={t('apiDocs.mcp.listTools')} code={listToolsExample(mcp.url)} />
    </div>
  );
}

/** A tools/list call with curl, to see what a key may use. */
export function listToolsExample(url: string): string {
  return [
    `curl -X POST '${url}'`,
    `-H 'Authorization: Bearer ${KEY_PLACEHOLDER}'`,
    `-H 'Content-Type: application/json'`,
    `-H 'Accept: application/json, text/event-stream'`,
    `-d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'`,
  ].join(' \\\n  ');
}
