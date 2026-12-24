import { Button } from '@/components/design-system/Button';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { toast } from 'sonner';
import type { Selected } from './model';
export function Templates({ p, locked }: { p: Selected; locked: boolean }) {
    const { t, tc } = useT();
    return (
        <SharedPanel className="dx-card">
            <div className="dx-row">
                <h2>{t('Templates')}</h2>
                <small>
                    {tc(
                        ':count template available|:count templates available',
                        p.templates.length,
                    )}
                </small>
            </div>
            <div className="dx-row">
                {p.templates.map((template) => (
                    <Button
                        key={template.id}
                        disabled={locked}
                        onClick={async () => {
                            const r = await p.send(
                                '/projects/' + p.project.id + '/records',
                                { apply: template.id },
                            );
                            if (r === true)
                                toast.success(t('Template applied'));
                            else toast.error(String(r));
                        }}
                    >
                        {t('Apply :template', { template: template.name })}
                    </Button>
                ))}
                {!p.templates.length && (
                    <small>
                        {t(
                            'Save the current matrix to reuse its process selection on another project.',
                        )}
                    </small>
                )}
            </div>
        </SharedPanel>
    );
}
