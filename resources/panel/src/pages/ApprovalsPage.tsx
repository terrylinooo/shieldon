import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from '../api/context';
import { keys, useApprovals } from '../api/queries';
import type { Approval, ApprovalStatus } from '../api/types';
import { PageHeading } from '../components/Layout';
import { Badge, Button, Card, Confirm, Empty, ErrorNotice, Loading, Notice, Pagination, useErrorMessage, type Tone } from '../components/ui';
import { formatDateTime, formatNumber, formatSeconds } from '../format';
import { useI18n } from '../i18n';

type Message = { tone: 'success' | 'error'; text: string } | null;

type Show = 'pending' | 'all';

const SHOWS: Show[] = ['pending', 'all'];

const TONES: Record<ApprovalStatus, Tone> = {
  pending: 'warn',
  approved: 'good',
  rejected: 'neutral',
  failed: 'bad',
  expired: 'neutral',
};

/** What the agent asked for, in a sentence. */
function useWhat(): (approval: Approval) => string {
  const { t, tag } = useI18n();

  return (approval) => {
    const ip = typeof approval.arguments.ip === 'string' ? approval.arguments.ip : '';

    if (approval.tool === 'ban_ip') {
      const seconds = approval.arguments.seconds;

      return typeof seconds === 'number' ? t('approvals.what.banFor', { ip, time: formatSeconds(seconds, tag) }) : t('approvals.what.ban', { ip });
    }

    if (approval.tool === 'unban_ip') {
      return t(approval.arguments.reset_counters === false ? 'approvals.what.unbanKeep' : 'approvals.what.unban', { ip });
    }

    return t('approvals.what.sync');
  };
}

function Decide({ approval, what, onMessage }: { approval: Approval; what: string; onMessage: (message: Message) => void }) {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const [confirming, setConfirming] = useState(false);
  const [pending, setPending] = useState(false);

  const decide = (approve: boolean) => {
    setPending(true);
    (approve ? api.approve(approval.id) : api.reject(approval.id))
      .then(() => {
        onMessage({ tone: 'success', text: t(approve ? 'approvals.approved' : 'approvals.rejected', { what }) });
      })
      .catch((failure: unknown) => {
        onMessage({ tone: 'error', text: errorMessage(failure) });
      })
      .finally(() => {
        setPending(false);
        setConfirming(false);
        // An approved request changed the rules (and so the dashboard and
        // the edge): the other pages show it at once, not after their stale time.
        for (const queryKey of approve ? [keys.allApprovals, keys.allRules, keys.dashboard, keys.edge] : [keys.allApprovals]) {
          void queries.invalidateQueries({ queryKey });
        }
      });
  };

  if (confirming) {
    return (
      <Confirm
        label={t('approvals.approve')}
        pending={pending}
        onConfirm={() => {
          decide(true);
        }}
        onCancel={() => {
          setConfirming(false);
        }}
      >
        {t('approvals.approveConfirm', { what })}
      </Confirm>
    );
  }

  return (
    <div className="flex flex-wrap gap-2">
      <Button
        small
        variant="primary"
        disabled={pending}
        aria-label={`${t('approvals.approve')}: ${what}`}
        onClick={() => {
          setConfirming(true);
        }}
      >
        {t('approvals.approve')}
      </Button>
      <Button
        small
        disabled={pending}
        aria-label={`${t('approvals.reject')}: ${what}`}
        onClick={() => {
          decide(false);
        }}
      >
        {t('approvals.reject')}
      </Button>
    </div>
  );
}

function Request({ approval, onMessage }: { approval: Approval; onMessage: (message: Message) => void }) {
  const { t, tag } = useI18n();
  const what = useWhat()(approval);
  const error = approval.status === 'failed' ? approval.result?.error : undefined;

  return (
    <li className="grid gap-3 border-t border-line px-5 py-4 first:border-t-0 sm:px-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="font-semibold text-ink">{what}</p>
          <p className="mt-0.5 font-mono text-xs text-muted">
            {approval.tool} · {approval.permission}
          </p>
        </div>
        <Badge tone={TONES[approval.status]}>{t(`approvals.status.${approval.status}`)}</Badge>
      </div>
      {approval.note !== null && (
        <blockquote className="border-l-2 border-line pl-3 text-sm text-ink">
          <span className="sr-only">{t('approvals.note')}: </span>
          {approval.note}
        </blockquote>
      )}
      <dl className="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 xl:grid-cols-4">
        <div>
          <dt className="text-xs font-semibold text-muted">{t('approvals.key')}</dt>
          <dd className="text-ink">
            {approval.key.name} <span className="font-mono text-xs text-muted">{approval.key.prefix}…</span>
          </dd>
        </div>
        <div>
          <dt className="text-xs font-semibold text-muted">{t('approvals.asked')}</dt>
          <dd className="text-ink">
            {formatDateTime(approval.created_at, tag)}
            {approval.ip !== null && <span className="block font-mono text-xs text-muted">{approval.ip}</span>}
          </dd>
        </div>
        {approval.decided_at === null ? (
          <div>
            <dt className="text-xs font-semibold text-muted">{t('approvals.expires')}</dt>
            <dd className="text-ink">{formatDateTime(approval.expires_at, tag)}</dd>
          </div>
        ) : (
          <div>
            <dt className="text-xs font-semibold text-muted">{t('approvals.decided')}</dt>
            <dd className="text-ink">
              {formatDateTime(approval.decided_at, tag)}
              {approval.decided_by !== null && <span className="block text-xs text-muted">{approval.decided_by}</span>}
            </dd>
          </div>
        )}
      </dl>
      {typeof error === 'string' && <p className="text-sm font-medium text-bad">{t('approvals.failedBecause', { error })}</p>}
      {approval.can_approve && <Decide approval={approval} what={what} onMessage={onMessage} />}
    </li>
  );
}

/**
 * What AI agents asked to change through the MCP server with a key whose
 * writes need a person's approval: approve (the change is made then, as
 * the person approving) or reject each, before it expires.
 */
export function ApprovalsPage() {
  const { t, tag } = useI18n();
  const [show, setShow] = useState<Show>('pending');
  const [page, setPage] = useState(1);
  const [message, setMessage] = useState<Message>(null);
  const approvals = useApprovals({ status: show, page });
  const data = approvals.data;

  return (
    <>
      <PageHeading title={t('approvals.title')} intro={t('approvals.intro')} />
      <div className="grid gap-6">
        <div className="empty:hidden" aria-live="polite">
          {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
        </div>
        <Card
          flush
          title={t('approvals.caption')}
          action={data !== undefined && <Badge tone={data.meta.waiting > 0 ? 'warn' : 'info'}>{t('approvals.waiting', { count: formatNumber(data.meta.waiting, tag) })}</Badge>}
        >
          <div role="group" aria-label={t('approvals.show')} className="flex flex-wrap gap-2 px-5 pb-4 sm:px-6">
            {SHOWS.map((item) => (
              <Button
                key={item}
                small
                variant={item === show ? 'primary' : 'secondary'}
                aria-pressed={item === show}
                onClick={() => {
                  setShow(item);
                  setPage(1);
                }}
              >
                {t(item === 'pending' ? 'approvals.show.pending' : 'approvals.show.all')}
              </Button>
            ))}
          </div>
          {approvals.isPending && (
            <div className="px-5 pb-6 sm:px-6">
              <Loading />
            </div>
          )}
          {approvals.isError && (
            <div className="px-5 pb-6 sm:px-6">
              <ErrorNotice
                error={approvals.error}
                onRetry={() => {
                  void approvals.refetch();
                }}
              />
            </div>
          )}
          {data !== undefined &&
            (data.data.length === 0 ? (
              <div className="px-5 pb-6 sm:px-6">
                <Empty icon="check">{t(show === 'pending' ? 'approvals.emptyPending' : 'approvals.empty')}</Empty>
              </div>
            ) : (
              <>
                <ul aria-label={t('approvals.caption')} className="border-t border-line">
                  {data.data.map((approval) => (
                    <Request key={approval.id} approval={approval} onMessage={setMessage} />
                  ))}
                </ul>
                {data.meta.last_page > 1 && <Pagination page={data.meta.page} lastPage={data.meta.last_page} total={data.meta.total} onPage={setPage} />}
              </>
            ))}
        </Card>
      </div>
    </>
  );
}
