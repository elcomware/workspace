import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox, MemberPicker } from '@/components/design-system/Controls';
import type { DirectionData, DirectionObjective, PlanInfo } from './types';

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
        <div className="dir-modal-wrap">
            <button
                type="button"
                className="dir-backdrop"
                aria-label="Close"
                onClick={onClose}
            />
            <div
                className="dir-dialog"
                role="dialog"
                aria-modal="true"
                aria-label={editing ? 'Edit objective' : 'New objective'}
            >
                <header className="dir-dialog-head">
                    <h2>{editing ? 'Edit objective' : 'New objective'}</h2>
                    <Button
                        variant="icon"
                        size="sm"
                        aria-label="Close"
                        onClick={onClose}
                    >
                        <X size={15} />
                    </Button>
                </header>
                <form className="dir-form" onSubmit={submit}>
                    <label className="dir-field">
                        Title
                        <input
                            className="dir-input"
                            required
                            value={title}
                            onChange={(e) => setTitle(e.target.value)}
                        />
                    </label>
                    <label className="dir-field">
                        Description
                        <textarea
                            className="dir-textarea"
                            rows={2}
                            value={desc}
                            onChange={(e) => setDesc(e.target.value)}
                        />
                    </label>
                    <div className="dir-form-row">
                        <div className="dir-field">
                            <span>Perspective</span>
                            <Combobox
                                label="Perspective"
                                value={perspId}
                                options={data.perspectives.map((p) => ({
                                    value: String(p.id),
                                    label: p.name,
                                }))}
                                onChange={setPerspId}
                            />
                        </div>
                        <div className="dir-field">
                            <span>Business unit</span>
                            <Combobox
                                label="Business unit"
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
                            <span>Owner</span>
                            <MemberPicker
                                label="Owner"
                                value={ownerId}
                                members={data.members}
                                onChange={setOwnerId}
                            />
                        </div>
                        <div className="dir-field">
                            <span>Level</span>
                            <Combobox
                                label="Level"
                                value={level}
                                options={[
                                    { value: 'company', label: 'Company' },
                                    { value: 'unit', label: 'Business unit' },
                                    { value: 'team', label: 'Team' },
                                ]}
                                onChange={setLevel}
                            />
                        </div>
                    </div>
                    <div className="dir-form-row">
                        <div className="dir-field">
                            <span>Aligns under</span>
                            <Combobox
                                label="Parent objective"
                                value={parentId}
                                options={[
                                    { value: '', label: 'None (top level)' },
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
                            Period
                            <input
                                className="dir-input"
                                value={period}
                                onChange={(e) => setPeriod(e.target.value)}
                            />
                        </label>
                    </div>
                    {level === 'team' && (
                        <label className="dir-field">
                            Team name
                            <input
                                className="dir-input"
                                value={teamName}
                                onChange={(e) => setTeamName(e.target.value)}
                            />
                        </label>
                    )}
                    <footer className="dir-dialog-foot">
                        <Button onClick={onClose}>Cancel</Button>
                        <Button type="submit" variant="primary">
                            {editing ? 'Save objective' : 'Create objective'}
                        </Button>
                    </footer>
                </form>
            </div>
        </div>
    );
}
