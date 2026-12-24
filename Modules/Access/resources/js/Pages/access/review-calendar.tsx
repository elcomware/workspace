import { Head, router } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import {
    Editor,
    field,
    submit,
} from '@/components/design-system/OperationsKit';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Access/resources/css/governance-review-calendar.css';

type Item = {
    id: number;
    title: string;
    status: string;
    revisionId: number | null;
    pendingRevisionId: number | null;
    baseWithdrawn: boolean;
    baseRevisionId: number | null;
    effectiveOn: string | null;
    dueOn: string | null;
    sourceReference: string | null;
    completedAt: string | null;
    hasScheduled: boolean;
    canComplete: boolean;
};
type Entity = { id: number; name: string; status: string };
type Props = {
    organization: string;
    entity: Entity | null;
    entities: Entity[];
    today: string;
    items: {
        data: Item[];
        current_page: number;
        last_page: number;
        total: number;
    } | null;
    history: {
        id: number;
        version: number;
        effectiveOn: string;
        dueOn: string;
        sourceReference: string | null;
        recordedAt: string;
        notApplied: boolean;
        withdrawn: boolean;
        withdrawnAt: string | null;
        completed: boolean;
    }[];
    historyTotal: number;
    historyPage: number;
    selectedItem: number | null;
    search: string;
};

export default function ReviewCalendar({
    organization,
    entity,
    entities,
    today,
    items,
    history,
    historyTotal,
    historyPage,
    selectedItem,
    search,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const base = `/work/${organization}/access/review-calendar`;
    const [searchText, setSearchText] = useState(search);
    const [editor, setEditor] = useState<{
        mode: 'create' | 'reschedule' | 'complete' | 'withdraw';
        item?: Item;
    } | null>(null);
    const canWrite = entity?.status === 'active';
    const nav = (query: Record<string, string | number | null>) =>
        router.get(
            base,
            Object.fromEntries(
                Object.entries({
                    entity: entity?.id ?? null,
                    search,
                    ...query,
                }).filter(([, v]) => v !== null),
            ),
            { preserveState: false, preserveScroll: true },
        );
    const label = (status: string) => {
        switch (status) {
            case 'completed':
                return t('Review completed');
            case 'late':
                return t('Past due');
            case 'due_today':
                return t('Due today');
            case 'withdrawn':
                return t('Revision withdrawn');
            case 'scheduled':
                return t('Scheduled');
            default:
                return t('Upcoming');
        }
    };
    const save = async (data: FormData) => {
        if (!editor || !entity) return false;
        if (editor.mode === 'withdraw') {
            return submit('post', `${base}/items/${editor.item!.id}/withdraw`, {
                entity: entity.id,
                revision_id: editor.item!.pendingRevisionId,
            });
        }
        if (editor.mode === 'complete') {
            return submit('post', `${base}/items/${editor.item!.id}/complete`, {
                entity: entity.id,
                revision_id: editor.item!.revisionId,
            });
        }
        const values = {
            entity: entity.id,
            effective_on: field(data, 'effective_on'),
            due_on: field(data, 'due_on'),
            source_reference: field(data, 'source_reference') || null,
        };
        return editor.mode === 'create'
            ? submit('post', `${base}/items`, {
                  ...values,
                  title: field(data, 'title'),
              })
            : submit('post', `${base}/items/${editor.item!.id}/revisions`, {
                  ...values,
                  base_revision_id: editor.item!.baseRevisionId,
                  base_withdrawn: editor.item!.baseWithdrawn,
              });
    };
    return (
        <>
            <Head title={t('Review calendar')} />
            <div className="governance-calendar">
                <header className="governance-calendar-header">
                    <div>
                        <span className="v-icon-tile">
                            <CalendarDays size={22} aria-hidden="true" />
                        </span>
                        <h1>{t('Review calendar')}</h1>
                        <HelpTip label={t('Review calendar')}>
                            {t(
                                'Enter review dates verified by your organisation. This calendar does not infer statutory deadlines.',
                            )}
                        </HelpTip>
                    </div>
                    {canWrite && (
                        <Button
                            variant="primary"
                            onClick={() => setEditor({ mode: 'create' })}
                        >
                            <Plus size={16} aria-hidden="true" />
                            {t('New review')}
                        </Button>
                    )}
                </header>
                <div className="governance-calendar-scope">
                    <div className="governance-entity">
                        <span>{t('Legal entity')}</span>
                        <Combobox
                            label={t('Legal entity')}
                            value={entity ? String(entity.id) : ''}
                            placeholder={t('Choose legal entity')}
                            options={entities.map((e) => ({
                                label: e.name,
                                value: String(e.id),
                            }))}
                            onChange={(value) =>
                                nav({
                                    entity: Number(value),
                                    item: null,
                                    page: 1,
                                })
                            }
                        />
                    </div>
                    <form
                        className="governance-calendar-actions"
                        onSubmit={(e) => {
                            e.preventDefault();
                            nav({ search: searchText, page: 1, item: null });
                        }}
                    >
                        <input
                            aria-label={t('Search reviews')}
                            placeholder={t('Search reviews')}
                            value={searchText}
                            maxLength={100}
                            onChange={(e) => setSearchText(e.target.value)}
                        />
                        <Button type="submit">{t('Search')}</Button>
                    </form>
                    <span>
                        {t('As at')} {f.date(today)}
                    </span>
                </div>
                {items && (
                    <Panel title={t('Review schedule')}>
                        <div className="governance-review-list">
                            {items.data.length === 0 && (
                                <p>
                                    {t('No reviews recorded for this entity.')}
                                </p>
                            )}
                            {items.data.map((item) => (
                                <div
                                    className="governance-history-row governance-review-entry"
                                    key={item.id}
                                >
                                    <div className="governance-review-title">
                                        <strong>{item.title}</strong>
                                        <small>
                                            {label(item.status)}
                                            {item.hasScheduled &&
                                                item.status !== 'scheduled' && (
                                                    <>
                                                        {' '}
                                                        ·{' '}
                                                        {t(
                                                            'Revision scheduled',
                                                        )}
                                                    </>
                                                )}
                                        </small>
                                    </div>
                                    <div className="governance-review-dates">
                                        <small>
                                            {t('Effective date')}:{' '}
                                            {f.date(item.effectiveOn)}
                                        </small>
                                        <strong>
                                            {t('Due date')}:{' '}
                                            {f.date(item.dueOn)}
                                        </strong>
                                    </div>
                                    <div className="governance-calendar-actions">
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                nav({
                                                    item: item.id,
                                                    page: items.current_page,
                                                })
                                            }
                                        >
                                            {t('View history')}
                                        </Button>
                                        {canWrite &&
                                            item.status !== 'completed' &&
                                            !item.hasScheduled && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setEditor({
                                                            mode: 'reschedule',
                                                            item,
                                                        })
                                                    }
                                                >
                                                    {t('Reschedule')}
                                                </Button>
                                            )}
                                        {canWrite &&
                                            item.pendingRevisionId !== null && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setEditor({
                                                            mode: 'withdraw',
                                                            item,
                                                        })
                                                    }
                                                >
                                                    {t(
                                                        'Withdraw scheduled revision',
                                                    )}
                                                </Button>
                                            )}
                                        {canWrite && item.canComplete && (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    setEditor({
                                                        mode: 'complete',
                                                        item,
                                                    })
                                                }
                                            >
                                                {t('Record completion')}
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                        {items.last_page > 1 && (
                            <div className="governance-calendar-actions">
                                <Button
                                    disabled={items.current_page <= 1}
                                    onClick={() =>
                                        nav({
                                            page: items.current_page - 1,
                                            item: selectedItem,
                                        })
                                    }
                                >
                                    {t('Previous')}
                                </Button>
                                <Button
                                    disabled={
                                        items.current_page >= items.last_page
                                    }
                                    onClick={() =>
                                        nav({
                                            page: items.current_page + 1,
                                            item: selectedItem,
                                        })
                                    }
                                >
                                    {t('Next')}
                                </Button>
                            </div>
                        )}
                    </Panel>
                )}
                {selectedItem && (
                    <Panel
                        title={t('Review history')}
                        actions={
                            <Button
                                onClick={() =>
                                    nav({
                                        item: null,
                                        page: items?.current_page ?? 1,
                                    })
                                }
                            >
                                {t('Close')}
                            </Button>
                        }
                    >
                        <div className="governance-review-history">
                            {history.map((rev) => (
                                <div
                                    key={rev.id}
                                    className="governance-history-row"
                                >
                                    <div>
                                        <strong>
                                            {t('Revision :number', {
                                                number: rev.version,
                                            })}
                                        </strong>
                                        <small>
                                            {t('Recorded')}{' '}
                                            {f.dateTime(rev.recordedAt)}
                                        </small>
                                        {rev.sourceReference && (
                                            <small>{rev.sourceReference}</small>
                                        )}
                                    </div>
                                    <div>
                                        <small>
                                            {t('Effective date')}:{' '}
                                            {f.date(rev.effectiveOn)}
                                        </small>
                                        <strong>
                                            {t('Due date')}: {f.date(rev.dueOn)}
                                        </strong>
                                        {rev.completed && (
                                            <span>
                                                <CheckCircle2 size={14} />
                                                {t('Review completed')}
                                            </span>
                                        )}
                                        {rev.withdrawn && (
                                            <small>
                                                {rev.withdrawnAt
                                                    ? t('Withdrawn :date', {
                                                          date: f.dateTime(
                                                              rev.withdrawnAt,
                                                          ),
                                                      })
                                                    : t('Revision withdrawn')}
                                            </small>
                                        )}
                                        {rev.notApplied && (
                                            <small>{t('Not applied')}</small>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                        {historyTotal > 50 && (
                            <div className="governance-calendar-actions">
                                <Button
                                    disabled={historyPage <= 1}
                                    onClick={() =>
                                        nav({
                                            item: selectedItem,
                                            history_page: historyPage - 1,
                                            page: items?.current_page ?? 1,
                                        })
                                    }
                                >
                                    {t('Previous')}
                                </Button>
                                <Button
                                    disabled={historyPage * 50 >= historyTotal}
                                    onClick={() =>
                                        nav({
                                            item: selectedItem,
                                            history_page: historyPage + 1,
                                            page: items?.current_page ?? 1,
                                        })
                                    }
                                >
                                    {t('Next')}
                                </Button>
                            </div>
                        )}
                    </Panel>
                )}
                {editor && (
                    <Editor
                        title={t(
                            editor.mode === 'create'
                                ? 'New review'
                                : editor.mode === 'reschedule'
                                  ? 'Reschedule'
                                  : editor.mode === 'withdraw'
                                    ? 'Withdraw scheduled revision'
                                    : 'Record completion',
                        )}
                        button={t(
                            editor.mode === 'complete'
                                ? 'Record completion'
                                : editor.mode === 'withdraw'
                                  ? 'Withdraw revision'
                                  : 'Save review',
                        )}
                        save={save}
                        close={() => setEditor(null)}
                    >
                        {editor.mode === 'withdraw' ? (
                            <p>
                                {t(
                                    'Withdraw this scheduled revision? Its original dates will remain in history.',
                                )}
                            </p>
                        ) : editor.mode === 'complete' ? (
                            <p>
                                {t(
                                    'Record completion of the effective review. Earlier and scheduled dates remain in history.',
                                )}
                            </p>
                        ) : (
                            <>
                                {editor.mode === 'create' && (
                                    <label>
                                        {t('Title')}
                                        <input
                                            name="title"
                                            required
                                            maxLength={120}
                                        />
                                    </label>
                                )}
                                <label>
                                    {t('Effective date')}
                                    <DateField
                                        name="effective_on"
                                        label={t('Effective date')}
                                        required
                                        defaultValue={
                                            editor.mode === 'create'
                                                ? today
                                                : ''
                                        }
                                        emptyLabel={t('Select a date')}
                                    />
                                </label>
                                <label>
                                    {t('Due date')}
                                    <DateField
                                        name="due_on"
                                        label={t('Due date')}
                                        required
                                        emptyLabel={t('Select a date')}
                                    />
                                </label>
                                <label>
                                    {t('Source reference (optional)')}
                                    <input
                                        name="source_reference"
                                        maxLength={320}
                                        defaultValue={
                                            editor.item?.sourceReference ?? ''
                                        }
                                    />
                                </label>
                            </>
                        )}
                    </Editor>
                )}
            </div>
        </>
    );
}
