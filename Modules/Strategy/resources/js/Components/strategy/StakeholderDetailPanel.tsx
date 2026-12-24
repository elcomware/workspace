import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { StatusPill } from './StatusPill';
import {
    fmtDate,
    fmtNum,
    type DirectionData,
    type StakeCommitment,
    type StakeholderProfile,
} from './types';

export function StakeholderDetailPanel({
    profile,
    data,
    base,
}: {
    profile: StakeholderProfile;
    data: DirectionData;
    base: string;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const [name, setName] = useState(profile.name);
    const [power, setPower] = useState(String(profile.power));
    const [interest, setInterest] = useState(String(profile.interestLevel));
    const [strategy, setStrategy] = useState(profile.engagementStrategy);
    const [notes, setNotes] = useState(profile.notes);

    const [recordingStake, setRecordingStake] =
        useState<StakeCommitment | null>(null);
    const [rDate, setRDate] = useState(data.today);
    const [rValue, setRValue] = useState('');
    const [rNote, setRNote] = useState('');

    useEffect(() => {
        setName(profile.name);
        setPower(String(profile.power));
        setInterest(String(profile.interestLevel));
        setStrategy(profile.engagementStrategy);
        setNotes(profile.notes);
        setRecordingStake(null);
    }, [profile]);

    const saveProfile = (e: FormEvent) => {
        e.preventDefault();
        router.put(
            `${base}/stakeholders/${profile.id}`,
            {
                name,
                power: Number(power),
                interest_level: Number(interest),
                engagement_strategy: strategy,
                notes,
            },
            { preserveScroll: true },
        );
    };

    const submitReading = (e: FormEvent) => {
        e.preventDefault();
        if (!recordingStake) return;
        router.post(
            `${base}/stakes/${recordingStake.id}/readings`,
            { date: rDate, value: Number(rValue), note: rNote },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRecordingStake(null);
                    setRValue('');
                    setRNote('');
                },
            },
        );
    };

    return (
        <Panel
            className="dir-side"
            aria-label="Stakeholder details"
            title={profile.name}
            description={`Power ${profile.power} of 5 · Interest ${profile.interestLevel} of 5`}
            actions={
                <div className="dir-pills">
                    <span className="dir-badge is-ok">
                        {profile.metCount} met
                    </span>
                    {profile.shortfallCount > 0 && (
                        <span className="dir-badge is-bad">
                            {profile.shortfallCount} shortfall
                        </span>
                    )}
                </div>
            }
        >
            <div className="dir-stack-sm">
                <h3 className="dir-subhead">
                    Commitments and latest readings ({profile.stakes.length})
                    <HelpTip label="Stakeholder commitments">
                        Promises made to this group and the most recent verified
                        reading showing whether we met each one.
                    </HelpTip>
                </h3>
                {profile.stakes.length === 0 ? (
                    <p className="dir-muted">
                        No commitments linked to this group yet.
                    </p>
                ) : (
                    <div className="dir-stack-sm">
                        {profile.stakes.map((st) => {
                            const isRecording = recordingStake?.id === st.id;
                            return (
                                <div
                                    key={st.id}
                                    className="dir-well dir-stack-sm"
                                >
                                    <div className="dir-kr-head">
                                        <strong>{st.title}</strong>
                                        <StatusPill
                                            status={st.status.toLowerCase()}
                                        />
                                    </div>
                                    <small className="dir-muted">
                                        {st.measure || st.goalTitle} ·{' '}
                                        {t('Target')}{' '}
                                        {fmtNum(
                                            formatter,
                                            st.target,
                                            st.symbol,
                                        )}
                                        {st.source === 'Direct'
                                            ? ' · Measured directly'
                                            : ' · Pulled from objective'}
                                    </small>
                                    <div className="dir-spark-meta">
                                        <span>
                                            {t('Annual result')} · {st.year}
                                        </span>
                                        <strong className="dir-num">
                                            {fmtNum(
                                                formatter,
                                                st.actual,
                                                st.symbol,
                                            )}
                                        </strong>
                                    </div>
                                    {st.lastReading ? (
                                        <div className="dir-spark-meta">
                                            <span className="dir-num">
                                                {t('Latest reading')}:{' '}
                                                <b>
                                                    {fmtNum(
                                                        formatter,
                                                        st.lastReading.value,
                                                        st.symbol,
                                                    )}
                                                </b>
                                            </span>
                                            <span>
                                                {fmtDate(
                                                    formatter,
                                                    st.lastReading.date,
                                                )}{' '}
                                                ·{' '}
                                                {st.lastReading.by ??
                                                    (st.lastReading.source ===
                                                    'key_result'
                                                        ? t('Key result source')
                                                        : st.lastReading
                                                                .source ===
                                                            'contribution'
                                                          ? t(
                                                                'Contribution source',
                                                            )
                                                          : t(
                                                                'Manual reading',
                                                            ))}
                                            </span>
                                        </div>
                                    ) : (
                                        <small className="dir-muted">
                                            No reading recorded yet.
                                        </small>
                                    )}
                                    {st.source === 'Direct' &&
                                        data.canManage && (
                                            <div className="dir-row-actions">
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setRecordingStake(
                                                            isRecording
                                                                ? null
                                                                : st,
                                                        )
                                                    }
                                                >
                                                    {isRecording
                                                        ? 'Cancel'
                                                        : 'Record reading'}
                                                </Button>
                                            </div>
                                        )}
                                    {isRecording && (
                                        <form
                                            className="dir-form dir-checkin-form"
                                            onSubmit={submitReading}
                                        >
                                            <div className="dir-form-row">
                                                <label className="dir-field">
                                                    Date
                                                    <DateField
                                                        value={rDate}
                                                        onChange={setRDate}
                                                        required
                                                    />
                                                </label>
                                                <label className="dir-field">
                                                    Value ({st.symbol})
                                                    <input
                                                        className="dir-input"
                                                        type="number"
                                                        step="any"
                                                        required
                                                        value={rValue}
                                                        onChange={(e) =>
                                                            setRValue(
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </div>
                                            <input
                                                className="dir-input"
                                                required
                                                placeholder="Source or observation note…"
                                                value={rNote}
                                                onChange={(e) =>
                                                    setRNote(e.target.value)
                                                }
                                            />
                                            <Button
                                                type="submit"
                                                variant="primary"
                                                size="sm"
                                            >
                                                Save reading
                                            </Button>
                                        </form>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>

            <div className="dir-divider" role="presentation" />

            <form className="dir-form" onSubmit={saveProfile}>
                <span className="dir-eyebrow">Engagement profile</span>
                <label className="dir-field">
                    Group name
                    <input
                        className="dir-input"
                        required
                        value={name}
                        onChange={(e) => setName(e.target.value)}
                        disabled={!data.canManage}
                    />
                </label>
                <div className="dir-form-row">
                    <label className="dir-field">
                        Power (1 to 5)
                        <input
                            className="dir-input"
                            type="number"
                            min={1}
                            max={5}
                            value={power}
                            onChange={(e) => setPower(e.target.value)}
                            disabled={!data.canManage}
                        />
                    </label>
                    <label className="dir-field">
                        Interest (1 to 5)
                        <input
                            className="dir-input"
                            type="number"
                            min={1}
                            max={5}
                            value={interest}
                            onChange={(e) => setInterest(e.target.value)}
                            disabled={!data.canManage}
                        />
                    </label>
                </div>
                <div className="dir-field">
                    <span>Engagement approach</span>
                    <Combobox
                        label="Engagement approach"
                        value={strategy}
                        disabled={!data.canManage}
                        options={[
                            {
                                value: 'Manage closely',
                                label: 'Manage closely',
                            },
                            {
                                value: 'Keep satisfied',
                                label: 'Keep satisfied',
                            },
                            { value: 'Keep informed', label: 'Keep informed' },
                            { value: 'Monitor', label: 'Monitor' },
                        ]}
                        onChange={setStrategy}
                    />
                </div>
                <label className="dir-field">
                    Notes
                    <textarea
                        className="dir-textarea"
                        rows={2}
                        value={notes}
                        onChange={(e) => setNotes(e.target.value)}
                        disabled={!data.canManage}
                    />
                </label>
                {data.canManage && (
                    <Button type="submit" variant="primary" size="sm">
                        Save profile
                    </Button>
                )}
            </form>
        </Panel>
    );
}
