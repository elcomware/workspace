import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import {
    CalendarCheck2,
    CheckCircle2,
    Coins,
    Gauge,
    GraduationCap,
    ListChecks,
    Network,
    Paperclip,
    Pencil,
    Plus,
    Target,
    X,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox, MemberPicker } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    MediaPicker,
    type PickedMedia,
} from '@/components/design-system/MediaPicker';
import { Panel } from '@/components/design-system/Panel';
import { PersonChip } from '@/components/design-system/PersonChip';
import { Slider } from '@/components/design-system/Slider';
import { SegmentMeter } from '@/components/design-system/charts';
import '@Modules/Strategy/resources/css/strategy-objectives.css';
import { KrCheckinSparkline } from './KrCheckinSparkline';
import { StatusPill } from './StatusPill';
import {
    fmtConfidence,
    fmtNum,
    perspectiveLabel,
    type DirectionData,
    type DirectionObjective,
    type KeyResult,
} from './types';

export function OkrDetailPanel({
    objective,
    data,
    base,
    onClose,
    onEditObjective,
}: {
    objective: DirectionObjective;
    data: DirectionData;
    base: string;
    onClose?: () => void;
    onEditObjective: (obj: DirectionObjective) => void;
}) {
    const formatter = useFormat();
    const { t, tc } = useT();
    const [checkinKr, setCheckinKr] = useState<KeyResult | null>(null);
    const [ciDate, setCiDate] = useState(data.today);
    const [ciValue, setCiValue] = useState('');
    const [ciConf, setCiConf] = useState(70);
    const [ciComment, setCiComment] = useState('');
    const [evidence, setEvidence] = useState<PickedMedia | null>(null);
    const [pickerOpen, setPickerOpen] = useState(false);

    const [krOpen, setKrOpen] = useState(false);
    const [krTitle, setKrTitle] = useState('');
    const [krType, setKrType] = useState('percent');
    const [krUnit, setKrUnit] = useState('%');
    const [krBase, setKrBase] = useState('0');
    const [krTarget, setKrTarget] = useState('100');
    const [krDir, setKrDir] = useState('increase');
    const [krOwner, setKrOwner] = useState(String(objective.ownerId));

    const openCheckin = (kr: KeyResult) => {
        setCheckinKr(kr);
        setCiDate(data.today);
        setCiValue(String(kr.currentValue));
        setCiConf(kr.confidence);
        setCiComment('');
        setEvidence(null);
    };

    const submitCheckin = (e: FormEvent) => {
        e.preventDefault();
        if (!checkinKr) return;
        router.post(
            `${base}/key-results/${checkinKr.id}/checkins`,
            {
                observed_on: ciDate,
                value: Number(ciValue),
                confidence: ciConf,
                comment: ciComment,
                evidence_asset_id: evidence?.id ?? null,
                evidence_title: evidence?.title ?? null,
            },
            {
                preserveScroll: true,
                onSuccess: () => setCheckinKr(null),
            },
        );
    };

    const submitKr = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            `${base}/okrs/${objective.id}/key-results`,
            {
                title: krTitle,
                owner_id: Number(krOwner),
                metric_type: krType,
                unit: krUnit,
                baseline: Number(krBase),
                target: Number(krTarget),
                direction: krDir,
                method: 'latest',
                confidence: 70,
                weight: 1,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setKrOpen(false);
                    setKrTitle('');
                },
            },
        );
    };

    const canEdit = data.canManage || objective.ownerId === data.me;
    const ObjectiveIcon =
        objective.perspectiveCode === 'learning' ? GraduationCap : Target;
    const objectiveTone =
        objective.status === 'on_track' || objective.status === 'achieved'
            ? 'tone-success'
            : objective.status === 'at_risk'
              ? 'tone-warning'
              : objective.status === 'off_track'
                ? 'tone-danger'
                : '';
    const objectiveColor =
        objective.status === 'on_track' || objective.status === 'achieved'
            ? 'var(--success)'
            : objective.status === 'at_risk'
              ? 'var(--warning)'
              : objective.status === 'off_track'
                ? 'var(--danger)'
                : 'var(--ws)';
    const objectiveLevel =
        objective.level === 'company'
            ? t('Company')
            : objective.level === 'unit'
              ? t('Unit')
              : objective.level === 'team'
                ? t('Team')
                : objective.level;

    return (
        <Panel
            className="dir-side okr-inspector"
            data-workspace="direction"
            aria-label={t('Objective details')}
            title={
                <>
                    <span className={'v-icon-tile ' + objectiveTone}>
                        <ObjectiveIcon size={19} aria-hidden />
                    </span>
                    <span className="okr-objective-title">
                        {objective.title}
                    </span>
                </>
            }
            description={`${perspectiveLabel(objective.perspectiveCode, objective.perspectiveName, t)} · ${objectiveLevel} · ${objective.period.replace(/^FY/i, '')}`}
            actions={
                <div className="dir-row-actions">
                    <StatusPill status={objective.status} />
                    {onClose && (
                        <Button
                            variant="icon"
                            size="sm"
                            aria-label={t('Close panel')}
                            onClick={onClose}
                        >
                            <X size={15} />
                        </Button>
                    )}
                </div>
            }
        >
            <div className="okr-objective-meta">
                <PersonChip
                    id={objective.ownerId}
                    name={objective.ownerName}
                    full
                    size={22}
                />
                <span>
                    <Network size={15} aria-hidden /> {objective.unitName}
                </span>
                <span className="dir-num">
                    <Gauge size={15} aria-hidden />
                    {fmtConfidence(formatter, objective.confidence, t)}
                </span>
            </div>

            {objective.description && (
                <p className="okr-objective-description">
                    {objective.description}
                </p>
            )}

            <div className="okr-summary-line">
                <div className="okr-overall-progress">
                    <div>
                        <strong>{t('Overall progress')}</strong>
                        <b className="dir-num">
                            {formatter.percent(objective.progress / 100)}
                        </b>
                    </div>
                    <SegmentMeter
                        value={objective.progress}
                        color={objectiveColor}
                        continuous
                    />
                </div>
                {canEdit && (
                    <div className="dir-row-actions">
                        <Button
                            size="sm"
                            onClick={() => onEditObjective(objective)}
                        >
                            <Pencil size={13} aria-hidden />{' '}
                            {t('Edit objective')}
                        </Button>
                        <Button
                            size="sm"
                            aria-expanded={krOpen}
                            onClick={() => setKrOpen((v) => !v)}
                        >
                            <Plus size={13} /> {t('Add key result')}
                        </Button>
                    </div>
                )}
            </div>

            {krOpen && (
                <form className="dir-well dir-form" onSubmit={submitKr}>
                    <span className="dir-eyebrow">{t('New key result')}</span>
                    <input
                        className="dir-input"
                        required
                        placeholder={t('Measurable outcome…')}
                        value={krTitle}
                        onChange={(e) => setKrTitle(e.target.value)}
                    />
                    <div className="dir-form-row">
                        <Combobox
                            label={t('Metric type')}
                            value={krType}
                            options={[
                                { value: 'percent', label: t('Percent (%)') },
                                { value: 'number', label: t('Number') },
                                { value: 'currency', label: t('Currency') },
                                { value: 'boolean', label: t('Yes / No') },
                            ]}
                            onChange={setKrType}
                        />
                        <Combobox
                            label={t('Direction')}
                            value={krDir}
                            options={[
                                {
                                    value: 'increase',
                                    label: t('Higher is better'),
                                },
                                {
                                    value: 'decrease',
                                    label: t('Lower is better'),
                                },
                                { value: 'maintain', label: t('Maintain') },
                            ]}
                            onChange={setKrDir}
                        />
                    </div>
                    <div className="dir-form-row">
                        <label className="dir-field">
                            {t('Starting value')}
                            <input
                                className="dir-input"
                                type="number"
                                step="any"
                                required
                                value={krBase}
                                onChange={(e) => setKrBase(e.target.value)}
                            />
                        </label>
                        <label className="dir-field">
                            {t('Target value')}
                            <input
                                className="dir-input"
                                type="number"
                                step="any"
                                required
                                value={krTarget}
                                onChange={(e) => setKrTarget(e.target.value)}
                            />
                        </label>
                        <label className="dir-field">
                            {t('Unit')}
                            <input
                                className="dir-input"
                                required
                                value={krUnit}
                                onChange={(e) => setKrUnit(e.target.value)}
                            />
                        </label>
                    </div>
                    <div className="dir-field">
                        <span>{t('Owner')}</span>
                        <MemberPicker
                            label={t('Key result owner')}
                            value={krOwner}
                            members={data.members}
                            onChange={setKrOwner}
                        />
                    </div>
                    <div className="dir-row-actions">
                        <Button size="sm" onClick={() => setKrOpen(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" variant="primary" size="sm">
                            {t('Save key result')}
                        </Button>
                    </div>
                </form>
            )}

            <div className="dir-divider" role="presentation" />

            <h3 className="dir-subhead okr-results-heading">
                {t('Key results')} (
                {formatter.number(objective.keyResults.length)})
                <HelpTip label={t('Key results')}>
                    {t(
                        'A key result is a measurable outcome that proves we are achieving the objective — with a clear starting value, target, and regular check-ins.',
                    )}
                </HelpTip>
            </h3>
            <div className="dir-stack-sm">
                {objective.keyResults.map((kr) => {
                    const isChecking = checkinKr?.id === kr.id;
                    const KrIcon =
                        kr.metricType === 'percent'
                            ? Gauge
                            : kr.metricType === 'currency'
                              ? Coins
                              : kr.metricType === 'boolean'
                                ? CheckCircle2
                                : ListChecks;
                    const resultColor =
                        kr.progress >= 70
                            ? 'var(--success)'
                            : kr.progress >= 40
                              ? 'var(--accent)'
                              : 'var(--danger)';
                    return (
                        <Panel key={kr.id} className="okr-kr-card">
                            <div className="okr-kr-main">
                                <div className="okr-kr-copy">
                                    <div className="okr-kr-title">
                                        <span
                                            className={
                                                'v-icon-tile is-sm ' +
                                                (kr.progress >= 70
                                                    ? 'tone-success'
                                                    : kr.progress >= 40
                                                      ? 'tone-warning'
                                                      : 'tone-danger')
                                            }
                                        >
                                            <KrIcon size={15} aria-hidden />
                                        </span>
                                        <strong>{kr.title}</strong>
                                    </div>
                                    <small className="okr-kr-values">
                                        <span>
                                            {t('Start')}:{' '}
                                            {fmtNum(
                                                formatter,
                                                kr.baseline,
                                                kr.unit,
                                            )}
                                        </span>
                                        <span>
                                            {t('Target')}:{' '}
                                            {fmtNum(
                                                formatter,
                                                kr.target,
                                                kr.unit,
                                            )}
                                        </span>
                                        <span>
                                            {t('Actual')}:{' '}
                                            <b>
                                                {fmtNum(
                                                    formatter,
                                                    kr.currentValue,
                                                    kr.unit,
                                                )}
                                            </b>
                                        </span>
                                    </small>
                                    <div className="okr-kr-progress">
                                        <SegmentMeter
                                            value={kr.progress}
                                            color={resultColor}
                                            continuous
                                        />
                                        <b className="dir-num">
                                            {formatter.percent(
                                                kr.progress / 100,
                                            )}
                                        </b>
                                    </div>
                                </div>
                                {kr.checkins.length > 0 && (
                                    <div className="okr-kr-trend">
                                        <KrCheckinSparkline
                                            checkins={kr.checkins}
                                            unit={kr.unit}
                                        />
                                    </div>
                                )}
                            </div>
                            <div className="okr-kr-meta">
                                <PersonChip
                                    id={kr.ownerId ?? undefined}
                                    name={kr.ownerName}
                                    size={20}
                                />
                                <span>
                                    <Gauge size={13} aria-hidden />
                                    {fmtConfidence(formatter, kr.confidence, t)}
                                </span>
                                <span>
                                    <CalendarCheck2 size={13} aria-hidden />
                                    {tc(
                                        ':formatted check-in|:formatted check-ins',
                                        kr.checkins.length,
                                        {
                                            formatted: formatter.number(
                                                kr.checkins.length,
                                            ),
                                        },
                                    )}
                                </span>
                                {(canEdit || kr.ownerId === data.me) && (
                                    <Button
                                        size="sm"
                                        aria-expanded={isChecking}
                                        onClick={() =>
                                            isChecking
                                                ? setCheckinKr(null)
                                                : openCheckin(kr)
                                        }
                                    >
                                        {isChecking
                                            ? t('Close check-in')
                                            : t('Check in')}
                                    </Button>
                                )}
                            </div>

                            {isChecking && (
                                <form
                                    className="dir-form dir-checkin-form"
                                    onSubmit={submitCheckin}
                                >
                                    <div className="dir-form-row">
                                        <label className="dir-field">
                                            {t('Date')}
                                            <DateField
                                                value={ciDate}
                                                onChange={setCiDate}
                                                required
                                            />
                                        </label>
                                        <label className="dir-field">
                                            {t('Current value')} ({kr.unit})
                                            <input
                                                className="dir-input"
                                                type="number"
                                                step="any"
                                                required
                                                value={ciValue}
                                                onChange={(e) =>
                                                    setCiValue(e.target.value)
                                                }
                                            />
                                        </label>
                                    </div>
                                    <Slider
                                        label={fmtConfidence(
                                            formatter,
                                            ciConf,
                                            t,
                                        )}
                                        min={0}
                                        max={100}
                                        step={5}
                                        value={ciConf}
                                        onChange={setCiConf}
                                    />
                                    <textarea
                                        className="dir-textarea"
                                        rows={2}
                                        placeholder={t(
                                            'Progress note, blockers, or next step…',
                                        )}
                                        value={ciComment}
                                        onChange={(e) =>
                                            setCiComment(e.target.value)
                                        }
                                    />
                                    <div className="dir-row-actions">
                                        <Button
                                            size="sm"
                                            onClick={() => setPickerOpen(true)}
                                        >
                                            <Paperclip size={13} />
                                            {evidence
                                                ? evidence.title
                                                : t('Attach evidence')}
                                        </Button>
                                        <Button
                                            type="submit"
                                            variant="primary"
                                            size="sm"
                                        >
                                            {t('Save check-in')}
                                        </Button>
                                    </div>
                                </form>
                            )}
                        </Panel>
                    );
                })}
            </div>

            <MediaPicker
                open={pickerOpen}
                onClose={() => setPickerOpen(false)}
                onSelect={(items) => {
                    if (items[0]) setEvidence(items[0]);
                }}
                title={t('Attach check-in evidence')}
            />
        </Panel>
    );
}
