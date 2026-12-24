import { useT } from '@/lib/i18n';
import { Head, router } from '@inertiajs/react';
import { Scale } from 'lucide-react';
import { useState } from 'react';
import { Combobox } from '@/components/design-system/Controls';
import { Panel } from '@/components/design-system/Panel';
import { SplitPane } from '@/components/design-system/SplitPane';
import '@Modules/Jurisdictions/resources/css/jurisdictions.css';
import { PackDetail } from '../../Components/jurisdictions/PackDetail';
import { PackTree } from '../../Components/jurisdictions/PackTree';
import { VerifyDialog } from '../../Components/jurisdictions/VerifyDialog';
import type { Props } from '../../Components/jurisdictions/types';

export default function JurisdictionsIndex({
    organization,
    packs,
    selected,
    canRecordReview,
    entity,
    entities,
}: Props) {
    const { t } = useT();
    const base = `/work/${organization.slug}/jurisdictions`;
    const [verifyOpen, setVerifyOpen] = useState(false);

    function navigate(query: { entity?: number; pack?: string }) {
        setVerifyOpen(false);
        router.get(base, query, { preserveScroll: true, preserveState: true });
    }

    function choosePack(code: string) {
        navigate({ entity: entity?.id, pack: code });
    }

    return (
        <div className="jpk-root" data-workspace="finance">
            <Head title={t('Country rules')} />

            <Panel className="jpk-page-head">
                <div className="jpk-head-title">
                    <span className="v-icon-tile">
                        <Scale size={18} />
                    </span>
                    <div>
                        <h1>{t('Country rules')}</h1>
                        <p>
                            {t(
                                'Accounting, tax and filing rules for each country this workspace works in.',
                            )}
                        </p>
                    </div>
                </div>
                {entities.length > 0 && (
                    <Combobox
                        className="jpk-entity"
                        label={t('Legal entity')}
                        placeholder={t('Choose a legal entity')}
                        options={entities.map((item) => ({
                            value: item.id,
                            label: `${item.name} · ${item.country}`,
                        }))}
                        value={entity?.id ?? ''}
                        onChange={(id) => navigate({ entity: Number(id) })}
                    />
                )}
            </Panel>

            <SplitPane
                id="jurisdictions-rules-split"
                defaultSize={38}
                min={28}
                max={58}
                stackBelow={900}
                startLabel={t('Rule packs')}
                endLabel={t('Rule pack details')}
                start={
                    <Panel
                        className="jpk-list-panel"
                        title={t('Rule packs')}
                        description={t(
                            'Frameworks, zones and countries, with the state of each pack.',
                        )}
                    >
                        <PackTree
                            packs={packs}
                            selectedCode={selected?.summary.code ?? null}
                            onChoose={choosePack}
                        />
                    </Panel>
                }
                end={
                    selected ? (
                        <PackDetail
                            selected={selected}
                            packs={packs}
                            entity={entity}
                            canRecordReview={canRecordReview}
                            onVerify={() => setVerifyOpen(true)}
                        />
                    ) : (
                        <Panel>
                            <p className="jpk-muted">
                                {t(
                                    'Select a rule pack to see its accounts, tax rates and filing obligations.',
                                )}
                            </p>
                        </Panel>
                    )
                }
            />

            {verifyOpen && selected && entity && canRecordReview && (
                <VerifyDialog
                    key={`${entity.id}:${selected.summary.code}`}
                    entity={entity}
                    selected={selected.summary}
                    base={base}
                    onClose={() => setVerifyOpen(false)}
                />
            )}
        </div>
    );
}
