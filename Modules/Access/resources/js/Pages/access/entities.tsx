import { useT } from '@/lib/i18n';
import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { saveWithUndo } from '@/components/design-system/Controls';
import { DataTable } from '@/components/design-system/DataTable';
import { Panel } from '@/components/design-system/Panel';
import { SplitPane } from '@/components/design-system/SplitPane';
import { actionIcons } from '@/components/design-system/actionIcons';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import '@Modules/Access/resources/css/legal-entities.css';
import { AddEntityDialog } from '../../Components/access/AddEntityDialog';
import { ArchiveEntityDialog } from '../../Components/access/ArchiveEntityDialog';
import { EntityDetailPanel } from '../../Components/access/EntityDetailPanel';
import { buildEntityColumns } from '../../Components/access/EntityColumns';
import {
    readQuery,
    replaceQuery,
    resolveSelected,
} from '../../Components/access/entity-helpers';
import type { Entity, Props } from '../../Components/access/types';

export default function LegalEntitiesIndex({
    organization,
    entities,
    countries,
    legalForms,
    canManageCalendars,
}: Props & { canManageCalendars: boolean }) {
    const { t } = useT();
    const base = `/work/${organization.slug}/access`;
    const query = readQuery();
    const [selectedId, setSelectedId] = useState<number | null>(() =>
        resolveSelected(entities, query.get('open')),
    );
    const [createOpen, setCreateOpen] = useState(
        () => query.get('new') === '1',
    );
    const [archiveTarget, setArchiveTarget] = useState<Entity | null>(null);

    const selected =
        selectedId === null
            ? null
            : (entities.find((e) => e.id === selectedId) ?? null);

    function selectEntity(id: number | null) {
        setSelectedId(id);
        replaceQuery((params) => {
            if (id === null) params.delete('open');
            else params.set('open', String(id));
        });
    }

    function openCreate() {
        setCreateOpen(true);
        replaceQuery((params) => params.set('new', '1'));
    }

    function closeCreate() {
        setCreateOpen(false);
        replaceQuery((params) => params.delete('new'));
    }

    function patch(
        id: number,
        payload: Record<string, string | number | null>,
    ): Promise<boolean | string> {
        return new Promise((resolve) => {
            router.patch(`${base}/entities/${id}`, payload, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => resolve(true),
                onError: (errors) =>
                    resolve(
                        Object.values(errors)[0] ??
                            t('Change could not be saved'),
                    ),
            });
        });
    }

    function saveField(
        entity: Entity,
        label: string,
        payload: Record<string, string | number | null>,
        undo: Record<string, string | number | null>,
    ) {
        void saveWithUndo(
            label,
            () => patch(entity.id, payload),
            () => patch(entity.id, undo),
        );
    }

    function makePrimary(entity: Entity) {
        router.post(
            `${base}/entities/${entity.id}/primary`,
            {},
            { preserveScroll: true },
        );
    }

    const columns = buildEntityColumns(t, countries, selectEntity, selectedId);

    return (
        <div className="le-root" data-workspace="direction">
            <Head title={t('Legal entities')} />

            <header className="le-page-head">
                <Breadcrumb>
                    <BreadcrumbList>
                        <BreadcrumbItem>{t('Direction')}</BreadcrumbItem>
                        <BreadcrumbSeparator />
                        <BreadcrumbItem>
                            <BreadcrumbPage>
                                {t('Legal entities')}
                            </BreadcrumbPage>
                        </BreadcrumbItem>
                    </BreadcrumbList>
                </Breadcrumb>
                <div className="le-head-title">
                    <h1 className="sr-only">{t('Legal entities')}</h1>
                    <Button variant="primary" size="sm" onClick={openCreate}>
                        <Plus size={15} />
                        {t('Add entity')}
                    </Button>
                </div>
            </header>

            {entities.length === 0 ? (
                <Panel className="le-empty">
                    <p className="le-muted">
                        {t(
                            'No legal entities yet. Add the first entity to set its country, currency and rules pack.',
                        )}
                    </p>
                    <Button variant="primary" size="sm" onClick={openCreate}>
                        <Plus size={15} />
                        {t('Add entity')}
                    </Button>
                </Panel>
            ) : (
                <SplitPane
                    id="access-legal-entities-split"
                    className="le-register-split"
                    defaultSize={52}
                    min={42}
                    max={54}
                    stackBelow={900}
                    startLabel={t('Legal entities')}
                    endLabel={t('Entity details')}
                    start={
                        <DataTable<Entity>
                            id="access-legal-entities-table"
                            title={t('Legal entities')}
                            heading={
                                <span className="le-total">{t('Total')}</span>
                            }
                            rows={entities}
                            columns={columns}
                            empty={t('No legal entities yet.')}
                            actions={(r) => [
                                {
                                    label: t('Open entity'),
                                    icon: actionIcons.open,
                                    run: () => selectEntity(r.id),
                                },
                                ...(!r.is_primary
                                    ? [
                                          {
                                              label: t('Make primary'),
                                              icon: actionIcons.approve,
                                              run: () => makePrimary(r),
                                          },
                                          {
                                              label: t('Archive entity'),
                                              icon: actionIcons.archive,
                                              danger: true,
                                              run: () => setArchiveTarget(r),
                                          },
                                      ]
                                    : []),
                            ]}
                        />
                    }
                    end={
                        selected ? (
                            <EntityDetailPanel
                                key={selected.id}
                                selected={selected}
                                organizationName={organization.name}
                                calendarsHref={
                                    canManageCalendars
                                        ? `${base}/calendars#accounting`
                                        : null
                                }
                                countries={countries}
                                legalForms={legalForms}
                                saveField={saveField}
                                onMakePrimary={makePrimary}
                                onOpenArchive={setArchiveTarget}
                            />
                        ) : (
                            <Panel>
                                <p className="le-muted">
                                    {t(
                                        'Select a legal entity to see and edit its details.',
                                    )}
                                </p>
                            </Panel>
                        )
                    }
                />
            )}

            {createOpen && (
                <AddEntityDialog
                    organization={organization}
                    countries={countries}
                    legalForms={legalForms}
                    base={base}
                    onClose={closeCreate}
                />
            )}

            {archiveTarget && (
                <ArchiveEntityDialog
                    target={archiveTarget}
                    base={base}
                    onClose={() => setArchiveTarget(null)}
                />
            )}
        </div>
    );
}
