import type { StorageEntry, StorageStatus } from '../api/types';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';
import { Badge, Card, rowClass, tableClass, tdClass, thClass, type Tone } from './ui';

const TONE: Record<StorageStatus, Tone> = {
  shared: 'good',
  database: 'good',
  single_server: 'warn',
  per_request: 'bad',
  undefined: 'bad',
  unknown: 'warn',
  uncached: 'neutral',
  custom: 'neutral',
};

/**
 * What the status means for this data: the settings' copy on one server
 * goes stale rather than counting apart, and an sqlite file (the database,
 * or under the database cache driver) is what keeps it on one server.
 */
function hint(entry: StorageEntry): MessageKey {
  if (entry.status !== 'single_server') {
    return `system.storage.hint.${entry.status}`;
  }

  if (entry.id === 'settings_cache') {
    return 'system.storage.hint.settingsSingleServer';
  }

  if (entry.type === 'database') {
    return 'system.storage.hint.sqlite';
  }

  return entry.driver === 'database' ? 'system.storage.hint.cacheSqlite' : 'system.storage.hint.single_server';
}

function Place({ entry }: { entry: StorageEntry }) {
  const { t } = useI18n();

  if (entry.class !== null) {
    return (
      <span className="grid gap-1">
        <span>{t('system.storage.custom')}</span>
        <code className="break-all font-mono text-xs">{entry.class}</code>
      </span>
    );
  }

  return (
    <span className="grid gap-1">
      <span>
        {t(entry.type === 'cache' ? 'system.storage.cacheStore' : 'system.storage.connection')}{' '}
        <code className="font-mono text-xs">{entry.store ?? t('common.none')}</code>
      </span>
      <span className="text-xs text-muted">
        {t('system.storage.driver')} <code className="font-mono text-ink">{entry.driver ?? t('system.storage.notDefined')}</code>
        {entry.table !== null && (
          <>
            {' · '}
            {t('system.storage.table')} <code className="font-mono text-ink">{entry.table}</code>
          </>
        )}
      </span>
      <span className="text-xs text-muted">
        {t('system.configKey')} <code className="font-mono">{entry.config}</code>
      </span>
    </span>
  );
}

/**
 * Where Shieldon keeps each kind of data: the short-lived counters and
 * the settings' copy in a cache store, the rules, the log and the
 * settings in the database; with the driver of each and what it means
 * when the site runs on more than one server.
 */
export function StorageCard({ storage }: { storage: StorageEntry[] }) {
  const { t } = useI18n();

  return (
    <Card flush title={t('system.storage')} intro={t('system.storageIntro')}>
      <div className="overflow-x-auto">
        <table className={tableClass}>
          <caption className="sr-only">{t('system.storage')}</caption>
          <thead>
            <tr>
              <th scope="col" className={thClass}>
                {t('system.storage.colData')}
              </th>
              <th scope="col" className={thClass}>
                {t('system.storage.colPlace')}
              </th>
              <th scope="col" className={thClass}>
                {t('system.colStatus')}
              </th>
            </tr>
          </thead>
          <tbody>
            {storage.map((entry) => (
              <tr key={entry.id} className={rowClass}>
                <th scope="row" className={`${tdClass} font-medium`}>
                  {t(`system.storage.${entry.id}`)}
                  <p className="mt-1 max-w-xs text-xs font-normal text-muted">{t(`system.storage.${entry.id}.what`)}</p>
                </th>
                <td className={tdClass}>
                  <Place entry={entry} />
                </td>
                <td className={tdClass}>
                  <Badge tone={TONE[entry.status]}>{t(`system.storage.status.${entry.status}`)}</Badge>
                  <p className="mt-1.5 max-w-sm text-xs text-muted">{t(hint(entry), { driver: entry.driver ?? '' })}</p>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Card>
  );
}
