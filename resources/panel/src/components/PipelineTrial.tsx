import { useMutation } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import type { Arrangement, TrialBan, TrialInput, TrialResult } from '../api/types';
import { useI18n, type I18n } from '../i18n';
import { Badge, Button, Card, errorClass, hintClass, inputClass, labelClass, Notice, useErrorMessage, type Tone } from './ui';

const OUTCOME_TONE: Record<TrialResult['steps'][number]['outcome'], Tone> = {
  decided: 'bad',
  passed: 'good',
  skipped: 'warn',
  off: 'neutral',
  not_reached: 'neutral',
};

/**
 * "Name: value" on each line, as a request shows its headers; a line
 * without a colon is left out.
 */
export function parseHeaders(text: string): Record<string, string> {
  const headers: Record<string, string> = {};

  for (const line of text.split('\n')) {
    const colon = line.indexOf(':');

    if (colon > 0) {
      headers[line.slice(0, colon).trim()] = line.slice(colon + 1).trim();
    }
  }

  return headers;
}

/**
 * The ban the deciding stage would ask for: at once, or once the address
 * has made enough such requests within the window.
 */
export function banText(ban: TrialBan, { t }: I18n): string {
  if (ban.after > 1 && ban.within !== null) {
    return ban.seconds === null
      ? t('components.trial.banForGoodAfter', { after: ban.after, within: ban.within })
      : t('components.trial.banAfter', { seconds: ban.seconds, after: ban.after, within: ban.within });
  }

  return ban.seconds === null ? t('components.trial.banForGood') : t('components.trial.ban', { seconds: ban.seconds });
}

/**
 * A dry run: which stage would decide a request like this one, and why.
 * Only the stages checked in memory run; the others are skipped, so a
 * try counts nothing, stores nothing and looks nothing up.
 */
export function PipelineTrial({ draft, name, methods }: { draft: Arrangement | null; name: (id: string) => string; methods: string[] }) {
  const i18n = useI18n();
  const { t } = i18n;
  const api = useApi();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [form, setForm] = useState({ ip: '', method: 'GET', path: '/', user_agent: '', headers: '' });
  const [useDraft, setUseDraft] = useState(true);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  const trial = useMutation({
    mutationFn: (input: TrialInput) => api.trialPipeline(input),
    onSuccess: () => {
      setErrors({});
    },
    onError: (error) => {
      setErrors(error instanceof ApiError ? error.errors : {});
    },
  });

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    const tryDraft = draft !== null && useDraft;

    trial.mutate({
      ip: form.ip.trim(),
      method: form.method,
      path: form.path.trim(),
      user_agent: form.user_agent,
      headers: parseHeaders(form.headers),
      ...(tryDraft ? draft : {}),
    });
  };

  const field = (key: 'ip' | 'path' | 'user_agent', label: string, hint?: string) => (
    <div>
      <label htmlFor={`${id}-${key}`} className={labelClass}>
        {label}
      </label>
      <input
        id={`${id}-${key}`}
        className={`${inputClass} font-mono`}
        spellCheck={false}
        value={form[key]}
        aria-invalid={errors[key] !== undefined}
        aria-describedby={`${hint === undefined ? '' : `${id}-${key}-hint `}${id}-${key}-error`}
        onChange={(event) => {
          setForm({ ...form, [key]: event.target.value });
        }}
      />
      {hint !== undefined && (
        <p id={`${id}-${key}-hint`} className={hintClass}>
          {hint}
        </p>
      )}
      <p id={`${id}-${key}-error`} className={`${errorClass} empty:hidden`}>
        {errors[key]?.[0]}
      </p>
    </div>
  );

  const result = trial.data;
  const invalid = trial.error instanceof ApiError && trial.error.status === 422;

  return (
    <Card title={t('components.trial.title')} intro={t('components.trial.intro')}>
      <form onSubmit={submit} noValidate aria-label={t('components.trial.title')} className="grid gap-4">
        <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem_minmax(0,1fr)]">
          {field('ip', t('components.trial.ip'), t('rules.ipHint'))}
          <div>
            <label htmlFor={`${id}-method`} className={labelClass}>
              {t('components.trial.method')}
            </label>
            <select
              id={`${id}-method`}
              className={inputClass}
              value={form.method}
              onChange={(event) => {
                setForm({ ...form, method: event.target.value });
              }}
            >
              {methods.map((method) => (
                <option key={method} value={method}>
                  {method}
                </option>
              ))}
            </select>
          </div>
          {field('path', t('components.trial.path'))}
        </div>
        {field('user_agent', t('components.trial.userAgent'))}
        <div>
          <label htmlFor={`${id}-headers`} className={labelClass}>
            {t('components.trial.headers')}
          </label>
          <textarea
            id={`${id}-headers`}
            rows={3}
            className={`${inputClass} font-mono`}
            spellCheck={false}
            value={form.headers}
            aria-invalid={errors.headers !== undefined}
            aria-describedby={`${id}-headers-hint ${id}-headers-error`}
            onChange={(event) => {
              setForm({ ...form, headers: event.target.value });
            }}
          />
          <p id={`${id}-headers-hint`} className={hintClass}>
            {t('components.trial.headersHint')}
          </p>
          <p id={`${id}-headers-error`} className={`${errorClass} empty:hidden`}>
            {errors.headers?.[0]}
          </p>
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3">
          {draft !== null ? (
            <label className="flex items-center gap-2.5 text-sm text-ink">
              <input
                type="checkbox"
                className="size-4 shrink-0 rounded accent-brand-from"
                checked={useDraft}
                onChange={(event) => {
                  setUseDraft(event.target.checked);
                }}
              />
              {t('components.trial.draft')}
            </label>
          ) : (
            <span />
          )}
          <Button type="submit" variant="primary" disabled={trial.isPending}>
            {t('components.trial.run')}
          </Button>
        </div>
      </form>
      <div aria-live="polite" className="mt-5 grid gap-4 empty:mt-0">
        {trial.error !== null && <Notice tone="error">{invalid ? t('components.trial.invalid') : errorMessage(trial.error)}</Notice>}
        {result !== undefined && (
          <>
            <Notice tone={result.stage === null ? 'success' : 'error'}>
              {result.stage === null
                ? t('components.trial.through')
                : t('components.trial.decided', {
                    action: t(`action.${result.verdict.action}`),
                    stage: name(result.stage),
                    reason: result.verdict.reason === null ? t('common.none') : (i18n.maybe(`reason.${result.verdict.reason}`) ?? result.verdict.reason),
                  })}
            </Notice>
            {result.verdict.ban !== null && <p className="text-sm text-muted">{banText(result.verdict.ban, i18n)}</p>}
            {result.skipped.length > 0 && <p className="text-sm text-muted">{t('components.trial.skipped', { stages: result.skipped.map(name).join(', ') })}</p>}
            <ol className="grid gap-2" aria-label={t('components.trial.steps')}>
              {result.steps.map((step, index) => (
                <li key={step.stage} className="flex flex-wrap items-center gap-3 text-sm">
                  <span className="w-6 text-right text-muted tabular-nums">{index + 1}</span>
                  <span className="min-w-0 flex-1 font-medium text-ink">{name(step.stage)}</span>
                  <Badge tone={OUTCOME_TONE[step.outcome]}>{t(`components.outcome.${step.outcome}`)}</Badge>
                </li>
              ))}
            </ol>
          </>
        )}
      </div>
    </Card>
  );
}
