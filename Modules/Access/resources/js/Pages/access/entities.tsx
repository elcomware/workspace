import { Head, router } from '@inertiajs/react';
import { Landmark, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/v11/Button';
import { saveWithUndo } from '@/components/v11/Controls';
import { DataTable } from '@/components/v11/DataTable';
import { Panel } from '@/components/v11/Panel';
import { SplitPane } from '@/components/v11/SplitPane';
import { actionIcons } from '@/components/v11/actionIcons';
import '../../../css/legal-entities.css';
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
}: Props) {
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
                        Object.values(errors)[0] ?? 'Change could not be saved',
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

    const columns = buildEntityColumns(countries, selectEntity);

    return (
        <div className="le-root" data-workspace="direction">
            <Head title="Legal entities" />

            <Panel className="le-page-head">
                <div className="le-head-title">
                    <span className="v-icon-tile">
                        <Landmark size={18} />
                    </span>
                    <div>
                        <h1>Legal entities</h1>
                        <p>
                            Organisations that file in this workspace and the
                            country rules they follow.
                        </p>
                    </div>
                </div>
                <Button variant="primary" onClick={openCreate}>
                    <Plus size={15} /> Add entity
                </Button>
            </Panel>

            {entities.length === 0 ? (
                <Panel className="le-empty">
                    <p className="le-muted">
                        No legal entities yet. Add the first entity to set its
                        country, currency and rules pack.
                    </p>
                    <Button variant="primary" onClick={openCreate}>
                        <Plus size={15} /> Add entity
                    </Button>
                </Panel>
            ) : (
                <SplitPane
                    id="access-legal-entities-split"
                    defaultSize={62}
                    min={42}
                    max={72}
                    stackBelow={900}
                    startLabel="Legal entities"
                    endLabel="Entity details"
                    start={
                        <DataTable<Entity>
                            id="access-legal-entities-table"
                            title="Legal entities"
                            heading={<span className="le-total">Total</span>}
                            rows={entities}
                            columns={columns}
                            empty="No legal entities yet."
                            actions={(r) => [
                                {
                                    label: 'Open entity',
                                    icon: actionIcons.open,
                                    run: () => selectEntity(r.id),
                                },
                                ...(!r.is_primary
                                    ? [
                                          {
                                              label: 'Make primary',
                                              icon: actionIcons.approve,
                                              run: () => makePrimary(r),
                                          },
                                          {
                                              label: 'Archive entity',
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
                                selected={selected}
                                organizationName={organization.name}
                                countries={countries}
                                legalForms={legalForms}
                                saveField={saveField}
                                onMakePrimary={makePrimary}
                                onOpenArchive={setArchiveTarget}
                            />
                        ) : (
                            <Panel>
                                <p className="le-muted">
                                    Select a legal entity to see and edit its
                                    details.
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
