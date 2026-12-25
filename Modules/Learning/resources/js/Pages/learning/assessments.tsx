import { Head, Link, router } from '@inertiajs/react';
import { ClipboardCheck, ArrowLeft, ArrowRight } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import {
    AssessmentEditor,
    type AssessmentDraft,
    type Creation,
} from '../../Components/AssessmentEditor';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';
import '@Modules/Learning/resources/css/learning-assessment-workbench.css';
type Row = {
    id: number;
    title: string;
    kind: string;
    state: string;
    revision: number;
};
export default function Assessments({
    organization,
    assessments,
    selected,
    creation,
}: {
    organization: Organization;
    assessments: { rows: Row[]; page: number; lastPage: number; total: number };
    selected: AssessmentDraft | null;
    creation: Creation | null;
}) {
    const { t } = useT(),
        base = '/work/' + organization.slug + '/learning/assessments';
    return (
        <div className="learning-workspace">
            <Head title={t('Assessments')} />
            <div className="learning-toolbar">
                <Link
                    className="learning-link"
                    href={'/work/' + organization.slug + '/learning'}
                >
                    <ArrowLeft size={15} />
                    {t('Learning')}
                </Link>
                {(selected || creation) && (
                    <Link className="learning-link" href={base}>
                        <ClipboardCheck size={15} />
                        {t('Assessments')}
                    </Link>
                )}
                <span className="learning-spacer" />
                <Link
                    className="learning-link"
                    href={'/work/' + organization.slug + '/learning/curriculum'}
                >
                    {t('Programmes & courses')} <ArrowRight size={15} />
                </Link>
            </div>
            <div
                className={
                    selected || creation
                        ? 'learning-assessment-open'
                        : 'learning-assessment-columns'
                }
            >
                {!(selected || creation) && (
                    <Panel
                        title={
                            <span className="learning-card-title">
                                <ClipboardCheck size={18} />
                                {t('Assessments')}
                            </span>
                        }
                    >
                        {assessments.rows.length === 0 ? (
                            <p>{t('No assessments yet.')}</p>
                        ) : (
                            <ul className="learning-offering-list">
                                {assessments.rows.map((row) => (
                                    <li key={row.id}>
                                        <Link
                                            href={
                                                base + '?assessment=' + row.id
                                            }
                                        >
                                            <strong>
                                                {row.title ||
                                                    t('Untitled assessment')}
                                            </strong>
                                            <small>
                                                {t(
                                                    row.kind === 'diagnostic'
                                                        ? 'Diagnostic assessment'
                                                        : row.kind ===
                                                            'formative'
                                                          ? 'Formative assessment'
                                                          : 'Summative assessment',
                                                )}{' '}
                                                ·{' '}
                                                {t(
                                                    row.state === 'published'
                                                        ? 'Published'
                                                        : 'Draft',
                                                )}
                                            </small>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <div className="learning-actions">
                            <Button
                                size="sm"
                                disabled={assessments.page <= 1}
                                onClick={() =>
                                    router.get(base, {
                                        page: assessments.page - 1,
                                    })
                                }
                            >
                                {t('Previous')}
                            </Button>
                            <small>
                                {assessments.page} / {assessments.lastPage}
                            </small>
                            <Button
                                size="sm"
                                disabled={
                                    assessments.page >= assessments.lastPage
                                }
                                onClick={() =>
                                    router.get(base, {
                                        page: assessments.page + 1,
                                    })
                                }
                            >
                                {t('Next')}
                            </Button>
                        </div>
                    </Panel>
                )}
                {selected || creation ? (
                    creation?.locked ? (
                        <Panel title={creation.title}>
                            <p>{t('Release already in use')}</p>
                            <Link
                                className="learning-link"
                                href={
                                    '/work/' +
                                    organization.slug +
                                    '/learning/curriculum'
                                }
                            >
                                {t('Programmes & courses')}
                            </Link>
                        </Panel>
                    ) : (
                        <AssessmentEditor
                            key={
                                selected
                                    ? selected.id +
                                      ':' +
                                      selected.revision +
                                      ':' +
                                      selected.state
                                    : 'new-' + creation!.lessonId
                            }
                            draft={selected}
                            creation={creation}
                            base={base}
                        />
                    )
                ) : (
                    <Panel title={t('Assessment authoring')}>
                        <p>
                            {t(
                                'Choose a reviewed lesson to create an assessment.',
                            )}
                        </p>
                    </Panel>
                )}
            </div>
        </div>
    );
}
