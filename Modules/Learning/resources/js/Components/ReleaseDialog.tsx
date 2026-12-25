import { Button } from '@/components/design-system/Button';
import { CheckboxField } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useT } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

export function ReleaseDialog({
    base,
    root,
    revision,
    locale,
    locales,
    disabled,
}: {
    base: string;
    root: number;
    revision: number;
    locale: string;
    locales: string[];
    disabled: boolean;
}) {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const form = useForm({ revision, locales: [locale] });
    return (
        <>
            <Button
                variant="primary"
                size="sm"
                disabled={disabled}
                onClick={() => setOpen(true)}
            >
                {t('Publish reviewed languages')}
            </Button>
            {open && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Publish release')}
                    onRequestClose={() => {
                        if (!form.processing) setOpen(false);
                    }}
                >
                    <form
                        className="learning-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(base + '/releases/' + root, {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            });
                        }}
                    >
                        <h2>{t('Publish release')}</h2>
                        <p>{t('Choose content languages for the release.')}</p>
                        {locales.map((code) => (
                            <CheckboxField
                                key={code}
                                label={
                                    code === 'en'
                                        ? t('English')
                                        : code === 'fr'
                                          ? t('French')
                                          : code.toUpperCase()
                                }
                                checked={form.data.locales.includes(code)}
                                onChange={(checked) =>
                                    form.setData(
                                        'locales',
                                        checked
                                            ? [...form.data.locales, code]
                                            : form.data.locales.filter(
                                                  (v) => v !== code,
                                              ),
                                    )
                                }
                            />
                        ))}
                        {Object.values(form.errors).map((message, i) => (
                            <p role="alert" key={i}>
                                {message}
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
                                disabled={!form.data.locales.length}
                            >
                                {t('Publish release')}
                            </Button>
                        </div>
                    </form>
                </NativeModalFrame>
            )}
        </>
    );
}
