import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys } from '../api/queries';
import type {
  ComponentAction,
  ComponentCondition,
  ComponentInput,
  ConditionField,
  ConditionOperator,
  ConditionRules,
  OrderFinding,
  PipelineComponent,
} from '../api/types';
import { useI18n, type I18n } from '../i18n';
import type { MessageKey } from '../i18n/en';
import { Findings } from './Findings';
import { Button, errorClass, hintClass, inputClass, labelClass, Notice, useErrorMessage } from './ui';

const FIELDS: ConditionField[] = ['path', 'method', 'header', 'user_agent', 'ip'];

const ACTIONS: ComponentAction[] = ['deny', 'challenge', 'allow'];

/** Letters, digits and "-", as a header's name is (Condition::HEADER_NAME). */
const HEADER_NAME = /^[A-Za-z0-9-]{1,64}$/;

// eslint-disable-next-line no-control-regex -- control characters are what it looks for
const CONTROL = /[\u0000-\u001f\u007f]/;

/**
 * Whether a path is written as the application sees it: no "%"-escape,
 * no empty, "." or ".." segment, no trailing "/" (RequestPath::normalize()).
 */
function routeForm(path: string): boolean {
  return !/%[0-9A-Fa-f]{2}/.test(path) && (path === '/' || path.slice(1).split('/').every((segment) => segment !== '' && segment !== '.' && segment !== '..'));
}

/** An IPv4 or IPv6 address, with a prefix length or not; the server checks it fully. */
const ADDRESS = /^[0-9A-Fa-f.:]+(\/\d{1,3})?$/;

export function blankCondition(): ComponentCondition {
  return { field: 'path', operator: 'prefix', value: '', header: null, negate: false };
}

/** A condition as the form holds it: the header's name as text, sent only for a header condition. */
type Draft = Omit<ComponentCondition, 'header'> & { header: string };

type DraftInput = Omit<ComponentInput, 'conditions'> & { conditions: Draft[] };

const toDraft = (condition: ComponentCondition): Draft => ({ ...condition, header: condition.header ?? '' });

const fromDraft = (condition: Draft): ComponentCondition => ({
  ...condition,
  value: condition.value.trim(),
  header: condition.field === 'header' ? condition.header : null,
});

/**
 * What the server would refuse, by the same field names it answers with
 * ("conditions.0.value"), so the form can say so before sending. The
 * server checks everything again.
 */
export function validateComponent(input: ComponentInput, rules: ConditionRules, i18n: I18n): Record<string, string> {
  const { t } = i18n;
  const errors: Record<string, string> = {};
  const { limits } = rules;

  if (input.name.trim() === '') errors.name = t('components.form.required');
  else if (input.name.trim().length > limits.name || CONTROL.test(input.name)) errors.name = t('components.form.nameInvalid', { max: limits.name });

  if (input.description.length > limits.description) errors.description = t('components.form.tooLong', { max: limits.description });

  if (input.conditions.length === 0) errors.conditions = t('components.form.noConditions');

  input.conditions.forEach((condition, index) => {
    const at = `conditions.${index}`;
    const value = condition.value.trim();

    if (condition.field === 'header' && !HEADER_NAME.test(condition.header ?? '')) {
      errors[`${at}.header`] = t('components.form.headerName');
    }

    if (condition.operator === 'present') {
      return;
    }

    if (value === '') {
      errors[`${at}.value`] = t('components.form.required');
    } else if (new TextEncoder().encode(value).length > limits.value || CONTROL.test(value)) {
      errors[`${at}.value`] = t('components.form.tooLong', { max: limits.value });
    } else if (condition.field === 'path' && !value.startsWith('/')) {
      errors[`${at}.value`] = t('components.form.path');
    } else if (condition.field === 'path' && !routeForm(value)) {
      errors[`${at}.value`] = t('components.form.route');
    } else if (condition.field === 'path' && (value.match(/\*/g) ?? []).length > limits.stars) {
      errors[`${at}.value`] = t('components.form.stars', { max: limits.stars });
    } else if (condition.field === 'ip' && !ADDRESS.test(value)) {
      errors[`${at}.value`] = t('components.form.ip');
    }
  });

  return errors;
}

/** The condition with $field, its operator and value reset to fit it. */
function withField(condition: Draft, field: ConditionField, rules: ConditionRules): Draft {
  const operator = rules.fields[field][0] as ConditionOperator;

  return { ...condition, field, operator, value: field === 'method' ? 'POST' : '' };
}

/** A condition in words: "Path starts with /admin", "not IP address in 10.0.0.0/8". */
export function describeCondition(condition: ComponentCondition, i18n: I18n): string {
  const { t } = i18n;
  const field = condition.field === 'header' ? t('components.field.headerNamed', { name: condition.header ?? '' }) : t(`components.field.${condition.field}` as MessageKey);
  const text = condition.operator === 'present' ? `${field} ${t('components.operator.present')}` : `${field} ${t(`components.operator.${condition.operator}` as MessageKey)} ${condition.value}`;

  return condition.negate ? t('components.negated', { condition: text }) : text;
}

function ConditionRow({
  condition,
  index,
  rules,
  errors,
  onChange,
  onRemove,
}: {
  condition: Draft;
  index: number;
  rules: ConditionRules;
  errors: Record<string, string>;
  onChange: (condition: Draft) => void;
  onRemove: (() => void) | null;
}) {
  const i18n = useI18n();
  const { t } = i18n;
  const id = useId();
  const at = `conditions.${index}`;
  const position = { number: index + 1 };
  const valueError = errors[`${at}.value`];
  const headerError = errors[`${at}.header`];
  const operatorError = errors[`${at}.operator`] ?? errors[`${at}.field`];

  return (
    <fieldset className="grid gap-3 rounded-xl border border-line bg-subtle/40 p-4 sm:grid-cols-[minmax(0,10rem)_minmax(0,10rem)_minmax(0,1fr)]">
      <legend className="px-1 text-xs font-semibold text-muted">{t('components.form.condition', position)}</legend>
      <div>
        <label htmlFor={`${id}-field`} className={labelClass}>
          {t('components.form.field')}
        </label>
        <select
          id={`${id}-field`}
          className={inputClass}
          value={condition.field}
          onChange={(event) => {
            onChange(withField(condition, event.target.value as ConditionField, rules));
          }}
        >
          {FIELDS.map((field) => (
            <option key={field} value={field}>
              {t(`components.field.${field}`)}
            </option>
          ))}
        </select>
      </div>
      <div>
        <label htmlFor={`${id}-operator`} className={labelClass}>
          {t('components.form.operator')}
        </label>
        <select
          id={`${id}-operator`}
          className={inputClass}
          value={condition.operator}
          aria-invalid={operatorError !== undefined}
          onChange={(event) => {
            const operator = event.target.value as ConditionOperator;
            onChange({ ...condition, operator, value: operator === 'present' ? '' : condition.value });
          }}
        >
          {rules.fields[condition.field].map((operator) => (
            <option key={operator} value={operator}>
              {t(`components.operator.${operator}`)}
            </option>
          ))}
        </select>
        {operatorError !== undefined && <p className={errorClass}>{operatorError}</p>}
      </div>
      <div className="grid gap-3 sm:grid-cols-2 sm:[&:has(>:only-child)]:grid-cols-1">
        {condition.field === 'header' && (
          <div>
            <label htmlFor={`${id}-header`} className={labelClass}>
              {t('components.form.header')}
            </label>
            <input
              id={`${id}-header`}
              className={`${inputClass} font-mono`}
              spellCheck={false}
              value={condition.header}
              aria-invalid={headerError !== undefined}
              aria-describedby={headerError === undefined ? undefined : `${id}-header-error`}
              onChange={(event) => {
                onChange({ ...condition, header: event.target.value });
              }}
            />
            {headerError !== undefined && (
              <p id={`${id}-header-error`} className={errorClass}>
                {headerError}
              </p>
            )}
          </div>
        )}
        {condition.operator !== 'present' && (
          <div>
            <label htmlFor={`${id}-value`} className={labelClass}>
              {t('components.form.value')}
            </label>
            {condition.field === 'method' ? (
              <select
                id={`${id}-value`}
                className={inputClass}
                value={condition.value}
                aria-describedby={`${id}-value-hint`}
                onChange={(event) => {
                  onChange({ ...condition, value: event.target.value });
                }}
              >
                {rules.methods.map((method) => (
                  <option key={method} value={method}>
                    {method}
                  </option>
                ))}
              </select>
            ) : (
              <input
                id={`${id}-value`}
                className={`${inputClass} font-mono`}
                spellCheck={false}
                value={condition.value}
                maxLength={rules.limits.value}
                aria-invalid={valueError !== undefined}
                aria-describedby={`${id}-value-hint${valueError === undefined ? '' : ` ${id}-value-error`}`}
                onChange={(event) => {
                  onChange({ ...condition, value: event.target.value });
                }}
              />
            )}
            <p id={`${id}-value-hint`} className={hintClass}>
              {t(`components.hint.${condition.field === 'path' ? condition.operator : condition.field}` as MessageKey, { max: rules.limits.stars })}
            </p>
            {valueError !== undefined && (
              <p id={`${id}-value-error`} className={errorClass}>
                {valueError}
              </p>
            )}
          </div>
        )}
      </div>
      <div className="flex flex-wrap items-center justify-between gap-3 sm:col-span-3">
        <label className="flex items-center gap-2.5 text-sm text-ink">
          <input
            type="checkbox"
            className="size-4 shrink-0 rounded accent-brand-from"
            checked={condition.negate}
            onChange={(event) => {
              onChange({ ...condition, negate: event.target.checked });
            }}
          />
          {t('components.form.negate')}
        </label>
        {onRemove !== null && (
          <Button small onClick={onRemove} aria-label={t('components.form.removeCondition', position)}>
            {t('components.form.remove')}
          </Button>
        )}
      </div>
    </fieldset>
  );
}

/**
 * Builds a component, or changes one: its name, what it is for, the
 * conditions a request must meet (all of them, or any), and what then
 * happens to the request. Checked here as the server checks it.
 */
export function ComponentForm({
  component,
  rules,
  version,
  name,
  onSaved,
  onCancel,
}: {
  /** The component to change; none builds a new one. */
  component: PipelineComponent | null;
  rules: ConditionRules;
  /** The pipeline's version as loaded: a change to it made since answers 409. */
  version: string;
  /** A stage's name, for the order check's findings. */
  name: (id: string) => string;
  onSaved: (saved: PipelineComponent) => void;
  onCancel: () => void;
}) {
  const i18n = useI18n();
  const { t } = i18n;
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [input, setInput] = useState<DraftInput>({
    name: component?.name ?? '',
    description: component?.description ?? '',
    match: component?.match ?? 'all',
    action: component?.action ?? 'deny',
    conditions: (component?.conditions ?? [blankCondition()]).map(toDraft),
  });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [failure, setFailure] = useState<string | null>(null);
  const [refusal, setRefusal] = useState<OrderFinding[]>([]);

  const save = useMutation({
    mutationFn: (body: ComponentInput) => (component === null ? api.createComponent(body) : api.updateComponent(component.id, body, version)),
    onSuccess: (result) => {
      onSaved(result.data);
    },
    onError: (error) => {
      const findings = error instanceof ApiError ? ((error.payload as { findings?: OrderFinding[] } | null)?.findings ?? []) : [];
      setRefusal(findings);

      if (error instanceof ApiError && error.status === 409) {
        // Changed by someone else: load it again, then this can be saved again.
        setFailure(t('components.stale'));
        void queries.invalidateQueries({ queryKey: keys.pipeline });
      } else if (error instanceof ApiError && error.status === 422) {
        setErrors(findings.length > 0 ? {} : Object.fromEntries(Object.entries(error.errors).map(([field, messages]) => [field, messages.join(' ')])));
        setFailure(findings.length > 0 ? t('components.form.refused') : t('components.form.errors'));
      } else {
        setFailure(errorMessage(error));
      }
    },
  });

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    const body = { ...input, name: input.name.trim(), conditions: input.conditions.map(fromDraft) };
    const found = validateComponent(body, rules, i18n);
    setErrors(found);

    setRefusal([]);

    if (Object.keys(found).length > 0) {
      setFailure(t('components.form.errors'));
      return;
    }

    setFailure(null);
    save.mutate(body);
  };

  const setCondition = (index: number, condition: Draft) => {
    setInput({ ...input, conditions: input.conditions.map((other, at) => (at === index ? condition : other)) });
  };

  return (
    <form onSubmit={submit} noValidate aria-label={component === null ? t('components.form.newTitle') : t('components.form.editTitle', { name: component.name })} className="grid gap-5">
      <div aria-live="polite" className="empty:hidden">
        {failure !== null && (
          <div className="grid gap-3">
            <Notice tone="error">{failure}</Notice>
            {refusal.length > 0 && <Findings findings={refusal} name={name} />}
          </div>
        )}
      </div>
      <div className="grid gap-5 sm:grid-cols-2">
        <div>
          <label htmlFor={`${id}-name`} className={labelClass}>
            {t('components.form.name')}
          </label>
          <input
            id={`${id}-name`}
            className={inputClass}
            value={input.name}
            maxLength={rules.limits.name}
            aria-invalid={errors.name !== undefined}
            aria-describedby={errors.name === undefined ? `${id}-name-hint` : `${id}-name-hint ${id}-name-error`}
            onChange={(event) => {
              setInput({ ...input, name: event.target.value });
            }}
          />
          <p id={`${id}-name-hint`} className={hintClass}>
            {t('components.form.nameHint')}
          </p>
          {errors.name !== undefined && (
            <p id={`${id}-name-error`} className={errorClass}>
              {errors.name}
            </p>
          )}
        </div>
        <div>
          <label htmlFor={`${id}-action`} className={labelClass}>
            {t('components.form.action')}
          </label>
          <select
            id={`${id}-action`}
            className={inputClass}
            value={input.action}
            aria-describedby={`${id}-action-hint`}
            onChange={(event) => {
              setInput({ ...input, action: event.target.value as ComponentAction });
            }}
          >
            {ACTIONS.map((action) => (
              <option key={action} value={action}>
                {t(`components.do.${action}`)}
              </option>
            ))}
          </select>
          <p id={`${id}-action-hint`} className={hintClass}>
            {t(`components.doHint.${input.action}`)}
          </p>
        </div>
      </div>
      <div>
        <label htmlFor={`${id}-description`} className={labelClass}>
          {t('components.form.description')}
        </label>
        <textarea
          id={`${id}-description`}
          rows={2}
          className={inputClass}
          value={input.description}
          maxLength={rules.limits.description}
          aria-invalid={errors.description !== undefined}
          aria-describedby={errors.description === undefined ? undefined : `${id}-description-error`}
          onChange={(event) => {
            setInput({ ...input, description: event.target.value });
          }}
        />
        {errors.description !== undefined && (
          <p id={`${id}-description-error`} className={errorClass}>
            {errors.description}
          </p>
        )}
      </div>
      <fieldset>
        <legend className={labelClass}>{t('components.form.match')}</legend>
        <div className="flex flex-wrap gap-5">
          {(['all', 'any'] as const).map((match) => (
            <label key={match} className="flex items-center gap-2.5 text-sm text-ink">
              <input
                type="radio"
                name={`${id}-match`}
                className="size-4 accent-brand-from"
                checked={input.match === match}
                onChange={() => {
                  setInput({ ...input, match });
                }}
              />
              {t(`components.match.${match}`)}
            </label>
          ))}
        </div>
      </fieldset>
      <div className="grid gap-3">
        {input.conditions.map((condition, index) => (
          <ConditionRow
            // A condition has no id of its own: its place is what the errors name.
            key={index}
            condition={condition}
            index={index}
            rules={rules}
            errors={errors}
            onChange={(next) => {
              setCondition(index, next);
            }}
            onRemove={
              input.conditions.length > 1
                ? () => {
                    setInput({ ...input, conditions: input.conditions.filter((_, at) => at !== index) });
                  }
                : null
            }
          />
        ))}
        {errors.conditions !== undefined && <p className={errorClass}>{errors.conditions}</p>}
        <div>
          <Button
            small
            disabled={input.conditions.length >= rules.limits.conditions}
            onClick={() => {
              setInput({ ...input, conditions: [...input.conditions, toDraft(blankCondition())] });
            }}
          >
            {t('components.form.addCondition')}
          </Button>
        </div>
      </div>
      <div className="flex flex-wrap justify-end gap-3">
        <Button onClick={onCancel}>{t('common.cancel')}</Button>
        <Button type="submit" variant="primary" disabled={save.isPending}>
          {component === null ? t('components.form.create') : t('components.form.save')}
        </Button>
      </div>
    </form>
  );
}
