import { Head, Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    BookOpenCheck,
    CircleCheck,
    Languages,
    ArrowRight,
} from 'lucide-react';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Panel } from '@/components/design-system/Panel';
import { Metrics } from '@/components/design-system/OperationsKit';
import { NewNode } from '../../Components/NewNode';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';

export default function Learning({
    organization,
    overview,
}: {
    organization: Organization;
    overview: {
        roots: number;
        lessons: number;
        released: number;
        review: number;
    };
}) {
    const { t } = useT(),
        f = useFormat(),
        base = '/work/' + organization.slug + '/learning';
    return (
        <main data-workspace="delivery" className="learning-workspace op">
            <Head title={t('Learning')} />
            <div className="learning-toolbar">
                <span className="learning-spacer" />
                <NewNode
                    base={base}
                    locale={usePage().props.locale === 'fr' ? 'fr' : 'en'}
                />
            </div>
            <div className="learning-overview">
                <Metrics
                    items={[
                        [
                            t('Programmes & courses'),
                            f.number(overview.roots),
                            BookOpen,
                        ],
                        [
                            t('Lessons'),
                            f.number(overview.lessons),
                            BookOpenCheck,
                        ],
                        [
                            t('Released curricula'),
                            f.number(overview.released),
                            CircleCheck,
                        ],
                        [
                            t('Translations to review'),
                            f.number(overview.review),
                            Languages,
                        ],
                    ]}
                />
                <Panel title={t('Curriculum')}>
                    <p>
                        {overview.roots
                            ? t(
                                  'Manage your programmes, courses and learning content.',
                              )
                            : t(
                                  'Create your first programme or standalone course.',
                              )}
                    </p>
                    <Link className="learning-link" href={base + '/curriculum'}>
                        {t('Programmes & courses')} <ArrowRight size={15} />
                    </Link>
                </Panel>
            </div>
        </main>
    );
}
