import type { JsonSchema } from '../api/types';
import { useI18n } from '../i18n';
import { Badge } from './ui';

export type Schemas = Record<string, JsonSchema>;

/** "Rule" for "#/components/schemas/Rule". */
export function refName(ref: string): string {
  return ref.slice(ref.lastIndexOf('/') + 1);
}

function types(schema: JsonSchema): string[] {
  return schema.type === undefined ? [] : Array.isArray(schema.type) ? schema.type : [schema.type];
}

/** The properties, whether PHP sent an empty list or an object. */
export function propertiesOf(schema: JsonSchema): Record<string, JsonSchema> {
  return schema.properties === undefined || Array.isArray(schema.properties) ? {} : schema.properties;
}

/** The type in a few characters: "string | null", "Rule[]", "string (date-time)". */
export function typeLabel(schema: JsonSchema): string {
  if (schema.$ref !== undefined) {
    return refName(schema.$ref);
  }

  const label = types(schema)
    .map((type) => (type === 'array' && schema.items !== undefined ? `${typeLabel(schema.items)}[]` : type))
    .join(' | ');

  if (label === '') {
    return 'any';
  }

  return schema.format === undefined ? label : `${label} (${schema.format})`;
}

/** The limits a value must keep to, in words. */
export function useConstraints(): (schema: JsonSchema) => string[] {
  const { t } = useI18n();

  return (schema) => {
    const notes: string[] = [];
    const min = schema.minimum ?? schema.minLength ?? schema.minItems;
    const max = schema.maximum ?? schema.maxLength ?? schema.maxItems;

    if (schema.enum !== undefined) {
      notes.push(t('apiDocs.oneOf', { values: schema.enum.map((value) => JSON.stringify(value)).join(', ') }));
    }

    if (min !== undefined) {
      notes.push(t('apiDocs.min', { value: min }));
    }

    if (max !== undefined) {
      notes.push(t('apiDocs.max', { value: max }));
    }

    if (schema.default !== undefined) {
      notes.push(t('apiDocs.default', { value: JSON.stringify(schema.default) }));
    }

    return notes;
  };
}

/**
 * The schema a $ref points to, and its name; any other schema as it is.
 * A $ref already being shown further up is not followed again.
 */
function resolve(schema: JsonSchema, schemas: Schemas, seen: string[]): { schema: JsonSchema; name: string | null } {
  if (schema.$ref === undefined) {
    return { schema, name: null };
  }

  const name = refName(schema.$ref);
  const target = schemas[name];

  return target === undefined || seen.includes(name) ? { schema: {}, name } : { schema: target, name };
}

/** What a value holds, one level down: an object's properties, or those of an array's items. */
function children(schema: JsonSchema, schemas: Schemas, seen: string[]): { properties: Record<string, JsonSchema>; required: string[]; seen: string[] } {
  const own = resolve(schema, schemas, seen);
  const next = own.name === null ? seen : [...seen, own.name];

  if (types(own.schema).includes('array') && own.schema.items !== undefined) {
    return children(own.schema.items, schemas, next);
  }

  return { properties: propertiesOf(own.schema), required: own.schema.required ?? [], seen: next };
}

function Properties({ schema, schemas, seen }: { schema: JsonSchema; schemas: Schemas; seen: string[] }) {
  const { t } = useI18n();
  const constraints = useConstraints();
  const { properties, required, seen: below } = children(schema, schemas, seen);
  const names = Object.keys(properties);

  if (names.length === 0) {
    return null;
  }

  return (
    <ul className="grid gap-2 border-l border-line pl-3">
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
            <div className="mt-2 empty:hidden">
              <Properties schema={property} schemas={schemas} seen={below} />
            </div>
          </li>
        );
      })}
    </ul>
  );
}

/** A schema as its type and, below, its properties, those of the schemas it names included. */
export function SchemaView({ schema, schemas }: { schema: JsonSchema; schemas: Schemas }) {
  return (
    <div className="grid gap-2">
      <p className="font-mono text-xs text-muted">
        {typeLabel(schema)}
        {schema.description !== undefined && <span className="ml-2 font-sans">{schema.description}</span>}
      </p>
      <Properties schema={schema} schemas={schemas} seen={[]} />
    </div>
  );
}
