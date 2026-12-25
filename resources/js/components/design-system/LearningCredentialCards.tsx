import { Download, Award } from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@styles/design-system/learning-evidence.css';

export type Credential = {
    id: number;
    reference: string;
    state: 'pending' | 'ready' | 'failed';
    reviewNeeded: boolean;
    issuedAt: string;
    checksum: string | null;
    bytes: number | null;
};
const states = {
    pending: msg('Preparing certificate'),
    ready: msg('Available'),
    failed: msg('Certificate rendering failed'),
};
export function LearningCredentialCards({
    credentials,
    base,
    issue,
    issueDisabled = false,
}: {
    credentials: Credential[];
    base: string;
    issue?: () => void;
    issueDisabled?: boolean;
}) {
    const { t } = useT(),
        f = useFormat();
    const latest = credentials[0];
    return (
        <Panel
            title={
                <span className="learning-evidence-row">
                    <Award size={20} />
                    {t('Certificates')}
                </span>
            }
            actions={
                issue &&
                (!latest || latest.state === 'failed') &&
                !issueDisabled ? (
                    <Button size="sm" variant="primary" onClick={issue}>
                        {t(
                            latest?.state === 'failed'
                                ? 'Retry certificate'
                                : 'Issue certificate',
                        )}
                    </Button>
                ) : undefined
            }
        >
            {!latest && <p>{t('No certificate issued yet.')}</p>}
            {credentials.map((row) => (
                <div className="learning-evidence-item" key={row.id}>
                    <div className="learning-evidence-row">
                        <strong>{row.reference}</strong>
                        <span className="learning-evidence-spacer" />
                        <small>
                            {f.date(row.issuedAt)} ·{' '}
                            {t(
                                row.reviewNeeded
                                    ? 'Review required'
                                    : states[row.state],
                            )}
                        </small>
                    </div>
                    {row.reviewNeeded && (
                        <strong className="learning-evidence-warning">
                            {t('Evidence changed · review required')}
                        </strong>
                    )}
                    {row.state === 'ready' && (
                        <div className="learning-evidence-row">
                            <a
                                className="learning-evidence-download"
                                href={base + '/' + row.id}
                            >
                                <Download size={16} />
                                {t(
                                    row.reviewNeeded
                                        ? 'Download historical copy'
                                        : 'Download certificate',
                                )}
                            </a>
                            {row.checksum && (
                                <details>
                                    <summary>{t('File checksum')}</summary>
                                    <code className="learning-evidence-checksum">
                                        {row.checksum}
                                    </code>
                                </details>
                            )}
                        </div>
                    )}
                </div>
            ))}
        </Panel>
    );
}
