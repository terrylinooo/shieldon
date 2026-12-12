import { Fragment, useId, type ReactNode } from 'react';
import { Link } from 'react-router';
import type { ApiDocs, ApiStatus, JsonSchema, OpenApiDocument, OpenApiMedia, OpenApiOperation, OpenApiParameter, OpenApiResponse } from '../api/types';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';
import { CodeBlock, CopyButton, KEY_PLACEHOLDER } from './AgentConnect';
import { propertiesOf, refName, SchemaView, typeLabel, useConstraints, type Schemas } from './SchemaView';
import { Badge, Card, labelClass, linkClass, rowClass, tableClass, tdClass, thClass, type Tone } from './ui';

export const METHODS = ['get', 'post', 'put', 'patch', 'delete'] as const;

export type Method = (typeof METHODS)[number];

const METHOD_TONE: Record<Method, Tone> = { get: 'info', post: 'good', put: 'warn', patch: 'warn', delete: 'bad' };

const API_HINTS: Record<Exclude<ApiStatus, 'available'>, MessageKey> = {
  disabled: 'apiDocs.disabledHint',
  not_routed: 'apiDocs.notRoutedHint',
  gate: 'apiDocs.gate',
};

/** The anchor of the Errors card, where each endpoint's shared answers point. */
const ERRORS_ID = 'api-errors';

/** The group of an operation without a tag. */
const UNTAGGED = 'default';

/** An address the examples use: one of those set aside for documentation (RFC 5737). */
export const EXAMPLE_IP = '203.0.113.7';

/** A value for a string of each format, where the name says nothing better. */
const FORMATS: Record<string, string> = {
  'date-time': '2026-12-01T08:30:00+00:00',
  date: '2026-12-01',
  email: 'admin@example.com',
  uri: 'https://example.com/',
  ipv4: EXAMPLE_IP,
  ipv6: '2001:db8::1',
  uuid: '3f2b8c1e-6d4a-4f7b-9c2e-1a5d7e9b0c34',
};

/**
 * A value that fits the schema, for an example where the document gives
 * none: the schema's own example, then its default, then the first value
 * it allows, then one for its type and format, the schemas it names
 * followed. An object has all its properties; a type that may be null is
 * given as its other type; a schema already being filled in further up
 * is null, so a tree ends.
 */
export function sample(schema: JsonSchema, name: string, schemas: Schemas = {}, seen: string[] = []): unknown {
  if (schema.$ref !== undefined) {
    const ref = refName(schema.$ref);
    const target = schemas[ref];

    return target === undefined || seen.includes(ref) ? null : sample(target, name, schemas, [...seen, ref]);
  }

  const given = schema.example ?? schema.examples?.[0] ?? schema.default ?? schema.enum?.find((value) => value !== null);

  if (given !== undefined) {
    return given;
  }

  const types = schema.type === undefined ? [] : Array.isArray(schema.type) ? schema.type : [schema.type];
  const type = types.find((candidate) => candidate !== 'null') ?? (schema.properties === undefined ? undefined : 'object');

  switch (type) {
    case 'object': {
      const properties = Object.entries(propertiesOf(schema)).map(([key, property]) => [key, sample(property, key, schemas, seen)]);
      const more = schema.additionalProperties;

      // A map: one entry of it.
      return Object.fromEntries(properties.length === 0 && typeof more === 'object' ? [['key', sample(more, 'value', schemas, seen)]] : properties);
    }
    case 'array':
      return [sample(schema.items ?? {}, name, schemas, seen)];
    case 'integer':
    case 'number':
      return schema.minimum ?? 1;
    case 'boolean':
      return false;
    case 'string':
      if (name === 'ip' || /\bIP/.test(schema.description ?? '')) {
        return EXAMPLE_IP;
      }

      return (schema.format === undefined ? undefined : FORMATS[schema.format]) ?? name;
    default:
      return null;
  }
}

/**
 * The document's examples of a body, pretty-printed: each named one with
 * its summary (or name), else its one example, else one made from its schema.
 */
export function examples(media: OpenApiMedia, schemas: Schemas): { name: string; label: string | null; code: string }[] {
  const print = (value: unknown) => JSON.stringify(value, null, 2);
  const named = Object.entries(media.examples ?? {});

  if (named.length > 0) {
    return named.map(([name, given]) => ({ name, label: given.summary ?? name, code: print(given.value ?? null) }));
  }

  return [{ name: '', label: null, code: print(media.example ?? sample(media.schema ?? {}, '', schemas)) }];
}

/** A body's examples as code blocks, titled by what they are and, when named, by name. */
function Examples({ media, schemas, title }: { media: OpenApiMedia; schemas: Schemas; title: string }) {
  return (
    <>
      {examples(media, schemas).map(({ name, label, code }) => (
        <CodeBlock key={name} title={label === null ? title : `${title} · ${label}`} code={code} />
      ))}
    </>
  );
}

/** A parameter or response by its $ref to the components, or as it is. */
function component<T extends { $ref?: string }>(item: T, from: Record<string, T> | undefined): T {
  return item.$ref === undefined ? item : (from?.[refName(item.$ref)] ?? item);
}

function jsonMedia(content: Record<string, OpenApiMedia> | undefined): OpenApiMedia | undefined {
  return content?.['application/json'];
}

/**
 * The curl command for an operation: the key's placeholder, and the body
 * the document gives as an example, or one of its required fields.
 */
export function curlExample(base: string, method: Method, path: string, parameters: OpenApiParameter[], body: OpenApiMedia | undefined, schemas: Schemas = {}): string {
  let url = `${base}${path}`;

  for (const parameter of parameters) {
    if (parameter.in === 'path' && parameter.name !== undefined) {
      url = url.replace(`{${parameter.name}}`, String(sample(parameter.schema ?? {}, parameter.name, schemas)));
    }
  }

  const lines = [`curl${method === 'get' ? '' : ` -X ${method.toUpperCase()}`} '${url}'`, `-H 'Authorization: Bearer ${KEY_PLACEHOLDER}'`, `-H 'Accept: application/json'`];

  if (body !== undefined) {
    const schema = body.schema ?? {};
    const properties = propertiesOf(schema);
    const data = body.example ?? Object.fromEntries((schema.required ?? []).map((name) => [name, sample(properties[name] ?? {}, name, schemas)]));
    lines.push(`-H 'Content-Type: application/json'`, `-d '${JSON.stringify(data)}'`);
  }

  return lines.join(' \\\n  ');
}

/** Text with `code` in backticks. */
function Prose({ text }: { text: string }) {
  return (
    <>
      {text.split('`').map((part, index) =>
        index % 2 === 1 ? (
          <code key={index} className="rounded bg-subtle px-1 py-0.5 font-mono text-xs text-ink">
            {part}
          </code>
        ) : (
          <Fragment key={index}>{part}</Fragment>
        ),
      )}
    </>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="grid gap-2">
      <h4 className="text-xs font-semibold tracking-wide text-muted uppercase">{title}</h4>
      {children}
    </div>
  );
}

function ParameterTable({ parameters }: { parameters: OpenApiParameter[] }) {
  const { t } = useI18n();
  const constraints = useConstraints();

  return (
    <div className="overflow-x-auto rounded-lg border border-line">
      <table className={tableClass}>
        <thead>
          <tr>
            <th scope="col" className={thClass}>
              {t('apiDocs.colName')}
            </th>
            <th scope="col" className={thClass}>
              {t('apiDocs.colIn')}
            </th>
            <th scope="col" className={thClass}>
              {t('apiDocs.colType')}
            </th>
            <th scope="col" className={thClass}>
              {t('apiDocs.colDescription')}
            </th>
          </tr>
        </thead>
        <tbody>
          {parameters.map((parameter) => {
            const schema = parameter.schema ?? {};
            const notes = constraints(schema);

            return (
              <tr key={`${parameter.in}-${parameter.name}`} className={rowClass}>
                <th scope="row" className={`${tdClass} font-mono text-xs font-semibold`}>
                  {parameter.name}
                  {parameter.required === true && (
                    <span className="mt-1 block">
                      <Badge tone="warn">{t('apiDocs.required')}</Badge>
                    </span>
                  )}
                </th>
                <td className={`${tdClass} text-muted`}>{parameter.in}</td>
                <td className={`${tdClass} font-mono text-xs`}>{typeLabel(schema)}</td>
                <td className={`${tdClass} text-muted`}>
                  {parameter.description ?? schema.description}
                  {notes.length > 0 && <span className="mt-0.5 block font-mono text-xs">{notes.join(' · ')}</span>}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

function Operation({ doc, base, method, path, operation, shared }: { doc: OpenApiDocument; base: string; method: Method; path: string; operation: OpenApiOperation; shared: OpenApiParameter[] }) {
  const { t } = useI18n();
  const schemas = doc.components?.schemas ?? {};
  const parameters = [...shared, ...(operation.parameters ?? [])].map((parameter) => component(parameter, doc.components?.parameters));
  const body = jsonMedia(operation.requestBody?.content);
  const permission = operation['x-shieldon-permission'];
  const responses = Object.entries(operation.responses ?? {});

  return (
    <details className="group border-t border-line first:border-t-0">
      <summary className="flex cursor-pointer list-none flex-wrap items-center gap-x-3 gap-y-1 px-5 py-3 hover:bg-hover/60 sm:px-6 [&::-webkit-details-marker]:hidden">
        <span className="w-20 shrink-0">
          <Badge tone={METHOD_TONE[method]}>{method.toUpperCase()}</Badge>
        </span>
        <code className="font-mono text-sm font-semibold text-ink">{path}</code>
        <span className="min-w-0 flex-1 text-sm text-muted">{operation.summary}</span>
        <span className="font-mono text-xs text-muted">{permission ?? t('apiDocs.noScope')}</span>
      </summary>
      <div className="grid gap-5 px-5 pt-1 pb-5 sm:px-6">
        {operation.description !== undefined && (
          <p className="text-sm text-muted">
            <Prose text={operation.description} />
          </p>
        )}
        <p className="flex flex-wrap items-center gap-2 text-sm">
          <span className="font-semibold text-ink">{t('apiDocs.scope')}</span>
          {permission === undefined ? <span className="text-muted">{t('apiDocs.noScope')}</span> : <Badge>{permission}</Badge>}
        </p>
        {parameters.length > 0 && (
          <Section title={t('apiDocs.parameters')}>
            <ParameterTable parameters={parameters} />
          </Section>
        )}
        {body !== undefined && (
          <Section title={t('apiDocs.requestBody')}>
            <SchemaView schema={body.schema ?? {}} schemas={schemas} />
            <Examples media={body} schemas={schemas} title={t('apiDocs.requestExample')} />
          </Section>
        )}
        <Section title={t('apiDocs.responses')}>
          <ul className="grid gap-3">
            {responses.map(([status, given]) => {
              const response: OpenApiResponse = component(given, doc.components?.responses);
              const media = jsonMedia(response.content);

              return (
                <li key={status} className="grid gap-1.5">
                  <p className="flex flex-wrap items-center gap-2 text-sm">
                    <Badge tone={status.startsWith('2') ? 'good' : 'neutral'}>{status}</Badge>
                    <span className="text-muted">{response.description}</span>
                  </p>
                  {/* A shared answer (an error) is spelt out once, under Errors. */}
                  {given.$ref !== undefined ? (
                    <a href={`#${ERRORS_ID}`} className={`${linkClass} w-fit font-mono text-xs`}>
                      {refName(given.$ref)}
                    </a>
                  ) : (
                    media !== undefined && (
                      <div className="grid gap-3">
                        <SchemaView schema={media.schema ?? {}} schemas={schemas} />
                        <Examples media={media} schemas={schemas} title={t('apiDocs.responseExample', { status })} />
                      </div>
                    )
                  )}
                </li>
              );
            })}
          </ul>
        </Section>
        <CodeBlock title={t('apiDocs.example')} code={curlExample(base, method, path, parameters, body, schemas)} />
      </div>
    </details>
  );
}

/**
 * The REST API's OpenAPI document, read in the panel's own design: where
 * it is, how to sign in, the error shape, pages, then each endpoint by
 * tag with its scope, parameters, body, responses and a curl example.
 * Nothing here sends a request: the examples name a placeholder key.
 */
export function OpenApiView({ doc, api, downloadUrl }: { doc: OpenApiDocument; api: ApiDocs['api']; downloadUrl: string }) {
  const { t } = useI18n();
  const id = useId();
  const base = doc.servers?.[0]?.url ?? api.url;
  const schemas = doc.components?.schemas ?? {};
  const parameters = doc.components?.parameters ?? {};
  const operations = Object.entries(doc.paths).flatMap(([path, item]) =>
    METHODS.flatMap((method) => {
      const operation = item[method];

      return operation === undefined ? [] : [{ path, method, operation, shared: item.parameters ?? [], tags: operation.tags !== undefined && operation.tags.length > 0 ? operation.tags : [UNTAGGED] }];
    }),
  );
  // The document's tags in its order, then any an operation names without declaring it.
  const declared = doc.tags ?? [];
  const tags: { name: string; description?: string }[] = [
    ...declared,
    ...[...new Set(operations.flatMap((entry) => entry.tags))].filter((name) => !declared.some((tag) => tag.name === name)).map((name) => ({ name })),
  ];
  const paging = [parameters.page, parameters.per_page].filter((parameter) => parameter !== undefined);

  return (
    <div className="grid gap-6">
      <Card
        title={doc.info.title}
        intro={doc.info.summary}
        action={
          <a href={downloadUrl} download="openapi.json" className="inline-flex min-h-10 items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-transparent bg-brand px-4 py-2 text-sm font-semibold text-white shadow-sm hover:brightness-95">
            {t('apiDocs.download')}
          </a>
        }
      >
        <div className="grid gap-5">
          {api.status === 'available' ? (
            <p className="flex flex-wrap items-center gap-2 text-sm text-muted">
              <Badge tone="good">{t('mcp.status.available')}</Badge>
              {t('apiDocs.version', { version: doc.info.version, openapi: doc.openapi })}
            </p>
          ) : (
            <p className="flex flex-wrap items-center gap-2 rounded-xl border border-warn/25 bg-warn-soft px-4 py-3 text-sm text-ink">
              <Badge tone="warn">{t(`apiDocs.status.${api.status}`)}</Badge>
              {t(API_HINTS[api.status])}
            </p>
          )}
          <div>
            <label htmlFor={`${id}-base`} className={labelClass}>
              {t('apiDocs.baseUrl')}
            </label>
            <div className="flex flex-wrap items-start gap-2">
              <input
                id={`${id}-base`}
                readOnly
                value={base}
                spellCheck={false}
                className="block min-h-10 min-w-0 flex-1 rounded-lg border border-field bg-subtle px-3 py-2 font-mono text-sm text-ink"
              />
              <CopyButton text={base} label={t('mcp.copyThis', { what: t('apiDocs.baseUrl') })} />
            </div>
          </div>
          {(doc.info.description ?? '').split('\n\n').map((paragraph) => (
            <p key={paragraph} className="text-sm text-muted empty:hidden">
              <Prose text={paragraph} />
            </p>
          ))}
          <p className="text-xs text-muted">{t('apiDocs.examplesNote', { key: KEY_PLACEHOLDER })}</p>
        </div>
      </Card>

      <div className="grid gap-6 lg:grid-cols-2">
        <Card title={t('apiDocs.auth')} intro={t('apiDocs.authText')}>
          <div className="grid gap-3">
            <CodeBlock title={t('apiDocs.authHeader')} code={`Authorization: Bearer ${KEY_PLACEHOLDER}`} />
            <Link to="/api-keys" className={`${linkClass} text-sm`}>
              {t('apiDocs.manageKeys')}
            </Link>
          </div>
        </Card>
        <Card title={t('apiDocs.pagination')} intro={t('apiDocs.paginationIntro')}>
          <div className="grid gap-3">
            {paging.length > 0 && <ParameterTable parameters={paging} />}
            {schemas.Meta !== undefined && <SchemaView schema={{ $ref: '#/components/schemas/Meta' }} schemas={schemas} />}
          </div>
        </Card>
      </div>

      <div id={ERRORS_ID} className="scroll-mt-24">
        <Card title={t('apiDocs.errors')} intro={t('apiDocs.errorsIntro')}>
          <div className="grid gap-4">
            {schemas.Error !== undefined && <SchemaView schema={{ $ref: '#/components/schemas/Error' }} schemas={schemas} />}
            <dl className="grid gap-4 text-sm">
              {Object.entries(doc.components?.responses ?? {}).map(([name, response]) => {
                const media = jsonMedia(response.content);

                return (
                  <div key={name} className="grid gap-1.5">
                    <dt className="font-mono text-xs font-semibold text-ink">{name}</dt>
                    <dd className="grid gap-2 text-muted">
                      {response.description}
                      {media !== undefined && <Examples media={media} schemas={schemas} title={t('apiDocs.exampleOf', { name })} />}
                    </dd>
                  </div>
                );
              })}
            </dl>
        </div>
      </Card>
      </div>

      <nav aria-label={t('apiDocs.jump')} className="flex flex-wrap gap-2">
        {tags.map((tag) => (
          <a key={tag.name} href={`#api-tag-${tag.name}`} className="rounded-full border border-line bg-surface px-3 py-1 text-sm font-semibold text-muted hover:bg-hover hover:text-ink">
            {tag.name}
          </a>
        ))}
      </nav>

      {tags.map((tag) => {
        const own = operations.filter((entry) => entry.tags.includes(tag.name));

        return (
          own.length > 0 && (
            <div key={tag.name} id={`api-tag-${tag.name}`} className="scroll-mt-24">
              <Card title={tag.name} intro={tag.description} flush>
                <div className="border-t border-line">
                  {own.map((entry) => (
                    <Operation
                      key={`${entry.method} ${entry.path}`}
                      doc={doc}
                      base={base}
                      method={entry.method}
                      path={entry.path}
                      operation={entry.operation}
                      shared={entry.shared}
                    />
                  ))}
                </div>
              </Card>
            </div>
          )
        );
      })}
    </div>
  );
}
