import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useT } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { kindLabels } from './labels';
import type { Kind } from './types';

export function NewNode({
    base,
    parent,
    kind,
    locale,
}: {
    base: string;
    parent?: number;
    kind?: Kind;
    locale: string;
}) {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const form = useForm({
        parent: parent ?? null,
        kind: kind ?? 'course',
        locale,
        title: '',
    });
    const label = kind
        ? t('Add :item', { item: t(kindLabels[kind]) })
        : t('New programme or course');
    return (
        <>
            <Button variant="primary" size="sm" onClick={() => setOpen(true)}>
                <Plus size={16} />
                {label}
            </Button>
            {open && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={label}
                    onRequestClose={() => {
                        if (!form.processing) setOpen(false);
                    }}
                >
                    <header className="learning-modal-head">
                        <strong>{label}</strong>
                        <Button
                            variant="icon"
                            aria-label={t('Close')}
                            onClick={() => setOpen(false)}
                        >
                            <X size={16} />
                        </Button>
                    </header>
                    <form
                        className="learning-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(base + '/nodes', {
                                onSuccess: () => {
                                    setOpen(false);
                                    form.reset('title');
                                },
                            });
                        }}
                    >
                        {!kind && (
                            <label>
                                {t('Type')}
                                <Combobox
                                    label={t('Type')}
                                    options={[
                                        {
                                            value: 'programme',
                                            label: t('Programme'),
                                        },
                                        { value: 'course', label: t('Course') },
                                    ]}
                                    value={form.data.kind}
                                    onChange={(v) =>
                                        form.setData('kind', v as Kind)
                                    }
                                />
                            </label>
                        )}
                        <label>
                            {t('Content language')}
                            <Combobox
                                label={t('Content language')}
                                options={Array.from(
                                    new Set(['en', 'fr', locale]),
                                ).map((code) => ({
                                    value: code,
                                    label:
                                        code === 'en'
                                            ? t('English')
                                            : code === 'fr'
                                              ? t('French')
                                              : code.toUpperCase(),
                                }))}
                                value={form.data.locale}
                                onChange={(v) => form.setData('locale', v)}
                            />
                        </label>
                        <label>
                            {t('Title')}
                            <input
                                data-dialog-initial-focus
                                required
                                maxLength={180}
                                value={form.data.title}
                                onChange={(e) =>
                                    form.setData('title', e.target.value)
                                }
                            />
                        </label>
                        {Object.values(form.errors).map((error, i) => (
                            <p role="alert" key={i}>
                                {error}
                            </p>
                        ))}
                        <div className="learning-actions">
                            <Button
                                variant="ghost"
                                onClick={() => setOpen(false)}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                variant="primary"
                                type="submit"
                                loading={form.processing}
                            >
                                {t('Create')}
                            </Button>
                        </div>
                    </form>
                </NativeModalFrame>
            )}
        </>
    );
}
