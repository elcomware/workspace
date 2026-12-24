import { Button } from '@/components/design-system/Button';
import { DataTable } from '@/components/design-system/DataTable';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { TemplateBuilder } from './TemplateBuilder';
import {
    localized,
    type SelectedTemplate,
    type TemplateSummary,
} from './reviewTemplateTypes';
import '@Modules/Performance/resources/css/performance.css';

export default function ReviewTemplates({
    organization,
    templates,
    selected,
}: {
    organization: { id: number; name: string; slug: string };
    templates: TemplateSummary[];
    selected: SelectedTemplate | null;
}) {
    const { t, locale } = useT();
    const formatter = useFormat();
    const [creating, setCreating] = useState(false);
    const showNew = creating && !selected;
    const root = '/work/' + organization.slug + '/performance';
    const base = root + '/templates';
    const back = () => {
        if (showNew) setCreating(false);
        else router.get(base);
    };
    return (
        <div className="suite str-review">
            <Head title={t('Review templates') + ' — ' + organization.name} />
            {showNew || selected ? (
                <TemplateBuilder
                    key={
                        showNew
                            ? 'new'
                            : selected!.id +
                              ':' +
                              selected!.revision +
                              ':' +
                              selected!.versionId
                    }
                    base={base}
                    selected={showNew ? null : selected}
                    onBack={back}
                />
            ) : (
                <>
                    <div className="suite-head">
                        <div className="suite-row">
                            <Button onClick={() => router.get(root)}>
                                {t('Back')}
                            </Button>
                            <h3>{t('Review templates')}</h3>
                        </div>
                        <Button
                            variant="primary"
                            onClick={() => setCreating(true)}
                        >
                            <Plus size={16} />
                            {t('New review template')}
                        </Button>
                    </div>
                    <DataTable
                        id="review-templates"
                        rows={templates}
                        title={t('Template library')}
                        empty={t(
                            'Create a template to configure assessment questions.',
                        )}
                        columns={[
                            {
                                key: 'name',
                                label: t('Template name'),
                                value: (row) =>
                                    localized(
                                        row.name,
                                        locale,
                                        t('Untitled template'),
                                    ),
                                phone: 'title',
                                render: (row) => (
                                    <button
                                        className="str-link"
                                        onClick={() =>
                                            router.get(base, {
                                                template: row.id,
                                            })
                                        }
                                    >
                                        {localized(
                                            row.name,
                                            locale,
                                            t('Untitled template'),
                                        )}
                                    </button>
                                ),
                            },
                            {
                                key: 'status',
                                label: t('Status'),
                                value: (row) =>
                                    t(row.hasDraft ? 'Draft' : 'Published'),
                                phone: 'meta',
                                filter: true,
                            },
                            {
                                key: 'version',
                                label: t('Version'),
                                value: (row) => row.version ?? '—',
                                phone: 'meta',
                            },
                            {
                                key: 'updated',
                                label: t('Updated'),
                                value: (row) => row.updatedAt,
                                render: (row) => formatter.date(row.updatedAt),
                                phone: 'meta',
                            },
                        ]}
                    />
                </>
            )}
        </div>
    );
}
