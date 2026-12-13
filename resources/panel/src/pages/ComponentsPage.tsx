import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState, type ReactNode, type SyntheticEvent } from 'react';
import { Navigate, NavLink, useParams } from 'react-router';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys, usePipeline } from '../api/queries';
import type { Arrangement, BrokenComponent, OrderFinding, Pipeline, PipelineComponent, PipelineStage, Setting, SettingValue } from '../api/types';
import { useCan } from '../auth';
import { ComponentForm, describeCondition } from '../components/ComponentForm';
import { Findings } from '../components/Findings';
import { Glyph } from '../components/icons';
import { PageHeading } from '../components/Layout';
import { PipelineTrial } from '../components/PipelineTrial';
import { Probes } from '../components/Probes';
import { changedValues, SettingField, switchClass, withDraft, type Raw } from '../components/SettingField';
import { Badge, Button, Card, cardClass, Confirm, ErrorNotice, Loading, Notice, useErrorMessage } from '../components/ui';
import { useI18n, type I18n } from '../i18n';

/** The built-in stage whose card shows its catalogue and a path tester. */
const PROBES = 'probes';

/** The order and switches a pipeline runs with. */
function arrangementOf(pipeline: Pipeline): Arrangement {
  return {
    order: pipeline.stages.map((stage) => stage.id),
    disabled: pipeline.stages.filter((stage) => !stage.enabled).map((stage) => stage.id),
  };
}

function sameArrangement(a: Arrangement, b: Arrangement): boolean {
  return JSON.stringify(a) === JSON.stringify(b);
}

/**
 * The order being edited, fitted to the pipeline as it now stands: a
 * stage that is gone is dropped, and one added meanwhile (a component
 * just built) is put after the stage before it in the saved order, with
 * its saved switch. So the draft always names every stage once, as the
 * server asks.
 */
function reconcile(draft: Arrangement, saved: Arrangement): Arrangement {
  const known = new Set(saved.order);
  const drafted = new Set(draft.order);
  const order = draft.order.filter((id) => known.has(id));

  saved.order.forEach((id, index) => {
    if (!drafted.has(id)) {
      const before = saved.order[index - 1];
      order.splice(before === undefined ? 0 : order.indexOf(before) + 1, 0, id);
    }
  });

  const off = new Set([...draft.disabled, ...saved.disabled.filter((id) => !drafted.has(id))]);

  return { order, disabled: order.filter((id) => off.has(id)) };
}

/** Whether the pipeline was changed by someone else since it was loaded (or is being saved now). */
function isStale(error: unknown): boolean {
  return error instanceof ApiError && error.status === 409;
}

/**
 * Deleting a component, sent with the pipeline's version; when someone
 * else changed the pipeline meanwhile (409), it is loaded again.
 */
function useDelete(id: number, version: string, onDeleted: () => void) {
  const api = useApi();
  const queries = useQueryClient();

  return useMutation({
    mutationFn: () => api.deleteComponent(id, version),
    onSuccess: onDeleted,
    onError: async (error) => {
      if (isStale(error)) {
        await queries.invalidateQueries({ queryKey: keys.pipeline });
      }
    },
  });
}

/** An API error in words: what the server refused, else the usual message. */
function refusalOf(error: unknown, field: string, fallback: (error: unknown) => string): string {
  return error instanceof ApiError && error.status === 422 ? (error.field(field) ?? error.message) : fallback(error);
}

/**
 * A stage's name in the panel's language: Shieldon's own from the
 * dictionary, an app's from what its stage says, a component's as named.
 */
export function stageName(stage: PipelineStage, i18n: I18n): string {
  return (
    (stage.source === 'builtin' ? i18n.maybe(`stage.${stage.id}.name`) : undefined) ?? stage.translations[i18n.locale]?.name ?? stage.name
  );
}

function stageDescription(stage: PipelineStage, i18n: I18n): string {
  return (
    (stage.source === 'builtin' ? i18n.maybe(`stage.${stage.id}.description`) : undefined) ??
    stage.translations[i18n.locale]?.description ??
    stage.description
  );
}

/** How the pipeline works, above it. */
function HowItWorks() {
  const { t } = useI18n();

  return (
    <Card title={t('components.how.title')} className="mb-5">
      <ul className="grid gap-2 text-sm text-ink sm:grid-cols-2">
        {(['order', 'kinds', 'components', 'config'] as const).map((point) => (
          <li key={point} className="flex gap-2.5">
            <Glyph name="check" className="mt-0.5 size-4 shrink-0 text-accent" />
            <span>{t(`components.how.${point}`)}</span>
          </li>
        ))}
      </ul>
    </Card>
  );
}

/**
 * A stage's options: the settings that are its own, saved from its card
 * as on the Settings page (settings:update).
 */
function StageOptions({ settings, canSave }: { settings: Setting[]; canSave: boolean }) {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const [drafts, setDrafts] = useState<Record<string, Raw>>({});
  const [forget, setForget] = useState<string[]>([]);
  const [invalid, setInvalid] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);

  const save = useMutation({
    mutationFn: (change: { values: Record<string, SettingValue>; forget: string[] }) => api.updateSettings(change.values, change.forget),
    onSuccess: (result) => {
      queries.setQueryData(keys.settings, result);
      // The probes' catalogue says which groups are on.
      void queries.invalidateQueries({ queryKey: keys.probes });
      setDrafts({});
      setForget([]);
      setInvalid(null);
      setMessage({ tone: 'success', text: t('settings.saved') });
    },
    onError: (error) => {
      const refused = error instanceof ApiError && error.status === 422;
      setInvalid(refused ? error : null);
      setMessage({ tone: 'error', text: refused ? t('settings.errors') : errorMessage(error) });
    },
  });

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    const values = changedValues(settings, drafts, forget);

    if (Object.keys(values).length === 0 && forget.length === 0) {
      setMessage({ tone: 'success', text: t('settings.nothing') });
      return;
    }

    setMessage(null);
    save.mutate({ values, forget });
  };

  return (
    <form onSubmit={submit} noValidate className="mt-3 grid gap-4">
      <div aria-live="polite" className="empty:hidden">
        {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
      </div>
      <fieldset disabled={!canSave} className="grid min-w-0 gap-5 sm:grid-cols-2">
        {settings.map((setting) => (
          <SettingField
            key={setting.key}
            setting={setting}
            raw={drafts[setting.key]}
            forgotten={forget.includes(setting.key)}
            error={invalid?.field(setting.key)}
            onChange={(raw) => {
              setDrafts(withDraft(drafts, setting.key, raw));
            }}
            onForget={(yes) => {
              setForget(yes ? [...forget, setting.key] : forget.filter((key) => key !== setting.key));
            }}
          />
        ))}
      </fieldset>
      {canSave && (
        <div className="flex justify-end">
          <Button type="submit" small variant="primary" disabled={save.isPending}>
            {t('components.saveOptions')}
          </Button>
        </div>
      )}
    </form>
  );
}

interface CardProps {
  stage: PipelineStage;
  /** The pipeline's version as loaded, sent with a delete. */
  version: string;
  position: number;
  count: number;
  enabled: boolean;
  /** Whether its switch was set here, against the configuration. */
  overridden: boolean;
  component: PipelineComponent | undefined;
  settings: Setting[];
  canArrange: boolean;
  canSaveOptions: boolean;
  canEdit: boolean;
  canDelete: boolean;
  onMove: (delta: -1 | 1) => void;
  onToggle: () => void;
  onEdit: (component: PipelineComponent) => void;
  onDeleted: () => void;
  buttonRef: (direction: 'up' | 'down', button: HTMLButtonElement | null) => void;
  /** What the stage shows of its own below its options. */
  children?: ReactNode;
}

function StageCard({
  stage,
  position,
  count,
  enabled,
  overridden,
  version,
  component,
  settings,
  canArrange,
  canSaveOptions,
  canEdit,
  canDelete,
  onMove,
  onToggle,
  onEdit,
  onDeleted,
  buttonRef,
  children,
}: CardProps) {
  const i18n = useI18n();
  const { t } = i18n;
  const errorMessage = useErrorMessage();
  const [confirming, setConfirming] = useState(false);
  const name = stageName(stage, i18n);
  const headingId = `stage-${stage.id.replace(/[^A-Za-z0-9_-]/g, '-')}`;

  const remove = useDelete(component?.id ?? 0, version, onDeleted);

  return (
    <li aria-labelledby={headingId} className={`${cardClass} p-5 sm:p-6 ${enabled ? '' : 'bg-subtle/60'}`}>
      <div className="flex flex-wrap items-start gap-4">
        <span
          className={`grid size-9 shrink-0 place-items-center rounded-xl text-sm font-semibold tabular-nums ${
            enabled ? 'bg-accent-soft text-accent-ink' : 'bg-field/40 text-muted'
          }`}
        >
          <span aria-hidden="true">{position}</span>
          <span className="sr-only">{t('components.position', { position, count })}</span>
        </span>
        <div className="min-w-0 flex-1">
          <h3 id={headingId} className="text-base font-semibold text-ink">
            {name}
          </h3>
          <div className="mt-1.5 flex flex-wrap gap-1.5">
            <Badge tone={stage.kind === 'filter' ? 'warn' : 'info'}>{t(`components.kind.${stage.kind}`)}</Badge>
            {stage.source !== 'builtin' && <Badge>{t(`components.source.${stage.source}`)}</Badge>}
            {stage.cost !== null && <Badge>{t(`components.cost.${stage.cost}`)}</Badge>}
            {!stage.described && <Badge tone="warn">{t('components.undescribed')}</Badge>}
            {overridden && <Badge tone="info">{t('components.overridden')}</Badge>}
          </div>
        </div>
        <div className="flex items-center gap-2">
          <label className="flex items-center gap-2 text-sm font-semibold text-ink">
            <input
              type="checkbox"
              className={switchClass}
              checked={enabled}
              disabled={!canArrange}
              aria-label={t('components.switch', { name })}
              onChange={onToggle}
            />
            <span aria-hidden="true">{enabled ? t('dashboard.on') : t('dashboard.off')}</span>
          </label>
          <Button
            small
            ref={(button) => {
              buttonRef('up', button);
            }}
            disabled={!canArrange || position === 1}
            aria-label={t('components.moveUp', { name })}
            onClick={() => {
              onMove(-1);
            }}
          >
            <Glyph name="up" className="size-4" />
          </Button>
          <Button
            small
            ref={(button) => {
              buttonRef('down', button);
            }}
            disabled={!canArrange || position === count}
            aria-label={t('components.moveDown', { name })}
            onClick={() => {
              onMove(1);
            }}
          >
            <Glyph name="down" className="size-4" />
          </Button>
        </div>
      </div>
      <p className="mt-3 text-sm text-ink">{stageDescription(stage, i18n)}</p>
      {stage.verdicts.length > 0 && (
        <p className="mt-2 text-xs text-muted">
          {t('components.verdicts', { verdicts: stage.verdicts.map((verdict) => t(`action.${verdict}`)).join(', ') })}
        </p>
      )}
      {stage.class !== null && stage.source !== 'builtin' && <p className="mt-1 font-mono text-xs break-all text-muted">{stage.class}</p>}
      {component !== undefined && (
        <div className="mt-3 grid gap-3">
          <ul className="grid gap-1 text-sm text-ink">
            <li className="text-xs font-semibold text-muted">{t(`components.match.${component.match}`)}</li>
            {component.conditions.map((condition, index) => (
              <li key={index} className="font-mono text-xs">
                {describeCondition(condition, i18n)}
              </li>
            ))}
          </ul>
          <p className="text-sm text-ink">{t(`components.then.${component.action}`)}</p>
          {confirming ? (
            <Confirm
              label={t('components.delete', { name })}
              pending={remove.isPending}
              onConfirm={() => {
                remove.mutate();
              }}
              onCancel={() => {
                setConfirming(false);
              }}
            >
              {t('components.deleteConfirm', { name })}
            </Confirm>
          ) : (
            (canEdit || canDelete) && (
              <div className="flex flex-wrap gap-2">
                {canEdit && (
                  <Button
                    small
                    onClick={() => {
                      onEdit(component);
                    }}
                  >
                    {t('common.edit')}
                  </Button>
                )}
                {canDelete && (
                  <Button
                    small
                    onClick={() => {
                      setConfirming(true);
                    }}
                  >
                    {t('action.delete')}
                  </Button>
                )}
              </div>
            )
          )}
          {remove.isError && <Notice tone="error">{errorMessage(remove.error)}</Notice>}
        </div>
      )}
      {settings.length > 0 && (
        <details className="mt-4 rounded-xl border border-line px-4 py-3">
          <summary className="cursor-pointer text-sm font-semibold text-ink">{t('components.options', { count: settings.length })}</summary>
          <StageOptions settings={settings} canSave={canSaveOptions} />
        </details>
      )}
      {children}
    </li>
  );
}

/**
 * A stored component that does not fit (a row edited by hand): left out
 * of the pipeline, and of every request while it is switched off; while
 * it is switched on, every request fails. Deleting it is the way out.
 */
function BrokenNotice({
  broken,
  version,
  canDelete,
  onDeleted,
}: {
  broken: BrokenComponent;
  version: string;
  canDelete: boolean;
  onDeleted: () => void;
}) {
  const { t } = useI18n();
  const errorMessage = useErrorMessage();
  const [confirming, setConfirming] = useState(false);
  const remove = useDelete(broken.id, version, onDeleted);

  return (
    <Notice tone="error">
      <p>{t(broken.enabled ? 'components.broken.on' : 'components.broken.off', { stage: broken.stage })}</p>
      <p className="mt-1 font-mono text-xs break-all">{broken.message}</p>
      {canDelete &&
        (confirming ? (
          <div className="mt-2">
            <Confirm
              label={t('components.delete', { name: broken.stage })}
              pending={remove.isPending}
              onConfirm={() => {
                remove.mutate();
              }}
              onCancel={() => {
                setConfirming(false);
              }}
            >
              {t('components.broken.confirm', { stage: broken.stage })}
            </Confirm>
          </div>
        ) : (
          <Button
            small
            className="mt-2"
            onClick={() => {
              setConfirming(true);
            }}
          >
            {t('components.delete', { name: broken.stage })}
          </Button>
        ))}
      {remove.isError && <p className="mt-2">{errorMessage(remove.error)}</p>}
    </Notice>
  );
}

const TABS = ['about'] as const;

type Tab = 'pipeline' | (typeof TABS)[number];

const tabClass = ({ isActive }: { isActive: boolean }) =>
  `-mb-px inline-flex shrink-0 items-center gap-2 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-semibold transition-colors ${
    isActive ? 'border-accent text-accent-ink' : 'border-transparent text-muted hover:border-line hover:text-ink'
  }`;

function PipelineEditor({ pipeline, tab }: { pipeline: Pipeline; tab: Tab }) {
  const i18n = useI18n();
  const { t } = i18n;
  const api = useApi();
  const can = useCan();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const canArrange = can('components:update');
  const canView = can('settings:view');
  const saved = arrangementOf(pipeline);
  const [stored, setDraft] = useState<Arrangement | null>(null);
  // Counted, so the same words said twice are read out twice.
  const [announcement, setAnnounced] = useState({ text: '', count: 0 });
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
  const [refusal, setRefusal] = useState<OrderFinding[] | null>(null);
  const [editing, setEditing] = useState<PipelineComponent | 'new' | null>(null);
  const [resetting, setResetting] = useState(false);
  const buttons = useRef(new Map<string, HTMLButtonElement>());
  // The button to focus once a move is drawn ("<id>:up").
  const focus = useRef<string | null>(null);
  const fitted = stored === null ? null : reconcile(stored, saved);
  const draft = fitted === null || sameArrangement(fitted, saved) ? null : fitted;
  const current = draft ?? saved;
  const overridden = new Set([...pipeline.overrides.enabled, ...pipeline.overrides.disabled]);
  // Components are off unless switched on here: a reset switches them off.
  const switchedOff = pipeline.overrides.enabled.filter((id) => id.startsWith('component:')).length;
  const announce = (text: string) => {
    setAnnounced((before) => ({ text, count: before.count + 1 }));
  };
  const byId = new Map(pipeline.stages.map((stage) => [stage.id, stage]));
  const stages = current.order.map((id) => byId.get(id)).filter((stage) => stage !== undefined);
  const name = (id: string) => {
    const stage = byId.get(id);
    return stage === undefined ? id : stageName(stage, i18n);
  };

  const settings = useQuery({ queryKey: keys.settings, queryFn: () => api.settings(), enabled: canView });
  const check = useQuery({
    queryKey: ['pipeline-check', draft],
    queryFn: () => api.checkPipeline(draft as Arrangement),
    enabled: draft !== null,
    placeholderData: keepPreviousData,
  });
  const findings = refusal ?? (draft === null ? pipeline.findings : (check.data?.findings ?? pipeline.findings));
  const errors = findings.some((finding) => finding.severity === 'error');

  useEffect(() => {
    if (focus.current !== null) {
      buttons.current.get(focus.current)?.focus();
      focus.current = null;
    }
  });

  const change = (next: Arrangement) => {
    setDraft(sameArrangement(next, saved) ? null : next);
    setRefusal(null);
    setMessage(null);
  };

  const move = (index: number, delta: -1 | 1) => {
    const order = [...current.order];
    const [id] = order.splice(index, 1) as [string];
    const to = index + delta;
    order.splice(to, 0, id);
    change({ ...current, order });
    announce(t('components.moved', { name: name(id), position: to + 1, count: order.length }));
    // At the top or the bottom its own button is disabled: the other one keeps the focus.
    focus.current = `${id}:${to === 0 ? 'down' : to === order.length - 1 ? 'up' : delta === -1 ? 'up' : 'down'}`;
  };

  const toggle = (id: string) => {
    const off = current.disabled.includes(id);
    const disabled = off ? current.disabled.filter((other) => other !== id) : [...current.disabled, id];
    // Stored in the order's order, as the server stores it.
    change({ ...current, disabled: current.order.filter((other) => disabled.includes(other)) });
    announce(t(off ? 'components.switchedOn' : 'components.switchedOff', { name: name(id) }));
  };

  const save = useMutation({
    mutationFn: (arrangement: Arrangement) => api.arrangePipeline(arrangement, pipeline.version),
    onSuccess: async (result) => {
      queries.setQueryData(keys.pipeline, result);
      await queries.invalidateQueries({ queryKey: keys.dashboard });
      setDraft(null);
      setMessage({ tone: 'success', text: t('components.saved') });
    },
    onError: async (error) => {
      const findingsOf = error instanceof ApiError ? (error.payload as { findings?: OrderFinding[] } | null)?.findings : undefined;
      setRefusal(findingsOf ?? null);
      setMessage({ tone: 'error', text: findingsOf === undefined ? refusalOf(error, 'order', errorMessage) : t('components.refused') });
      await reloadIfStale(error);
    },
  });

  const reset = useMutation({
    mutationFn: () => api.resetPipeline(pipeline.version),
    onSuccess: async (result) => {
      queries.setQueryData(keys.pipeline, result);
      await queries.invalidateQueries({ queryKey: keys.dashboard });
      setDraft(null);
      setResetting(false);
      setRefusal(null);
      setMessage({ tone: 'success', text: t('components.resetDone') });
    },
    onError: async (error) => {
      setMessage({ tone: 'error', text: errorMessage(error) });
      await reloadIfStale(error);
    },
  });

  // Changed by someone else: load it again; the order being edited is
  // fitted to it and can be saved again.
  async function reloadIfStale(error: unknown) {
    if (isStale(error)) {
      setMessage({ tone: 'error', text: t('components.stale') });
      await queries.invalidateQueries({ queryKey: keys.pipeline });
    }
  }

  const reload = async (text: string) => {
    setEditing(null);
    setMessage({ tone: 'success', text });
    await queries.invalidateQueries({ queryKey: keys.pipeline });
  };

  const optionsOf = (stage: PipelineStage) => (settings.data?.settings ?? []).filter((setting) => stage.settings.includes(setting.key));

  return (
    <>
      <p aria-live="polite" className="sr-only">
        {announcement.text}
        {announcement.count % 2 === 1 ? '\u00a0' : ''}
      </p>
      <nav aria-label={t('components.tabs')} className="mb-6 flex gap-1 overflow-x-auto border-b border-line">
        <NavLink to="/components" end className={tabClass}>
          {t('components.tab.pipeline')}
        </NavLink>
        <NavLink to="/components/about" className={tabClass}>
          {t('components.tab.about')}
          {findings.length > 0 && (
            <span className={`size-2 rounded-full ${errors ? 'bg-bad' : 'bg-warn'}`}>
              <span className="sr-only">{t(errors ? 'components.tabErrors' : 'components.tabWarnings')}</span>
            </span>
          )}
        </NavLink>
      </nav>
      {tab === 'about' && (
        <>
          <HowItWorks />
          <Card title={t('components.findings')} intro={t('components.findingsIntro')} className="mb-5">
            <div aria-live="polite" className="grid gap-3">
              {draft !== null && check.isError && <Notice tone="error">{refusalOf(check.error, 'order', errorMessage)}</Notice>}
              <Findings findings={findings} name={name} />
            </div>
          </Card>
        </>
      )}
      <div hidden={tab !== 'pipeline'}>
      <div className="mb-5 grid gap-3">
        {draft !== null && (findings.length > 0 || check.isError) && (
          <p
            className={`rounded-xl border px-4 py-3 text-sm ${
              errors || check.isError ? 'border-bad/25 bg-bad-soft text-bad' : 'border-warn/25 bg-warn-soft text-warn'
            }`}
          >
            {check.isError
              ? refusalOf(check.error, 'order', errorMessage)
              : t('components.findingsSummary', {
                  errors: findings.filter((finding) => finding.severity === 'error').length,
                  warnings: findings.filter((finding) => finding.severity === 'warning').length,
                })}{' '}
            <NavLink to="/components/about" className="font-semibold underline">
              {t('components.findingsLink')}
            </NavLink>
          </p>
        )}
        {pipeline.unknown.length > 0 && <Notice tone="error">{t('components.unknown', { stages: pipeline.unknown.join(', ') })}</Notice>}
        {pipeline.broken.map((broken) => (
          <BrokenNotice
            key={broken.id}
            broken={broken}
            version={pipeline.version}
            canDelete={can('components:delete')}
            onDeleted={() => {
              void reload(t('components.deleted', { name: broken.stage }));
            }}
          />
        ))}
        <div className="flex flex-wrap items-center gap-3">
          <p className="mr-auto text-sm text-muted">{t(pipeline.stored ? 'components.stored' : 'components.fromConfig')}</p>
          {canArrange &&
            pipeline.stored &&
            (resetting ? (
              <Confirm
                label={t('components.reset')}
                pending={reset.isPending}
                onConfirm={() => {
                  reset.mutate();
                }}
                onCancel={() => {
                  setResetting(false);
                }}
              >
                {t('components.resetConfirm')}
                {switchedOff > 0 && ` ${t('components.resetComponents', { count: switchedOff })}`}
              </Confirm>
            ) : (
              <Button
                small
                onClick={() => {
                  setResetting(true);
                }}
              >
                {t('components.reset')}
              </Button>
            ))}
        </div>
      </div>
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-lg font-semibold tracking-tight text-ink">{t('components.pipeline')}</h2>
        {can('components:create') && editing === null && pipeline.components.length < pipeline.conditions.limits.components && (
          <Button
            variant="primary"
            onClick={() => {
              setEditing('new');
            }}
          >
            <Glyph name="plus" className="size-4" />
            {t('components.new')}
          </Button>
        )}
      </div>
      {editing !== null && (
        <Card
          title={editing === 'new' ? t('components.form.newTitle') : t('components.form.editTitle', { name: editing.name })}
          intro={editing === 'new' ? t('components.form.newIntro') : undefined}
          className="mb-5"
        >
          <ComponentForm
            component={editing === 'new' ? null : editing}
            rules={pipeline.conditions}
            version={pipeline.version}
            name={name}
            onSaved={(component) => {
              void reload(t(editing === 'new' ? 'components.created' : 'components.updated', { name: component.name }));
            }}
            onCancel={() => {
              setEditing(null);
            }}
          />
        </Card>
      )}
      <div className="mb-5 empty:hidden" aria-live="polite">
        {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
      </div>
      <ol className="grid gap-4" aria-label={t('components.pipeline')}>
        {stages.map((stage, index) => (
          <StageCard
            key={stage.id}
            stage={stage}
            position={index + 1}
            count={stages.length}
            enabled={!current.disabled.includes(stage.id)}
            overridden={draft === null && overridden.has(stage.id)}
            version={pipeline.version}
            component={pipeline.components.find((component) => component.stage === stage.id)}
            settings={optionsOf(stage)}
            canArrange={canArrange}
            canSaveOptions={can('settings:update')}
            canEdit={canArrange}
            canDelete={can('components:delete')}
            onMove={(delta) => {
              move(index, delta);
            }}
            onToggle={() => {
              toggle(stage.id);
            }}
            onEdit={setEditing}
            onDeleted={() => {
              void reload(t('components.deleted', { name: stageName(stage, i18n) }));
            }}
            buttonRef={(direction, button) => {
              if (button === null) {
                buttons.current.delete(`${stage.id}:${direction}`);
              } else {
                buttons.current.set(`${stage.id}:${direction}`, button);
              }
            }}
          >
            {stage.id === PROBES && stage.source === 'builtin' && <Probes methods={pipeline.conditions.methods} />}
          </StageCard>
        ))}
      </ol>
      {canArrange && draft !== null && (
        <div className="sticky bottom-4 z-10 mt-6 flex flex-wrap items-center justify-end gap-3 rounded-2xl border border-line bg-surface/95 px-4 py-3 shadow-card backdrop-blur">
          <p className="mr-auto text-sm text-muted">{t(errors ? 'components.fixFirst' : 'components.unsaved')}</p>
          <Button
            onClick={() => {
              change(saved);
            }}
          >
            {t('components.undo')}
          </Button>
          <Button
            variant="primary"
            disabled={errors || save.isPending}
            onClick={() => {
              save.mutate(draft);
            }}
          >
            {t('components.save')}
          </Button>
        </div>
      )}
      <div className="mt-6">
        <PipelineTrial draft={draft} name={name} methods={pipeline.conditions.methods} />
      </div>
      </div>
    </>
  );
}

/**
 * The rule components: every stage of the inspection pipeline in the
 * order it runs, what each decides and costs, its switch, its place and
 * its options; the components built here; what the order judge finds;
 * and a dry run of a request.
 */
export function ComponentsPage() {
  const { t } = useI18n();
  const pipeline = usePipeline();
  const param = useParams().tab;

  if (param !== undefined && !(TABS as readonly string[]).includes(param)) {
    return <Navigate to="/components" replace />;
  }

  const tab: Tab = param === undefined ? 'pipeline' : (param as Tab);

  return (
    <>
      <PageHeading title={t('components.title')} intro={t('components.intro')} />
      {pipeline.isPending && <Loading />}
      {pipeline.isError && (
        <ErrorNotice
          error={pipeline.error}
          onRetry={() => {
            void pipeline.refetch();
          }}
        />
      )}
      {pipeline.data !== undefined && <PipelineEditor pipeline={pipeline.data} tab={tab} />}
    </>
  );
}
