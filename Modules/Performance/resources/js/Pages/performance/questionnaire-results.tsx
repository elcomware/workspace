import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Head, Link } from '@inertiajs/react';
import './questionnaire-workbench.css';
import './questionnaire-moderation.css';

type Props = {
    organization: { slug: string };
    items: {
        target: number;
        label: string;
        kind: string;
        version: number;
        cycle: string;
        publishedAt: string;
    }[];
    next: number | null;
};
const kinds: Record<string, string> = {
    employee: 'Individual',
    team: 'Team',
    unit: 'Business unit',
};

export default function QuestionnaireResults({
    organization,
    items,
    next,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const base = '/work/' + organization.slug + '/performance/questionnaires';
    const title = t('My review results');

    return (
        <div className="qw-stack qm-workbench">
            <Head title={title} />
            <Link className="qw-link" href={base + '/assignments'}>
                {t('Back to questionnaires')}
            </Link>
            <Panel title={title}>
                {items.length ? (
                    <ul className="qw-rows">
                        {items.map((row) => (
                            <li key={row.target}>
                                <div>
                                    <Link
                                        className="qw-link"
                                        href={base + '/results/' + row.target}
                                    >
                                        {row.label ||
                                            t(
                                                kinds[row.kind] ??
                                                    'Review subject',
                                            )}
                                    </Link>
                                    <p>
                                        <small>{row.cycle}</small>
                                    </p>
                                </div>
                                <small>
                                    {t(kinds[row.kind] ?? 'Review subject')} ·{' '}
                                    {t('Result version :version', {
                                        version: f.number(row.version),
                                    })}{' '}
                                    · {f.dateTime(row.publishedAt)}
                                </small>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p>{t('No published results are available to you.')}</p>
                )}
                {next !== null && (
                    <Link
                        className="qw-link"
                        href={base + '/results?after=' + next}
                    >
                        {t('Next')}
                    </Link>
                )}
            </Panel>
        </div>
    );
}
