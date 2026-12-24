import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Editor } from '@/components/design-system/OperationsKit';
import { useT } from '@/lib/i18n';
import { useEffect, useState } from 'react';

type Slot = 'logo' | 'cover';
type Selection = Record<Slot, number | null>;
type Settings = {
    revision: number;
    selected: Selection;
    choices: Record<Slot, { versionId: number; title: string }[]>;
};

export function ProjectBrandingEditor({
    endpoint,
    project,
    close,
    saved,
}: {
    endpoint: string;
    project: string;
    close: () => void;
    saved: () => void;
}) {
    const { t } = useT();
    const [settings, setSettings] = useState<Settings>();
    const [selected, setSelected] = useState<Selection>({
        logo: null,
        cover: null,
    });
    const [error, setError] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const request = new AbortController();
        fetch(endpoint, {
            cache: 'no-store',
            headers: { Accept: 'application/json' },
            signal: request.signal,
        })
            .then(async (response) => {
                if (!response.ok) throw new Error();
                return (await response.json()) as Settings;
            })
            .then((data) => {
                setSettings(data);
                setSelected(data.selected);
            })
            .catch(() => {
                if (!request.signal.aborted) setError(true);
            });

        return () => request.abort();
    }, [endpoint, attempt]);

    const value = (slot: Slot) => String(selected[slot] ?? '');
    function choices(slot: Slot) {
        const options =
            settings?.choices[slot].map(({ versionId, title }) => ({
                value: String(versionId),
                label: title,
            })) ?? [];
        const old = settings?.selected[slot];
        if (old && !options.some((choice) => choice.value === String(old))) {
            options.unshift({
                value: String(old),
                label: t('Saved image version'),
            });
        }

        return [{ value: '', label: t('No image') }, ...options];
    }

    async function save() {
        if (!settings) return false;
        const token = document.cookie
            .split('; ')
            .find((part) => part.startsWith('XSRF-TOKEN='));
        const response = await fetch(endpoint, {
            method: 'PUT',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
            },
            body: JSON.stringify({
                revision: settings.revision,
                logo_version_id: selected.logo,
                cover_version_id: selected.cover,
            }),
        });
        if (!response.ok) {
            if (response.status === 422) {
                const failure: { errors?: Record<string, string[]> } =
                    await response.json();
                const problem = Object.values(failure.errors ?? {}).flat()[0];
                if (problem) throw new Error(problem);
            }
            return false;
        }
        saved();
        return true;
    }

    return (
        <Editor
            title={t('Project branding')}
            button={t('Save branding')}
            save={save}
            close={close}
        >
            <div className="cs-brand-form">
                <div className="flex items-center gap-2">
                    <strong>{project}</strong>
                    <HelpTip label={t('Project branding')}>
                        {t(
                            'Use ready images from this project’s Branding folder in Media. Selected images are visible to everyone with access to this client space.',
                        )}
                    </HelpTip>
                </div>
                {!settings && !error && <p role="status">{t('Loading…')}</p>}
                {error && (
                    <p role="alert">
                        {t('Could not load branding.')}{' '}
                        <Button
                            type="button"
                            onClick={() => {
                                setError(false);
                                setAttempt(attempt + 1);
                            }}
                        >
                            {t('Try again')}
                        </Button>
                    </p>
                )}
                {settings &&
                    (['logo', 'cover'] as const).map((slot) => {
                        const label =
                            slot === 'logo'
                                ? t('Client logo')
                                : t('Project cover');
                        return (
                            <div key={slot} className="grid gap-1.5">
                                <span className="text-sm font-semibold">
                                    {label}
                                </span>
                                <Combobox
                                    label={label}
                                    name={slot}
                                    value={value(slot)}
                                    options={choices(slot)}
                                    onChange={(next) =>
                                        setSelected((previous) => ({
                                            ...previous,
                                            [slot]: next ? Number(next) : null,
                                        }))
                                    }
                                />
                            </div>
                        );
                    })}
                {settings &&
                    settings.choices.logo.length +
                        settings.choices.cover.length ===
                        0 && (
                        <p>
                            {t(
                                'No ready images in this project’s Branding folder.',
                            )}
                        </p>
                    )}
            </div>
        </Editor>
    );
}
