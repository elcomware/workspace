import { router } from '@inertiajs/react';
import { Target, X } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Combobox, MemberPicker } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import {
    perspectiveLabel,
    type DirectionData,
    type DirectionObjective,
    type PlanInfo,
} from './types';

export function OkrModal({
    open,
    editing,
    data,
    plan,
    base,
    onClose,
}: {
    open: boolean;
    editing: DirectionObjective | null;
    data: DirectionData;
    plan: PlanInfo | null;
    base: string;
    onClose: () => void;
}) {
    const { t } = useT();
    const [title, setTitle] = useState('');
    const [desc, setDesc] = useState('');
    const [perspId, setPerspId] = useState('');
    const [unitId, setUnitId] = useState('');
    const [ownerId, setOwnerId] = useState('');
    const [parentId, setParentId] = useState('');
    const [level, setLevel] = useState('company');
    const [period, setPeriod] = useState('2026');
    const [teamName, setTeamName] = useState('');

    useEffect(() => {
        if (!open) return;
        if (editing) {
            setTitle(editing.title);
            setDesc(editing.description);
            setPerspId(
                editing.perspectiveId ? String(editing.perspectiveId) : '',
            );
            setUnitId(String(editing.unitId));
            setOwnerId(String(editing.ownerId));
            setParentId(editing.parentId ? String(editing.parentId) : '');
            setLevel(editing.level);
            setPeriod(editing.period.replace(/^FY/i, ''));
            setTeamName(editing.teamName);
        } else {
            setTitle('');
            setDesc('');
            setPerspId(
                data.perspectives[0] ? String(data.perspectives[0].id) : '',
            );
            setUnitId(data.unitTree[0] ? String(data.unitTree[0].id) : '');
            setOwnerId(
                data.members[0] ? String(data.members[0].id) : String(data.me),
            );
            setParentId('');
            setLevel('company');
            setPeriod(String(data.activeYear ?? plan?.start ?? 2026));
            setTeamName('');
        }
    }, [open, editing, data, plan]);

    if (!open) return null;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!plan) return;
        const payload = {
            plan_id: plan.id,
            title,
            description: desc,
            perspective_id: perspId ? Number(perspId) : null,
            unit_id: Number(unitId),
            owner_id: Number(ownerId),
            parent_id: parentId ? Number(parentId) : null,
            level,
            period,
            team_name: teamName || null,
            year: data.activeYear ?? plan.start,
        };
        const opts = { preserveScroll: true, onSuccess: onClose };
        if (editing) router.put(`${base}/okrs/${editing.id}`, payload, opts);
        else router.post(`${base}/okrs`, payload, opts);
    };

    return (
        <NativeModalFrame
            className="dir-dialog"
            aria-label={editing ? t('Edit objective') : t('New objective')}
            onRequestClose={onClose}
        >
            <header className="dir-dialog-head">
                <h2 className="ew-modal-title">
                    <Target size={18} aria-hidden />
                    {editing ? t('Edit objective') : t('New objective')}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    aria-label={t('Close')}
                    onClick={onClose}
                >
                    <X size={15} />
                </Button>
            </header>
            <form className="dir-form" onSubmit={submit}>
                <label className="dir-field">
                    {t('Title')}
                    <input
                        className="dir-input"
                        required
                        data-dialog-initial-focus
                        value={title}
                        onChange={(e) => setTitle(e.target.value)}
                    />
                </label>
                <label className="dir-field">
                    {t('Description')}
                    <textarea
                        className="dir-textarea"
                        rows={2}
                        value={desc}
                        onChange={(e) => setDesc(e.target.value)}
                    />
                </label>
                <div className="dir-form-row">
                    <div className="dir-field">
                        <span>{t('Perspective')}</span>
                        <Combobox
                            label={t('Perspective')}
                            value={perspId}
                            options={data.perspectives.map((p) => ({
                                value: String(p.id),
                                label: perspectiveLabel(p.code, p.name, t),
                            }))}
                            onChange={setPerspId}
                        />
                    </div>
                    <div className="dir-field">
                        <span>{t('Business unit')}</span>
                        <Combobox
                            label={t('Business unit')}
                            value={unitId}
                            options={data.unitTree.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                            onChange={setUnitId}
                        />
                    </div>
                </div>
                <div className="dir-form-row">
                    <div className="dir-field">
                        <span>{t('Owner')}</span>
                        <MemberPicker
                            label={t('Owner')}
                            value={ownerId}
                            members={data.members}
                            onChange={setOwnerId}
                        />
                    </div>
                    <div className="dir-field">
                        <span>{t('Level')}</span>
                        <Combobox
                            label={t('Level')}
                            value={level}
                            options={[
                                { value: 'company', label: t('Company') },
                                { value: 'unit', label: t('Business unit') },
                                { value: 'team', label: t('Team') },
                            ]}
                            onChange={setLevel}
                        />
                    </div>
                </div>
                <div className="dir-form-row">
                    <div className="dir-field">
                        <span>{t('Aligns under')}</span>
                        <Combobox
                            label={t('Parent objective')}
                            value={parentId}
                            options={[
                                { value: '', label: t('None (top level)') },
                                ...data.objectives
                                    .filter((o) => o.id !== editing?.id)
                                    .map((o) => ({
                                        value: String(o.id),
                                        label: o.title,
                                    })),
                            ]}
                            onChange={setParentId}
                        />
                    </div>
                    <label className="dir-field">
                        {t('Period')}
                        <input
                            className="dir-input"
                            value={period}
                            onChange={(e) => setPeriod(e.target.value)}
                        />
                    </label>
                </div>
                {level === 'team' && (
                    <label className="dir-field">
                        {t('Team name')}
                        <input
                            className="dir-input"
                            value={teamName}
                            onChange={(e) => setTeamName(e.target.value)}
                        />
                    </label>
                )}
                <footer className="dir-dialog-foot">
                    <Button onClick={onClose}>{t('Cancel')}</Button>
                    <Button type="submit" variant="primary">
                        {editing ? t('Save objective') : t('Create objective')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}
