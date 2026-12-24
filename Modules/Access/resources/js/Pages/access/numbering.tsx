import { useT } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { Hash } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useIsMobile } from '@/hooks/use-mobile';
import { DataTable } from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { SplitPane } from '@/components/design-system/SplitPane';
import '@Modules/Access/resources/css/numbering.css';
import { buildNumberingColumns } from '../../Components/access/NumberingColumns';
import { NumberingEditPanel } from '../../Components/access/NumberingEditPanel';
import { ClientCodeEditor } from '../../Components/access/ClientCodeEditor';
import {
    type NumberingProps,
    type Scheme,
} from '../../Components/access/numbering-helpers';

function queryOpen(): string | null {
    if (typeof window === 'undefined') return null;
    return new URLSearchParams(window.location.search).get('open');
}

function rememberOpen(key: string | null) {
    if (typeof window === 'undefined') return;
    const params = new URLSearchParams(window.location.search);
    if (key === null) params.delete('open');
    else params.set('open', key);
    const qs = params.toString();
    window.history.replaceState(
        {},
        '',
        window.location.pathname + (qs ? `?${qs}` : ''),
    );
}

const keyOf = (s: Scheme) =>
    s.legal_entity_id === null
        ? s.document_type
        : `${s.document_type}:${s.legal_entity_id}`;

export default function NumberingIndex({
    organization,
    canEdit,
    canManageClientCodes,
    schemes,
    entities,
}: NumberingProps) {
    const { t } = useT();
    const base = `/work/${organization.slug}/access`;
    const [openKey, setOpenKey] = useState<string | null>(
        () => queryOpen() ?? schemes[0]?.document_type ?? null,
    );
    const selected =
        schemes.find((s) => keyOf(s) === openKey) ??
        schemes.find((s) => s.document_type === openKey?.split(':')[0]) ??
        null;

    useEffect(() => {
        rememberOpen(openKey);
    }, [openKey]);

    const phone = useIsMobile();
    const picked = useRef(false);
    const columns = buildNumberingColumns(
        t,
        (id) => {
            const scheme = schemes.find((s) => s.id === id);
            if (scheme) {
                picked.current = true;
                setOpenKey(keyOf(scheme));
            }
        },
        phone,
    );

    // When the layout is stacked the panel sits far below the list: bring it into view.
    useEffect(() => {
        if (!picked.current) return;
        picked.current = false;
        const panel = document.getElementById('nm-edit');
        if (!panel) return;
        const top = panel.getBoundingClientRect().top;
        if (top > window.innerHeight * 0.6 || top < 0) {
            const calm = window.matchMedia(
                '(prefers-reduced-motion: reduce)',
            ).matches;
            panel.scrollIntoView({
                behavior: calm ? 'auto' : 'smooth',
                block: 'start',
            });
        }
    }, [openKey]);

    return (
        <div className="nm-root" data-workspace="direction">
            <Head title={t('Numbering')} />

            <Panel className="nm-page-head">
                <div className="nm-head-title">
                    <span className="v-icon-tile">
                        <Hash size={18} />
                    </span>
                    <div>
                        <h1>{t('Numbering')}</h1>
                        <p>
                            {t(
                                'How invoices, projects, employees and other records get their reference numbers.',
                            )}
                        </p>
                    </div>
                </div>
            </Panel>

            <SplitPane
                id="access-numbering-split"
                defaultSize={68}
                min={42}
                max={74}
                stackBelow={900}
                startLabel={t('Record types')}
                endLabel={t('Pattern')}
                start={
                    <div className="nm-left">
                        <DataTable<Scheme>
                            id="access-numbering-table"
                            title={t('Numbering')}
                            heading={
                                <span className="nm-total">{t('Total')}</span>
                            }
                            rows={schemes}
                            pageSize={25}
                            columns={columns}
                            empty={t('No numbering patterns yet.')}
                            actions={(r) => [
                                {
                                    label: t('Open pattern'),
                                    run: () => {
                                        picked.current = true;
                                        setOpenKey(keyOf(r));
                                    },
                                },
                            ]}
                        />
                    </div>
                }
                end={
                    <div className="nm-right" id="nm-edit">
                        {selected?.availability === 'planned' ? (
                            <Panel
                                title={
                                    <>
                                        {selected.label}{' '}
                                        <HelpTip label={t('Not in use')}>
                                            {t(
                                                'This numbering rule is not connected to record creation yet.',
                                            )}
                                        </HelpTip>
                                    </>
                                }
                                description={t('Not in use')}
                            >
                                <code>{selected.pattern}</code>
                            </Panel>
                        ) : selected ? (
                            <NumberingEditPanel
                                key={`${selected.id}:${selected.pattern}:${selected.reset}:${selected.start_at}`}
                                scheme={selected}
                                schemes={schemes}
                                entities={entities}
                                canEdit={canEdit}
                                base={base}
                                onCreated={(type, entityId) =>
                                    setOpenKey(`${type}:${entityId}`)
                                }
                            />
                        ) : (
                            <Panel>
                                <p className="nm-muted">
                                    {t(
                                        'Select a record type to see and change how its numbers look.',
                                    )}
                                </p>
                            </Panel>
                        )}
                        <Panel className="nm-code-note">
                            <span className="v-icon-tile is-sm">
                                <Hash size={16} />
                            </span>
                            <div>
                                <strong>
                                    {t('Client short code')}{' '}
                                    <HelpTip label={t('Client short code')}>
                                        {t(
                                            'It starts every project reference of that client, for example LOM-01 and LOM-02.',
                                        )}
                                    </HelpTip>
                                </strong>
                                <p className="nm-muted">
                                    {t(
                                        '3 or 4 unique capital letters. Editable until the first project.',
                                    )}
                                </p>
                                {canManageClientCodes && (
                                    <ClientCodeEditor
                                        organizationSlug={organization.slug}
                                    />
                                )}
                            </div>
                        </Panel>
                    </div>
                }
            />
        </div>
    );
}
