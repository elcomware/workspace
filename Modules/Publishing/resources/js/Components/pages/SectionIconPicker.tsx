import { Combobox } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import { Glyph } from '@/pages/site/components/Glyph';
import { Search, X } from 'lucide-react';
import { useState } from 'react';
import { iconGroups } from './site-icons';

function normalized(value: string): string {
    return value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase()
        .trim();
}

export function SectionIconPicker({
    value,
    onChange,
}: {
    value: string;
    onChange: (icon: string) => void;
}) {
    const { t } = useT();
    const [category, setCategory] = useState('all');
    const [search, setSearch] = useState('');
    const selected = iconGroups
        .flatMap((group) => [...group.icons])
        .find((item) => item.id === value);
    const term = normalized(search);
    const visible = iconGroups
        .filter((group) => category === 'all' || group.label === category)
        .map((group) => ({
            ...group,
            icons: group.icons.filter((item) =>
                normalized(
                    [item.id, item.label, t(item.label)].join(' '),
                ).includes(term),
            ),
        }))
        .filter((group) => group.icons.length);

    return (
        <div className="pg-icon-library">
            <div className="pg-icon-tools">
                <div className="pg-icon-search">
                    <Search size={16} aria-hidden="true" />
                    <input
                        type="search"
                        aria-label={t('Search icons')}
                        placeholder={t('Search icons')}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </div>
                <Combobox
                    label={t('Icon category')}
                    value={category}
                    options={[
                        { value: 'all', label: t('All') },
                        ...iconGroups.map((group) => ({
                            value: group.label,
                            label: t(group.label),
                        })),
                    ]}
                    onChange={(next) => setCategory(next)}
                />
            </div>
            <div className="pg-icon-current">
                <span>
                    {t('Selected icon')}:{' '}
                    {selected ? t(selected.label) : value || t('No icon')}
                </span>
                <button
                    className="pg-button"
                    type="button"
                    aria-label={t('No icon')}
                    title={t('No icon')}
                    aria-pressed={!value}
                    onClick={() => onChange('')}
                >
                    <X size={15} aria-hidden="true" />
                    {t('No icon')}
                </button>
            </div>
            <div
                role="region"
                tabIndex={0}
                aria-label={t('Choose an icon')}
                className="pg-icon-results"
            >
                {visible.length === 0 && <p role="status">{t('No matches')}</p>}
                {visible.map((group) => (
                    <div key={group.label} className="pg-icon-group">
                        <h5>{t(group.label)}</h5>
                        <div
                            className="pg-icons"
                            role="group"
                            aria-label={t(group.label)}
                        >
                            {group.icons.map((item) => {
                                const label = t('Use the :icon icon', {
                                    icon: t(item.label),
                                });
                                return (
                                    <button
                                        key={item.id}
                                        type="button"
                                        aria-label={label}
                                        title={label}
                                        aria-pressed={item.id === value}
                                        onClick={() => onChange(item.id)}
                                    >
                                        <Glyph name={item.id} size={20} />
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}
