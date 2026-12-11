import type { AccessAction, MatrixRow } from '../api/types';
import { useI18n } from '../i18n';
import { tableClass, tdClass, thClass } from './ui';

export const ACTIONS: AccessAction[] = ['view', 'create', 'update', 'delete', 'export', 'sync', 'test'];

/**
 * The permission matrix: a row per resource, a box per action it has.
 * Owners hold every box; the Users row belongs to Owners alone.
 */
export function PermissionMatrix({
  matrix,
  value,
  owner,
  onChange,
}: {
  matrix: MatrixRow[];
  value: string[];
  /** An Owner holds everything: the boxes are ticked and fixed. */
  owner: boolean;
  onChange: (value: string[]) => void;
}) {
  const { t } = useI18n();

  return (
    <div className="overflow-x-auto rounded-xl border border-line">
      <table className={tableClass}>
        <caption className="sr-only">{t('users.permissions')}</caption>
        <thead>
          <tr>
            <th scope="col" className={thClass}>
              {t('users.resource')}
            </th>
            {ACTIONS.map((action) => (
              <th key={action} scope="col" className={`${thClass} text-center`}>
                {t(`action.${action}`)}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {matrix.map((row) => (
            <tr key={row.resource}>
              <th scope="row" className={`${tdClass} whitespace-nowrap font-medium`}>
                {t(`resource.${row.resource}`)}
                {row.owner_only && <span className="block text-xs font-normal text-muted">{t('users.ownerOnly')}</span>}
              </th>
              {ACTIONS.map((action) => {
                const permission = `${row.resource}:${action}`;

                return (
                  <td key={action} className={`${tdClass} text-center`}>
                    {row.actions.includes(action) ? (
                      <input
                        type="checkbox"
                        className="size-4 accent-accent"
                        aria-label={`${t(`resource.${row.resource}`)}: ${t(`action.${action}`)}`}
                        checked={owner || value.includes(permission)}
                        disabled={owner || row.owner_only}
                        onChange={(event) => {
                          onChange(event.target.checked ? [...value, permission] : value.filter((held) => held !== permission));
                        }}
                      />
                    ) : (
                      <span aria-hidden="true" className="text-muted">
                        ·
                      </span>
                    )}
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
