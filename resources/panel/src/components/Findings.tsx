import type { OrderFinding } from '../api/types';
import { useI18n, type I18n } from '../i18n';
import type { MessageKey } from '../i18n/en';
import { Glyph } from './icons';

/** A finding in words, with the stages it names. */
function findingText(finding: OrderFinding, name: (id: string) => string, i18n: I18n): string {
  return i18n.t(`components.problem.${finding.problem}` as MessageKey, {
    stage: finding.stage === null ? '' : name(finding.stage),
    other: finding.other === null ? '' : name(finding.other),
  });
}

/** What the order judge found: errors refuse an order, warnings only say so. */
export function Findings({ findings, name }: { findings: OrderFinding[]; name: (id: string) => string }) {
  const i18n = useI18n();
  const { t } = i18n;

  if (findings.length === 0) {
    return <p className="text-sm text-good">{t('components.noFindings')}</p>;
  }

  return (
    <ul className="grid gap-2">
      {findings.map((finding) => (
        <li
          key={`${finding.problem}:${finding.stage ?? ''}:${finding.other ?? ''}`}
          className={`flex items-start gap-3 rounded-xl border px-4 py-3 text-sm ${
            finding.severity === 'error' ? 'border-bad/25 bg-bad-soft text-bad' : 'border-warn/25 bg-warn-soft text-warn'
          }`}
        >
          <Glyph name="alert" className="mt-px size-5 shrink-0" />
          <span className="min-w-0">
            <span className="font-semibold">{t(finding.severity === 'error' ? 'components.error' : 'components.warning')}</span>{' '}
            {findingText(finding, name, i18n)}
          </span>
        </li>
      ))}
    </ul>
  );
}
