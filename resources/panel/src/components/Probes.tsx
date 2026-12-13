import { useMutation, useQuery } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys } from '../api/queries';
import type { ProbeCatalogue, ProbeTestInput, ProbeTestResult } from '../api/types';
import { useI18n, type I18n } from '../i18n';
import { Badge, Button, ErrorNotice, errorClass, hintClass, inputClass, labelClass, Loading, Notice, useErrorMessage } from './ui';

/** A group's label: its choice's, as the groups setting shows it, or its name. */
export function groupLabel(group: string, i18n: I18n): string {
  return i18n.maybe(`choice.${group}`) ?? group;
}

/** The groups of the catalogue, each with its patterns and whether it is on, and whether the stage is. */
function Catalogue({ catalogue }: { catalogue: ProbeCatalogue }) {
  const i18n = useI18n();
  const { t } = i18n;

  return (
    <div className="grid gap-3">
      {!catalogue.enabled && <Notice tone="error">{t('probes.off')}</Notice>}
      <ul className="grid gap-2" aria-label={t('probes.groups')}>
        {catalogue.groups.map((group) => (
          <li key={group.name}>
            <details className="rounded-lg border border-line px-3 py-2">
              <summary className="flex cursor-pointer flex-wrap items-center gap-2 text-sm text-ink">
                <span className="font-medium">{groupLabel(group.name, i18n)}</span>
                <Badge tone={group.enabled ? 'good' : 'neutral'}>{group.enabled ? t('dashboard.on') : t('dashboard.off')}</Badge>
                <span className="text-xs text-muted">{t('probes.count', { count: group.patterns.length })}</span>
              </summary>
              <ul className="mt-2 grid gap-1 font-mono text-xs break-all text-ink" aria-label={t('probes.patterns', { group: groupLabel(group.name, i18n) })}>
                {group.patterns.map((pattern) => (
                  <li key={pattern}>{pattern}</li>
                ))}
              </ul>
            </details>
          </li>
        ))}
      </ul>
      <p className="text-xs text-muted">{t('probes.own', { custom: catalogue.custom.length, exceptions: catalogue.exceptions.length })}</p>
    </div>
  );
}

/** What the test found, in words. */
function outcome(result: ProbeTestResult, i18n: I18n): string {
  const { t } = i18n;

  if (result.route !== null) {
    return t(result.lookup ? 'probes.result.lookup' : 'probes.result.route', { path: result.path, route: result.route });
  }

  if (result.exception !== null) {
    return t('probes.result.exception', { path: result.path, exception: result.exception });
  }

  if (result.match !== null && !result.enabled) {
    return t('probes.result.off', { path: result.path, group: groupLabel(result.match.group, i18n), pattern: result.match.pattern });
  }

  if (result.match !== null) {
    return t('probes.result.probe', { path: result.path, group: groupLabel(result.match.group, i18n), pattern: result.match.pattern });
  }

  return t('probes.result.none', { path: result.path });
}

/** Whether the scanner probes stage takes a path for a probe, against the settings saved. */
function ProbeTester({ methods }: { methods: string[] }) {
  const i18n = useI18n();
  const { t } = i18n;
  const api = useApi();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [path, setPath] = useState('/.env');
  const [method, setMethod] = useState('GET');

  const test = useMutation({
    mutationFn: (input: ProbeTestInput) => api.testProbe(input),
  });

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    test.mutate({ path: path.trim(), method });
  };

  const invalid = test.error instanceof ApiError && test.error.status === 422 ? test.error.field('path') : undefined;
  const result = test.data;

  return (
    <form onSubmit={submit} noValidate aria-label={t('probes.test')} className="grid gap-3">
      <div className="grid gap-3 sm:grid-cols-[8rem_minmax(0,1fr)]">
        <div>
          <label htmlFor={`${id}-method`} className={labelClass}>
            {t('components.trial.method')}
          </label>
          <select
            id={`${id}-method`}
            className={inputClass}
            value={method}
            onChange={(event) => {
              setMethod(event.target.value);
            }}
          >
            {methods.map((name) => (
              <option key={name} value={name}>
                {name}
              </option>
            ))}
          </select>
        </div>
        <div>
          <label htmlFor={`${id}-path`} className={labelClass}>
            {t('components.trial.path')}
          </label>
          <input
            id={`${id}-path`}
            className={`${inputClass} font-mono`}
            spellCheck={false}
            value={path}
            aria-invalid={invalid !== undefined}
            aria-describedby={`${id}-hint ${id}-error`}
            onChange={(event) => {
              setPath(event.target.value);
            }}
          />
          <p id={`${id}-hint`} className={hintClass}>
            {t('probes.pathHint')}
          </p>
          <p id={`${id}-error`} className={`${errorClass} empty:hidden`}>
            {invalid}
          </p>
        </div>
      </div>
      <div className="flex justify-end">
        <Button type="submit" small variant="primary" disabled={test.isPending}>
          {t('probes.run')}
        </Button>
      </div>
      <div aria-live="polite" className="empty:hidden">
        {test.error !== null && <Notice tone="error">{invalid !== undefined ? t('components.trial.invalid') : errorMessage(test.error)}</Notice>}
        {result !== undefined && <Notice tone={result.probe && result.enabled ? 'error' : 'success'}>{outcome(result, i18n)}</Notice>}
      </div>
    </form>
  );
}

/**
 * The scanner probes stage's catalogue, as the configuration gives it
 * and the settings switch its groups off, and a tester for a path. Shown on
 * that stage's card of the Components page.
 */
export function Probes({ methods }: { methods: string[] }) {
  const { t } = useI18n();
  const api = useApi();
  const catalogue = useQuery({ queryKey: keys.probes, queryFn: () => api.probes() });

  return (
    <details className="mt-4 rounded-xl border border-line px-4 py-3">
      <summary className="cursor-pointer text-sm font-semibold text-ink">{t('probes.title')}</summary>
      <div className="mt-3 grid gap-5">
        <p className="text-sm text-muted">{t('probes.intro')}</p>
        {catalogue.data !== undefined ? (
          <Catalogue catalogue={catalogue.data} />
        ) : catalogue.isError ? (
          <ErrorNotice
            error={catalogue.error}
            onRetry={() => {
              void catalogue.refetch();
            }}
          />
        ) : (
          <Loading />
        )}
        <div className="grid gap-2">
          <h4 className="text-sm font-semibold text-ink">{t('probes.test')}</h4>
          <p className="text-xs text-muted">{t('probes.testIntro')}</p>
          <ProbeTester methods={methods} />
        </div>
      </div>
    </details>
  );
}
