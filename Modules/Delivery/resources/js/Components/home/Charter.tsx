import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { MemberPicker } from '@/components/design-system/Controls';
import { useState } from 'react';
import { DateField } from '@/components/design-system/DateField';
import type { Member } from '../delivery/types';

function Amount({
    name,
    label,
    currency,
    min,
}: {
    name: string;
    label: string;
    currency: string;
    min: number;
}) {
    const formatter = useFormat();
    const [value, setValue] = useState('');
    return (
        <label>
            {label}
            <input
                type="number"
                min={min}
                required
                step="0.01"
                name={name}
                value={value}
                onChange={(e) => setValue(e.target.value)}
            />
            <small>{formatter.money(Number(value), currency)}</small>
        </label>
    );
}
export function Charter({ currency }: { currency: string }) {
    const { t } = useT();
    return (
        <>
            <label>
                {t('Sponsor')}
                <input name="sponsor" required maxLength={150} />
            </label>
            <label>
                {t('Expected outcome')}
                <textarea name="outcome" required maxLength={1200} />
            </label>
            <label>
                {t('Acceptance criteria')}
                <textarea name="acceptance" required maxLength={1200} />
            </label>
            <div className="dx-grid">
                <Amount
                    name="budget"
                    label={t('Budget')}
                    currency={currency}
                    min={0}
                />
                <Amount
                    name="rate"
                    label={t('Hourly cost')}
                    currency={currency}
                    min={1}
                />
                <label>
                    {t('Hours per point')}
                    <input
                        type="number"
                        name="hours"
                        min={0.25}
                        max={48}
                        step={0.25}
                        required
                        defaultValue={4}
                    />
                </label>
                <label>
                    {t('Daily hours')}
                    <input
                        type="number"
                        name="daily"
                        min={1}
                        max={500}
                        step={0.25}
                        required
                        defaultValue={8}
                    />
                </label>
                <label>
                    {t('Review allowance (%)')}
                    <input
                        type="number"
                        name="review"
                        min={0}
                        max={100}
                        required
                        defaultValue={15}
                    />
                </label>
                <label>
                    {t('Quality target (%)')}
                    <input
                        type="number"
                        name="quality"
                        min={1}
                        max={100}
                        required
                        defaultValue={95}
                    />
                </label>
            </div>
        </>
    );
}
export function Dates({
    start,
    end,
    required,
}: {
    start: string;
    end: string;
    required: boolean;
}) {
    const { t } = useT();
    const [from, setFrom] = useState(start);
    const [to, setTo] = useState(end);
    return (
        <div className="dx-grid">
            <label>
                {t('Start')}
                <DateField
                    name="start"
                    label={t('Start')}
                    value={from}
                    onChange={setFrom}
                    required
                />
            </label>
            <label>
                {t('Finish')}
                <DateField
                    name="finish"
                    label={t('Finish')}
                    value={to}
                    onChange={setTo}
                    required={required}
                />
            </label>
        </div>
    );
}
export function Team({
    members,
    lead,
    team = [],
}: {
    members: Member[];
    lead: string;
    team?: string[];
}) {
    const { t } = useT();
    const [manager, setManager] = useState(lead);
    return (
        <>
            <label>
                {t('Project lead')}
                <MemberPicker
                    name="manager_id"
                    required
                    label={t('Project lead')}
                    members={members}
                    value={manager}
                    onChange={setManager}
                />
            </label>
            <fieldset>
                <legend>{t('Team members')}</legend>
                {members.map((m) => (
                    <label style={{ display: 'block' }} key={m.id}>
                        <input
                            type="checkbox"
                            name="team"
                            value={m.id}
                            defaultChecked={team.includes(m.id)}
                            disabled={manager === m.id}
                        />{' '}
                        {m.name}
                        {manager === m.id ? ' · ' + t('Lead included') : ''}
                    </label>
                ))}
            </fieldset>
        </>
    );
}
