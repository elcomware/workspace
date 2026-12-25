import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import {
    Coins,
    Flag,
    Landmark,
    Leaf,
    PackageCheck,
    ShieldCheck,
    ShoppingCart,
    UsersRound,
    type LucideIcon,
} from 'lucide-react';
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

// Decorative category marks only. Unknown or renamed groups keep the generic symbol.
const marks: Record<string, { icon: LucideIcon; workspace: string }> = {
    customers: { icon: ShoppingCart, workspace: 'governance' },
    employees: { icon: UsersRound, workspace: 'operations' },
    leadership: { icon: Flag, workspace: 'sales' },
    shareholders: { icon: Coins, workspace: 'operations' },
    'public authorities': { icon: Landmark, workspace: 'publishing' },
    'inspection bodies': { icon: ShieldCheck, workspace: 'governance' },
    environment: { icon: Leaf, workspace: 'delivery' },
};

export function StakeholderMark({
    profile,
    small = false,
}: {
    profile: Pick<StakeholderProfile, 'name' | 'kind'>;
    small?: boolean;
}) {
    const key = profile.name.toLowerCase();
    const mark = Object.hasOwn(marks, key)
        ? marks[key]
        : {
              icon: UsersRound,
              workspace:
                  profile.kind === 'customer' ? 'publishing' : 'direction',
          };
    const Icon = mark.icon;
    return (
        <span
            className={'v-icon-tile' + (small ? ' is-sm' : '')}
            data-workspace={mark.workspace}
            aria-hidden="true"
        >
            <Icon size={small ? 22 : 29} aria-hidden="true" />
        </span>
    );
}

export function engagementLabel(
    value: string,
    t: ReturnType<typeof useT>['t'],
) {
    switch (value) {
        case 'Manage closely':
            return t('Manage closely');
        case 'Keep satisfied':
            return t('Keep satisfied');
        case 'Keep informed':
            return t('Keep informed');
        case 'Monitor':
            return t('Stakeholder engagement: monitor');
        default:
            return value;
    }
}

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
            className="dir-side dir-stakeholder-detail"
            aria-label={t('Stakeholder details')}
        >
            <header className="dir-stakeholder-heading">
                <StakeholderMark profile={profile} />
                <div className="dir-stakeholder-heading-copy">
                    <h2>{profile.name}</h2>
                    <p>
                        {t('Power :power of 5 · Interest :interest of 5', {
                            power: profile.power,
                            interest: profile.interestLevel,
                        })}
                    </p>
                </div>
                <div className="dir-pills">
                    <span className="dir-badge is-ok">
                        <i className="dir-dot" aria-hidden="true" />
                        {t(':count met', { count: profile.metCount })}
                    </span>
                    {profile.shortfallCount > 0 && (
                        <span className="dir-badge is-bad">
                            <i className="dir-dot" aria-hidden="true" />
                            {t(':count shortfall', {
                                count: profile.shortfallCount,
                            })}
                        </span>
                    )}
                </div>
            </header>
            <div className="dir-stack-sm dir-stakeholder-commitments">
                <h3 className="dir-subhead">
                    {t('Commitments and latest readings')} (
                    {profile.stakes.length})
                    <HelpTip label={t('Stakeholder commitments')}>
                        {t(
                            'Promises made to this group, the annual result and the latest reading against each commitment.',
                        )}
                    </HelpTip>
                </h3>
                {profile.stakes.length === 0 ? (
                    <p className="dir-muted">
                        {t('No commitments linked to this group yet.')}
                    </p>
                ) : (
                    <div className="dir-stack-sm">
                        {profile.stakes.map((st) => {
                            const isRecording = recordingStake?.id === st.id;
                            return (
                                <div
                                    key={st.id}
                                    className="dir-well dir-stack-sm dir-stakeholder-commitment"
                                >
                                    <div className="dir-kr-head">
                                        <div className="dir-stakeholder-commitment-title">
                                            <span className="v-icon-tile is-sm tone-success">
                                                <PackageCheck
                                                    size={19}
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <div className="dir-stakeholder-commitment-copy">
                                                <strong>{st.title}</strong>
                                                <small className="dir-muted">
                                                    {st.measure || st.goalTitle}{' '}
                                                    · {t('Target')}{' '}
                                                    {fmtNum(
                                                        formatter,
                                                        st.target,
                                                        st.symbol,
                                                    )}
                                                    {' · '}
                                                    {st.source === 'Direct'
                                                        ? t('Measured directly')
                                                        : t(
                                                              'Pulled from objective',
                                                          )}
                                                </small>
                                            </div>
                                        </div>
                                        <span
                                            data-reading-status={st.status.toLowerCase()}
                                        >
                                            <StatusPill
                                                status={st.status.toLowerCase()}
                                            />
                                        </span>
                                    </div>
                                    <div className="dir-stakeholder-readings">
                                        <div className="dir-stakeholder-reading">
                                            <span className="dir-muted">
                                                {t('Latest reading')}
                                            </span>
                                            {st.lastReading ? (
                                                <>
                                                    <strong className="dir-num">
                                                        {fmtNum(
                                                            formatter,
                                                            st.lastReading
                                                                .value,
                                                            st.symbol,
                                                        )}
                                                    </strong>
                                                    <small className="dir-muted">
                                                        {fmtDate(
                                                            formatter,
                                                            st.lastReading.date,
                                                        )}
                                                        {' · '}
                                                        {st.lastReading.by ??
                                                            (st.lastReading
                                                                .source ===
                                                            'key_result'
                                                                ? t(
                                                                      'Key result source',
                                                                  )
                                                                : st.lastReading
                                                                        .source ===
                                                                    'contribution'
                                                                  ? t(
                                                                        'Contribution source',
                                                                    )
                                                                  : t(
                                                                        'Manual reading',
                                                                    ))}
                                                    </small>
                                                </>
                                            ) : (
                                                <small className="dir-muted">
                                                    {t(
                                                        'No reading recorded yet.',
                                                    )}
                                                </small>
                                            )}
                                        </div>
                                        <div className="dir-stakeholder-reading">
                                            <span className="dir-muted">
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
                                        {st.source === 'Direct' &&
                                            data.canManage && (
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
                                                        ? t('Cancel')
                                                        : t('Record reading')}
                                                </Button>
                                            )}
                                    </div>
                                    {isRecording && (
                                        <form
                                            className="dir-form dir-checkin-form"
                                            onSubmit={submitReading}
                                        >
                                            <div className="dir-form-row">
                                                <label className="dir-field">
                                                    {t('Date')}
                                                    <DateField
                                                        value={rDate}
                                                        onChange={setRDate}
                                                        required
                                                    />
                                                </label>
                                                <label className="dir-field">
                                                    {t('Value')} ({st.symbol})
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
                                                placeholder={t(
                                                    'Source or observation note…',
                                                )}
                                                aria-label={t(
                                                    'Source or observation note…',
                                                )}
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
                                                {t('Save reading')}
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

            <form
                className="dir-form dir-stakeholder-profile"
                onSubmit={saveProfile}
            >
                <h3 className="dir-subhead">{t('Engagement profile')}</h3>
                <label className="dir-field">
                    {t('Group name')}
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
                        {t('Power (1 to 5)')}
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
                        {t('Interest (1 to 5)')}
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
                    <span>{t('Engagement approach')}</span>
                    <Combobox
                        label={t('Engagement approach')}
                        value={strategy}
                        disabled={!data.canManage}
                        options={[
                            {
                                value: 'Manage closely',
                                label: engagementLabel('Manage closely', t),
                            },
                            {
                                value: 'Keep satisfied',
                                label: engagementLabel('Keep satisfied', t),
                            },
                            {
                                value: 'Keep informed',
                                label: engagementLabel('Keep informed', t),
                            },
                            {
                                value: 'Monitor',
                                label: engagementLabel('Monitor', t),
                            },
                        ]}
                        onChange={setStrategy}
                    />
                </div>
                <label className="dir-field">
                    {t('Notes')}
                    <textarea
                        className="dir-textarea"
                        rows={2}
                        value={notes}
                        onChange={(e) => setNotes(e.target.value)}
                        disabled={!data.canManage}
                    />
                </label>
                {data.canManage && (
                    <div className="dir-stakeholder-save">
                        <Button type="submit" variant="primary" size="sm">
                            {t('Save profile')}
                        </Button>
                    </div>
                )}
            </form>
        </Panel>
    );
}
