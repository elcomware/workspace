import { useEffect, useState } from 'react';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useT } from '@/lib/i18n';

export type ReleaseChoice = { id: number; label: string; revision: number };

type ChoicePage = { options: ReleaseChoice[]; nextBeforeId: number | null };

export function PurchaseReleasePicker({
    target,
    value,
    onChange,
    initial,
}: {
    target: string;
    value: string;
    onChange: (value: string) => void;
    initial: ReleaseChoice | null;
}) {
    const { t } = useT();
    const [search, setSearch] = useState('');
    const [selected, setSelected] = useState(initial);
    const [page, setPage] = useState<ChoicePage>({
        options: [],
        nextBeforeId: null,
    });
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        const controller = new AbortController();
        const timer = setTimeout(() => {
            setLoading(true);
            setFailed(false);
            const query = new URLSearchParams({ search });
            void fetch(`${target}/releases?${query}`, {
                signal: controller.signal,
                headers: { Accept: 'application/json' },
            })
                .then((response) => {
                    if (!response.ok) throw new Error('Options unavailable');
                    return response.json() as Promise<ChoicePage>;
                })
                .then((result) => {
                    if (controller.signal.aborted) return;
                    setPage(result);
                    setLoading(false);
                })
                .catch(() => {
                    if (controller.signal.aborted) return;
                    setPage({ options: [], nextBeforeId: null });
                    setFailed(true);
                    setLoading(false);
                });
        }, 250);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [target, search]);

    const options =
        selected && !page.options.some((option) => option.id === selected.id)
            ? [selected, ...page.options]
            : page.options;

    return (
        <div className="offer-policy-field">
            <span className="offer-panel-title">
                {t('Private release')}
                <HelpTip
                    label={t('Private release')}
                    ariaLabel={t('Private release')}
                >
                    {t(
                        'Choose a reviewed version. Eligibility is checked again when you approve the policy.',
                    )}
                </HelpTip>
            </span>
            <Combobox
                label={t('Private release')}
                value={value}
                options={options.map((release) => ({
                    label: `${release.label} · ${t('Version')} ${release.revision}`,
                    value: String(release.id),
                }))}
                remote={{
                    onSearch: setSearch,
                    pending: loading,
                    emptyText: t(
                        failed
                            ? 'Options could not be loaded. Change your search to retry.'
                            : 'No matching reviewed releases',
                    ),
                    notice:
                        page.nextBeforeId === null
                            ? undefined
                            : t('Narrow your search to find another release.'),
                }}
                onChange={(id) => {
                    setSelected(
                        options.find((option) => String(option.id) === id) ??
                            null,
                    );
                    onChange(id);
                }}
            />
        </div>
    );
}
