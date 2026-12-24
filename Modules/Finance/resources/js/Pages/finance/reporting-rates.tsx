import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ArrowRightLeft, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    Editor,
    field,
    submit,
} from '@/components/design-system/OperationsKit';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Finance/resources/css/reporting-rates.css';

type Version = {
    id: number;
    version: number;
    rate: string;
    sourceReference: string;
    recordedAt: string;
};
type Entry = {
    id: number;
    baseCurrency: string;
    quoteCurrency: string;
    rateOn: string;
};
type Entity = { id: number; name: string; currency: string; status: string };
type Props = {
    organization: string;
    today: string;
    entities: Entity[];
    entity: Entity | null;
    entries: {
        data: (Entry & { latest: Version | null })[];
        current_page: number;
        last_page: number;
    } | null;
    selectedEntry: Entry | null;
    history: Version[];
    historyCalendar: { start: string; end: string; confirmed: boolean } | null;
    historyPage: number;
    historyLastPage: number;
};

export default function ReportingRates({
    organization,
    today,
    entities,
    entity,
    entries,
    selectedEntry,
    history,
    historyCalendar,
    historyPage,
    historyLastPage,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const finance = `/work/${organization}/finance`;
    const base = `${finance}/settings/reporting-rates`;
    const [editor, setEditor] = useState<'record' | 'correct' | null>(null);
    const current = historyPage === 1 ? history[0] : undefined;
    const canEdit = entity?.status === 'active';
    const navigate = (
        entityId: number,
        page = 1,
        entry?: number,
        versionPage = 1,
    ) => {
        router.get(
            base,
            {
                entity: entityId,
                ...(page > 1 ? { page } : {}),
                ...(entry ? { entry } : {}),
                ...(versionPage > 1 ? { history_page: versionPage } : {}),
            },
            { preserveScroll: true },
        );
    };
    const save = async (data: FormData) => {
        if (!entity) return false;
        const values = {
            entity: entity.id,
            rate: field(data, 'rate'),
            source_reference: field(data, 'source_reference'),
        };
        if (editor === 'correct' && selectedEntry && current) {
            return submit(
                'post',
                `${base}/entries/${selectedEntry.id}/corrections`,
                {
                    ...values,
                    expected_version_id: current.id,
                },
            );
        }
        if (editor !== 'record') return false;

        return submit('post', base, {
            ...values,
            quote_currency: field(data, 'quote_currency'),
            rate_on: field(data, 'rate_on'),
        });
    };
    const equation = (entry: Entry, rate: string) =>
        `1 ${entry.baseCurrency} = ${rate} ${entry.quoteCurrency}`;
    const pageButtons = (
        page: number,
        last: number,
        changePage: (page: number) => void,
    ) =>
        last > 1 && (
            <div className="reporting-rate-controls">
                <Button
                    size="sm"
                    disabled={page <= 1}
                    onClick={() => changePage(page - 1)}
                >
                    {t('Previous')}
                </Button>
                <Button
                    size="sm"
                    disabled={page >= last}
                    onClick={() => changePage(page + 1)}
                >
                    {t('Next')}
                </Button>
            </div>
        );

    return (
        <>
            <Head title={t('Reporting rates')} />
            <div className="reporting-rate-page">
                <Link
                    href={`${finance}?section=reports`}
                    className="reporting-rate-back"
                >
                    <ArrowLeft size={16} aria-hidden="true" />
                    {t('Reports')}
                </Link>
                <header className="reporting-rate-heading">
                    <div>
                        <span className="v-icon-tile">
                            <ArrowRightLeft size={20} aria-hidden="true" />
                        </span>
                        <h1>{t('Reporting rates')}</h1>
                        <HelpTip label={t('About reporting rates')}>
                            {t(
                                'Record quote units for one unit of the entity’s functional currency. Recorded rates are not approved or used in reports or postings.',
                            )}
                        </HelpTip>
                    </div>
                    {canEdit && (
                        <Button
                            variant="primary"
                            onClick={() => setEditor('record')}
                        >
                            <Plus size={16} aria-hidden="true" />
                            {t('Record rate')}
                        </Button>
                    )}
                </header>
                <Panel>
                    <div className="reporting-rate-scope">
                        <Combobox
                            label={t('Legal entity')}
                            value={entity ? String(entity.id) : ''}
                            placeholder={t('Choose legal entity')}
                            options={entities.map((candidate) => ({
                                label: candidate.name,
                                value: String(candidate.id),
                            }))}
                            onChange={(value) =>
                                value && navigate(Number(value))
                            }
                        />
                        {entity && (
                            <small>
                                {t('Functional currency')}: {entity.currency}
                            </small>
                        )}
                    </div>
                </Panel>
                {entity && entries ? (
                    <div className="reporting-rate-desk">
                        <Panel title={t('Recorded rates')}>
                            {entries.data.length === 0 && (
                                <p>
                                    {t(
                                        'No reporting rates recorded for this entity.',
                                    )}
                                </p>
                            )}
                            <ul className="reporting-rate-list">
                                {entries.data.map((entry) => (
                                    <li key={entry.id}>
                                        <div>
                                            <small>
                                                {f.date(entry.rateOn)}
                                            </small>
                                            <strong>
                                                {entry.latest
                                                    ? equation(
                                                          entry,
                                                          entry.latest.rate,
                                                      )
                                                    : `${entry.baseCurrency} → ${entry.quoteCurrency}`}
                                            </strong>
                                        </div>
                                        <Button
                                            size="sm"
                                            aria-pressed={
                                                entry.id === selectedEntry?.id
                                            }
                                            onClick={() =>
                                                navigate(
                                                    entity.id,
                                                    entries.current_page,
                                                    entry.id,
                                                )
                                            }
                                        >
                                            {t('View history')}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                            {pageButtons(
                                entries.current_page,
                                entries.last_page,
                                (page) => navigate(entity.id, page),
                            )}
                        </Panel>
                        {selectedEntry && (
                            <Panel
                                title={t('Rate history')}
                                actions={
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            navigate(
                                                entity.id,
                                                entries.current_page,
                                            )
                                        }
                                    >
                                        {t('Close')}
                                    </Button>
                                }
                            >
                                <div className="reporting-rate-history-head">
                                    <strong>
                                        {selectedEntry.baseCurrency} →{' '}
                                        {selectedEntry.quoteCurrency} ·{' '}
                                        {f.date(selectedEntry.rateOn)}
                                    </strong>
                                    <small>
                                        {historyCalendar
                                            ? `${t(historyCalendar.confirmed ? 'Fiscal year' : 'Projected accounting year')}: ${f.date(historyCalendar.start)} – ${f.date(historyCalendar.end)}`
                                            : t('Fiscal year not recorded')}
                                    </small>
                                    {canEdit && current && (
                                        <Button
                                            size="sm"
                                            onClick={() => setEditor('correct')}
                                        >
                                            {t('Correct rate')}
                                        </Button>
                                    )}
                                </div>
                                <ul className="reporting-rate-list">
                                    {history.map((version) => (
                                        <li key={version.id}>
                                            <div>
                                                <small>
                                                    {t('Version')}{' '}
                                                    {version.version} ·{' '}
                                                    {f.dateTime(
                                                        version.recordedAt,
                                                    )}
                                                </small>
                                                <strong>
                                                    {equation(
                                                        selectedEntry,
                                                        version.rate,
                                                    )}
                                                </strong>
                                                <span>
                                                    {version.sourceReference}
                                                </span>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                                {pageButtons(
                                    historyPage,
                                    historyLastPage,
                                    (page) =>
                                        navigate(
                                            entity.id,
                                            entries.current_page,
                                            selectedEntry.id,
                                            page,
                                        ),
                                )}
                            </Panel>
                        )}
                    </div>
                ) : (
                    <Panel>
                        <p>
                            {t('Choose an entity to see its reporting rates.')}
                        </p>
                    </Panel>
                )}
                {entity && editor && (
                    <Editor
                        title={t(
                            editor === 'record'
                                ? 'Record rate'
                                : 'Correct rate',
                        )}
                        button={t(
                            editor === 'record'
                                ? 'Record rate'
                                : 'Save correction',
                        )}
                        save={save}
                        close={() => setEditor(null)}
                    >
                        {editor === 'record' ? (
                            <>
                                <label>
                                    {t('Rate date')}
                                    <DateField
                                        required
                                        name="rate_on"
                                        label={t('Rate date')}
                                        defaultValue={today}
                                        emptyLabel={t('Select a date')}
                                    />
                                </label>
                                <label>
                                    {t('Quote currency')}
                                    <input
                                        name="quote_currency"
                                        required
                                        minLength={3}
                                        maxLength={3}
                                        pattern="[A-Za-z]{3}"
                                    />
                                </label>
                            </>
                        ) : (
                            selectedEntry && (
                                <p>
                                    {selectedEntry.baseCurrency} →{' '}
                                    {selectedEntry.quoteCurrency} ·{' '}
                                    {f.date(selectedEntry.rateOn)}
                                </p>
                            )
                        )}
                        <label>
                            {t('Quote units per 1 :currency', {
                                currency:
                                    selectedEntry && editor === 'correct'
                                        ? selectedEntry.baseCurrency
                                        : entity.currency,
                            })}
                            <input
                                name="rate"
                                inputMode="decimal"
                                required
                                maxLength={25}
                                defaultValue={
                                    editor === 'correct'
                                        ? current?.rate
                                        : undefined
                                }
                            />
                        </label>
                        <small>
                            {t(
                                'Use a decimal point, with up to 12 digits on either side.',
                            )}
                        </small>
                        <label>
                            {t('Source reference')}
                            <input
                                name="source_reference"
                                required
                                maxLength={320}
                                defaultValue={
                                    editor === 'correct'
                                        ? current?.sourceReference
                                        : undefined
                                }
                            />
                        </label>
                    </Editor>
                )}
            </div>
        </>
    );
}
