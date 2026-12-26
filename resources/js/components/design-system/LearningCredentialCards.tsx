import { Download, Award, ImageOff } from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { useState } from 'react';
import '@styles/design-system/learning-evidence.css';

export type Credential = {
    id: number;
    reference: string;
    state: 'pending' | 'ready' | 'failed';
    status:
        | 'pending'
        | 'failed'
        | 'valid'
        | 'review_required'
        | 'withdrawn'
        | 'superseded'
        | 'unavailable';
    artifactAvailable?: boolean;
    design?: { label: string; version: number; palette: string };
    verificationPath: string;
    reviewNeeded: boolean;
    issuedAt: string;
    checksum: string | null;
    bytes: number | null;
};
const states = {
    pending: msg('Preparing certificate'),
    valid: msg('Valid certificate'),
    review_required: msg('Review required'),
    withdrawn: msg('Withdrawn'),
    superseded: msg('Superseded'),
    failed: msg('Certificate rendering failed'),
    unavailable: msg('Certificate file unavailable'),
};
function CertificatePreview({ url }: { url: string }) {
    const { t } = useT();
    const [failed, setFailed] = useState(false);
    return (
        <figure className="learning-certificate-preview">
            {failed ? (
                <div className="learning-certificate-unavailable">
                    <ImageOff size={24} />
                    <span>{t('Certificate preview unavailable')}</span>
                </div>
            ) : (
                <img
                    src={url + '?preview=1'}
                    alt={t('Certificate preview')}
                    loading="lazy"
                    onError={() => setFailed(true)}
                    width={3508}
                    height={2480}
                />
            )}
            <figcaption>{t('Certificate preview')}</figcaption>
        </figure>
    );
}
export function LearningCredentialCards({
    credentials,
    base,
    issue,
    issueDisabled = false,
    reissue,
    withdraw,
    canReissue = false,
    refresh,
}: {
    credentials: Credential[];
    base: string;
    issue?: () => void;
    issueDisabled?: boolean;
    reissue?: (row: Credential) => void;
    withdraw?: (row: Credential) => void;
    canReissue?: boolean;
    refresh?: () => void;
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
                ) : latest?.state === 'pending' && refresh ? (
                    <Button size="sm" onClick={refresh}>
                        {t('Refresh')}
                    </Button>
                ) : undefined
            }
        >
            {latest?.state === 'ready' &&
                latest.artifactAvailable !== false && (
                    <CertificatePreview
                        key={latest.id}
                        url={base + '/' + latest.id}
                    />
                )}
            {!latest && <p>{t('No certificate issued yet.')}</p>}
            {credentials.map((row) => (
                <div className="learning-evidence-item" key={row.id}>
                    <div className="learning-evidence-row">
                        <strong>{row.reference}</strong>
                        <span className="learning-evidence-spacer" />
                        <small>
                            {f.date(row.issuedAt)} · {t(states[row.status])}
                        </small>
                    </div>
                    {row.reviewNeeded && (
                        <strong className="learning-evidence-warning">
                            {t('Evidence changed · review required')}
                        </strong>
                    )}
                    {row.state === 'ready' && (
                        <div className="learning-evidence-row">
                            {row.artifactAvailable !== false ? (
                                <a
                                    className="learning-evidence-download"
                                    href={base + '/' + row.id}
                                >
                                    <Download size={16} />
                                    {t(
                                        row.status !== 'valid'
                                            ? 'Download historical copy'
                                            : 'Download certificate',
                                    )}
                                </a>
                            ) : (
                                <small>
                                    {t('Certificate file unavailable')}
                                </small>
                            )}
                            <a
                                className="learning-evidence-download"
                                href={row.verificationPath}
                                target="_blank"
                                rel="noreferrer"
                            >
                                {t('Verify certificate')}
                            </a>
                            {withdraw &&
                                (row.status === 'valid' ||
                                    row.status === 'review_required' ||
                                    row.status === 'unavailable') && (
                                    <Button
                                        size="sm"
                                        onClick={() => withdraw(row)}
                                    >
                                        {t('Withdraw certificate')}
                                    </Button>
                                )}
                            {reissue &&
                                canReissue &&
                                row.id === latest?.id &&
                                (row.status === 'review_required' ||
                                    row.status === 'withdrawn') && (
                                    <Button
                                        size="sm"
                                        onClick={() => reissue(row)}
                                    >
                                        {t('Reissue certificate')}
                                    </Button>
                                )}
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
