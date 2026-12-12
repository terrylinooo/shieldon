import { useId, useState } from 'react';
import { Link } from 'react-router';
import type { McpInfo, McpStatus } from '../api/types';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';
import { Badge, Button, Card, errorClass, hintClass, labelClass, linkClass, tableClass, tdClass, thClass, rowClass } from './ui';

/** The guide to the MCP server, on GitHub. */
export const MCP_DOCS = 'https://github.com/terrylinooo/shieldon/blob/3.x/docs/3.x/AGENTS.md';

/** Stands in for the key wherever the real one is not known. */
export const KEY_PLACEHOLDER = 'shd_YOUR_KEY';

/** The anchor of the card, for the link at the top of the page. */
export const CONNECT_AGENT_ID = 'connect-agent';

export const preClass = 'overflow-x-auto rounded-lg bg-subtle px-4 py-3 font-mono text-sm whitespace-pre text-ink';

/** Claude Code's command that adds the server. */
export function claudeCommand(url: string, key: string): string {
  return `claude mcp add --transport http shieldon ${url} \\\n  --header "Authorization: Bearer ${key}"`;
}

/** The mcpServers block most other MCP clients read. */
export function clientConfig(url: string, key: string): string {
  return JSON.stringify({ mcpServers: { shieldon: { type: 'http', url, headers: { Authorization: `Bearer ${key}` } } } }, null, 2);
}

/**
 * Copies $text, then says whether the browser let it. The label names
 * what is copied when there is more than one Copy button on the screen.
 */
export function CopyButton({ text, label, failed, primary = false }: { text: string; label?: string; failed?: string; primary?: boolean }) {
  const { t } = useI18n();
  const [copied, setCopied] = useState<boolean | null>(null);

  const copy = () => {
    navigator.clipboard.writeText(text).then(
      () => {
        setCopied(true);
      },
      () => {
        setCopied(false);
      },
    );
  };

  return (
    <span className="grid justify-items-end">
      <Button small={!primary} variant={primary ? 'primary' : 'secondary'} aria-label={label} onClick={copy}>
        {t('apiKeys.copy')}
      </Button>
      {copied === true && (
        <span role="status" className={hintClass}>
          {t('apiKeys.copied')}
        </span>
      )}
      {copied === false && <span className={errorClass}>{failed ?? t('mcp.copyFailed')}</span>}
    </span>
  );
}

/** A titled block of code with a Copy button. */
export function CodeBlock({ title, code }: { title: string; code: string }) {
  const { t } = useI18n();
  const id = useId();

  return (
    <div>
      <div className="mb-1.5 flex items-start justify-between gap-3">
        <p id={id} className="text-sm font-semibold text-ink">
          {title}
        </p>
        <CopyButton text={code} label={t('mcp.copyThis', { what: title })} />
      </div>
      <pre aria-labelledby={id} className={preClass}>
        {code}
      </pre>
    </div>
  );
}

/** The client setups, with the key given or the placeholder. */
export function AgentSnippets({ mcp, apiKey }: { mcp: McpInfo; apiKey: string }) {
  const { t } = useI18n();

  return (
    <div className="grid gap-4">
      <CodeBlock title={t('mcp.claudeCode')} code={claudeCommand(mcp.url, apiKey)} />
      <CodeBlock title={t('mcp.otherClients')} code={clientConfig(mcp.url, apiKey)} />
    </div>
  );
}

const MCP_HINTS = {
  disabled: 'mcp.disabledHint',
  not_installed: 'mcp.notInstalledHint',
  not_routed: 'mcp.notRoutedHint',
} as const;

/** What to do about an MCP server that is not there. */
export function mcpHint(status: Exclude<McpStatus, 'available'>): MessageKey {
  return MCP_HINTS[status];
}

/** Whether agents can connect now, and what to do if not. */
export function McpStatusNotice({ mcp }: { mcp: McpInfo }) {
  const { t } = useI18n();

  if (mcp.status === 'available') {
    return (
      <p className="flex flex-wrap items-center gap-2 text-sm text-muted">
        <Badge tone="good">{t('mcp.status.available')}</Badge>
        {t('mcp.availableHint')}
      </p>
    );
  }

  return (
    <div className="grid gap-3 rounded-xl border border-warn/25 bg-warn-soft px-4 py-3 text-sm text-ink">
      <p className="flex flex-wrap items-center gap-2">
        <Badge tone="warn">{t(`mcp.status.${mcp.status}`)}</Badge>
        {t(mcpHint(mcp.status))}
      </p>
      {mcp.status === 'not_installed' && <CodeBlock title={t('mcp.install')} code="composer require laravel/mcp" />}
    </div>
  );
}

/**
 * How to connect an AI agent to the MCP server: where it is, whether it
 * is on, the client setups (with a placeholder for the key, which is
 * shown only when it is made), the key to make and the tools.
 */
export function ConnectAgentCard({ mcp }: { mcp: McpInfo }) {
  const { t, maybe } = useI18n();
  const id = useId();

  return (
    <div id={CONNECT_AGENT_ID} className="scroll-mt-6">
      <Card
        title={t('mcp.title')}
        intro={t('mcp.intro')}
        action={
          <span className="flex shrink-0 flex-col items-end gap-1">
            <Link to="/api-docs/mcp" className={`${linkClass} text-sm whitespace-nowrap`}>
              {t('mcp.reference')}
            </Link>
            <a href={MCP_DOCS} target="_blank" rel="noreferrer" className={`${linkClass} text-sm whitespace-nowrap`}>
              {t('mcp.docs')}
            </a>
          </span>
        }
      >
        <div className="grid gap-6">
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
          <div className="grid gap-2">
            <h3 className="text-sm font-semibold text-ink">{t('mcp.recommended')}</h3>
            <ol className="ml-5 grid list-decimal gap-1.5 text-sm text-muted marker:text-ink">
              <li>{t('mcp.step1')}</li>
              <li>{t('mcp.step2')}</li>
              <li>{t('mcp.step3')}</li>
              <li>{t('mcp.step4')}</li>
            </ol>
          </div>
          <div className="grid gap-2">
            <h3 className="text-sm font-semibold text-ink">{t('mcp.setup')}</h3>
            <p className="text-sm text-muted">{t('mcp.setupIntro', { key: KEY_PLACEHOLDER })}</p>
            <AgentSnippets mcp={mcp} apiKey={KEY_PLACEHOLDER} />
          </div>
          <div className="grid gap-2">
            <h3 className="text-sm font-semibold text-ink">{t('mcp.tools')}</h3>
            <p className="text-sm text-muted">{t('mcp.toolsIntro')}</p>
            <div className="-mx-5 overflow-x-auto sm:-mx-6">
              <table className={tableClass}>
                <caption className="sr-only">{t('mcp.tools')}</caption>
                <thead>
                  <tr>
                    <th scope="col" className={thClass}>
                      {t('mcp.colTool')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('mcp.colWhat')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('apiKeys.scopes')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {mcp.tools.map((tool) => (
                    <tr key={tool.name} className={rowClass}>
                      <th scope="row" className={`${tdClass} font-mono text-xs font-medium`}>
                        {tool.name}
                      </th>
                      <td className={`${tdClass} text-muted`}>
                        {maybe(`mcp.tool.${tool.name}`)}
                        {tool.writes && (
                          <span className="mt-1 block">
                            <Badge tone="info">{t('mcp.writes')}</Badge>
                          </span>
                        )}
                      </td>
                      <td className={`${tdClass} font-mono text-xs`}>{tool.scopes.join(', ')}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </Card>
    </div>
  );
}
