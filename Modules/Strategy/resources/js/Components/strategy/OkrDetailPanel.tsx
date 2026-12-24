import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { Paperclip, Plus, X } from 'lucide-react';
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
import { KrCheckinSparkline } from './KrCheckinSparkline';
import { StatusPill } from './StatusPill';
import {
    fmtConfidence,
    fmtNum,
    pluralize,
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
    const { t } = useT();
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

    return (
        <Panel
            className="dir-side"
            aria-label="Objective details"
            title={objective.title}
            description={`${objective.perspectiveName} · ${objective.level} · ${objective.period.replace(/^FY/i, '')}`}
            actions={
                onClose ? (
                    <Button
                        variant="icon"
                        size="sm"
                        aria-label="Close panel"
                        onClick={onClose}
                    >
                        <X size={15} />
                    </Button>
                ) : undefined
            }
        >
            <div className="dir-pills">
                <StatusPill status={objective.status} />
                <PersonChip
                    id={objective.ownerId}
                    name={objective.ownerName}
                    full
                    size={22}
                />
                <span className="dir-badge">{objective.unitName}</span>
                <span className="dir-badge is-accent dir-num">
                    {fmtConfidence(formatter, objective.confidence, t)}
                </span>
            </div>

            {objective.description && (
                <p className="dir-muted">{objective.description}</p>
            )}

            <div className="dir-well-row">
                <span>Overall progress</span>
                <SegmentMeter value={objective.progress} />
                <b className="dir-num">{Math.round(objective.progress)}%</b>
            </div>

            {canEdit && (
                <div className="dir-row-actions">
                    <Button
                        size="sm"
                        onClick={() => onEditObjective(objective)}
                    >
                        Edit objective
                    </Button>
                    <Button
                        variant="primary"
                        size="sm"
                        onClick={() => setKrOpen((v) => !v)}
                    >
                        <Plus size={13} /> Add key result
                    </Button>
                </div>
            )}

            {krOpen && (
                <form className="dir-well dir-form" onSubmit={submitKr}>
                    <span className="dir-eyebrow">New key result</span>
                    <input
                        className="dir-input"
                        required
                        placeholder="Measurable outcome…"
                        value={krTitle}
                        onChange={(e) => setKrTitle(e.target.value)}
                    />
                    <div className="dir-form-row">
                        <Combobox
                            label="Metric type"
                            value={krType}
                            options={[
                                { value: 'percent', label: 'Percent (%)' },
                                { value: 'number', label: 'Number' },
                                { value: 'currency', label: 'Currency' },
                                { value: 'boolean', label: 'Yes / No' },
                            ]}
                            onChange={setKrType}
                        />
                        <Combobox
                            label="Direction"
                            value={krDir}
                            options={[
                                {
                                    value: 'increase',
                                    label: 'Higher is better',
                                },
                                { value: 'decrease', label: 'Lower is better' },
                                { value: 'maintain', label: 'Maintain' },
                            ]}
                            onChange={setKrDir}
                        />
                    </div>
                    <div className="dir-form-row">
                        <label className="dir-field">
                            Starting value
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
                            Target value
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
                            Unit
                            <input
                                className="dir-input"
                                required
                                value={krUnit}
                                onChange={(e) => setKrUnit(e.target.value)}
                            />
                        </label>
                    </div>
                    <div className="dir-field">
                        <span>Owner</span>
                        <MemberPicker
                            label="Key result owner"
                            value={krOwner}
                            members={data.members}
                            onChange={setKrOwner}
                        />
                    </div>
                    <div className="dir-row-actions">
                        <Button size="sm" onClick={() => setKrOpen(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" variant="primary" size="sm">
                            Save key result
                        </Button>
                    </div>
                </form>
            )}

            <div className="dir-divider" role="presentation" />

            <h3 className="dir-subhead">
                Key results ({objective.keyResults.length})
                <HelpTip label="Key results">
                    A key result is a measurable outcome that proves we are
                    achieving the objective — with a clear starting value,
                    target, and regular check-ins.
                </HelpTip>
            </h3>
            <div className="dir-stack-sm">
                {objective.keyResults.map((kr) => {
                    const isChecking = checkinKr?.id === kr.id;
                    return (
                        <div key={kr.id} className="dir-well dir-stack-sm">
                            <div className="dir-kr-head">
                                <strong>{kr.title}</strong>
                                <b className="dir-num">
                                    {Math.round(kr.progress)}%
                                </b>
                            </div>
                            <div className="dir-pills">
                                <small className="dir-muted">
                                    From{' '}
                                    {fmtNum(formatter, kr.baseline, kr.unit)} to{' '}
                                    {fmtNum(formatter, kr.target, kr.unit)} ·
                                    Now{' '}
                                    <b>
                                        {fmtNum(
                                            formatter,
                                            kr.currentValue,
                                            kr.unit,
                                        )}
                                    </b>
                                </small>
                            </div>
                            <div className="dir-row-actions">
                                <PersonChip
                                    id={kr.ownerId ?? undefined}
                                    name={kr.ownerName}
                                    size={20}
                                />
                                <span className="dir-badge">
                                    {fmtConfidence(formatter, kr.confidence, t)}
                                </span>
                            </div>
                            <SegmentMeter
                                value={kr.progress}
                                color={
                                    kr.progress >= 70
                                        ? 'var(--success)'
                                        : kr.progress >= 40
                                          ? 'var(--accent)'
                                          : 'var(--danger)'
                                }
                            />
                            <div className="dir-row-actions">
                                {(canEdit || kr.ownerId === data.me) && (
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            isChecking
                                                ? setCheckinKr(null)
                                                : openCheckin(kr)
                                        }
                                    >
                                        {isChecking
                                            ? 'Close check-in'
                                            : 'Check in'}
                                    </Button>
                                )}
                                <small className="dir-muted">
                                    {pluralize(kr.checkins.length, 'check-in')}
                                </small>
                            </div>

                            {isChecking && (
                                <form
                                    className="dir-form dir-checkin-form"
                                    onSubmit={submitCheckin}
                                >
                                    <div className="dir-form-row">
                                        <label className="dir-field">
                                            Date
                                            <DateField
                                                value={ciDate}
                                                onChange={setCiDate}
                                                required
                                            />
                                        </label>
                                        <label className="dir-field">
                                            Current value ({kr.unit})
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
                                        placeholder="Progress note, blockers, or next step…"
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
                                                : 'Attach evidence'}
                                        </Button>
                                        <Button
                                            type="submit"
                                            variant="primary"
                                            size="sm"
                                        >
                                            Save check-in
                                        </Button>
                                    </div>
                                </form>
                            )}

                            <KrCheckinSparkline
                                checkins={kr.checkins}
                                unit={kr.unit}
                            />
                        </div>
                    );
                })}
            </div>

            <MediaPicker
                open={pickerOpen}
                onClose={() => setPickerOpen(false)}
                onSelect={(items) => {
                    if (items[0]) setEvidence(items[0]);
                }}
                title="Attach check-in evidence"
            />
        </Panel>
    );
}
