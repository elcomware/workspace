import { Button } from '@/components/design-system/Button';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useT } from '@/lib/i18n';
import { useState } from 'react';
import { Plus } from 'lucide-react';

export function LocaleDialog({ choose }: { choose: (locale: string) => void }) {
    const { t } = useT();
    const [open, setOpen] = useState(false),
        [value, setValue] = useState('');
    return (
        <>
            <Button variant="secondary" size="sm" onClick={() => setOpen(true)}>
                <Plus size={15} />
                {t('Add language')}
            </Button>
            {open && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Add language')}
                    onRequestClose={() => setOpen(false)}
                >
                    <form
                        className="learning-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (
                                !/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8}){0,3}$/.test(
                                    value.trim(),
                                )
                            )
                                return;
                            choose(value.trim());
                            setOpen(false);
                            setValue('');
                        }}
                    >
                        <h2>{t('Add language')}</h2>
                        <label>
                            {t('Language code')}
                            <input
                                data-dialog-initial-focus
                                pattern="[a-z]{2,3}(-[A-Za-z0-9]{2,8}){0,3}"
                                placeholder="pt"
                                maxLength={24}
                                required
                                value={value}
                                onChange={(e) => setValue(e.target.value)}
                            />
                        </label>
                        <div className="learning-actions">
                            <Button
                                variant="ghost"
                                onClick={() => setOpen(false)}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" variant="primary">
                                {t('Add language')}
                            </Button>
                        </div>
                    </form>
                </NativeModalFrame>
            )}
        </>
    );
}
